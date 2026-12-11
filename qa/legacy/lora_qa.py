import base64
import json
import os
import re
import subprocess
import sys
from pathlib import Path
from getpass import getpass
from urllib.parse import urlsplit, parse_qs
from email.parser import BytesParser
from email.policy import default
from playwright.sync_api import sync_playwright, expect

BASE = 'https://loraleya.ru/test/'
ORIGIN = 'https://loraleya.ru'
AJAX = BASE + 'wp-admin/admin-ajax.php'
LOGIN = BASE + 'wp-login.php'
VAULT = Path(os.environ['LOCALAPPDATA']) / 'LoraLeyaQA' / 'auth.dpapi'

# Windows DPAPI, CurrentUser. Secrets pass through stdin, not command line.
def dpapi(data, decrypt=False):
    method = 'Unprotect' if decrypt else 'Protect'
    command = ("$ErrorActionPreference='Stop'; Add-Type -AssemblyName System.Security; "
               "$b=[Convert]::FromBase64String([Console]::In.ReadToEnd()); "
               f"$r=[System.Security.Cryptography.ProtectedData]::{method}($b,$null,[System.Security.Cryptography.DataProtectionScope]::CurrentUser); "
               "[Console]::Write([Convert]::ToBase64String($r))")
    p = subprocess.run(['powershell.exe','-NoProfile','-NonInteractive','-Command',command],
                       input=base64.b64encode(data), capture_output=True, check=True, timeout=30)
    return base64.b64decode(p.stdout, validate=True)

def save(vault):
    VAULT.parent.mkdir(parents=True, exist_ok=True)
    tmp = VAULT.with_suffix('.tmp')
    tmp.write_bytes(dpapi(json.dumps(vault).encode('utf-8')))
    os.replace(tmp, VAULT)

def credentials():
    if VAULT.exists() and '--reset' not in sys.argv:
        v = json.loads(dpapi(VAULT.read_bytes(), True))
        print('AUTH_VAULT_LOADED', flush=True)
        if '--renew' in sys.argv:
            v['state'] = None
        return v
    return {'username':input('Test site HTTP username: '),
            'password':getpass('Test site HTTP password (hidden): '), 'state':None}

def safe_url(url):
    u = urlsplit(url)
    return (u.scheme == 'https' and u.netloc == 'loraleya.ru' and
            u.path.startswith('/test/') and '%' not in u.path and
            not any(x in u.path for x in ('/../','/./','/wp-admin/','/wp-json/','wp-login.php','wp-cron.php','xmlrpc.php')) and
            not any(k.lower() in ('add-to-cart','remove_item','wc-ajax','action','rest_route','key','pay_for_order','_wpnonce') for k in parse_qs(u.query)))

def cart_request(req):
    if req.method != 'POST' or req.url != AJAX:
        return False
    try:
        raw = req.post_data_buffer or b''
        if len(raw) > 4096:
            return False
        ct = req.headers.get('content-type','')
        if ct.startswith('application/x-www-form-urlencoded'):
            fields = parse_qs(raw.decode('utf-8'), keep_blank_values=True, strict_parsing=True)
        elif ct.startswith('multipart/form-data'):
            msg = BytesParser(policy=default).parsebytes(b'Content-Type: '+ct.encode('ascii')+b'\r\nMIME-Version: 1.0\r\n\r\n'+raw)
            if not msg.is_multipart() or msg.defects:
                return False
            fields = {}
            for part in msg.iter_parts():
                if part.is_multipart() or part.get_filename() is not None:
                    return False
                name = part.get_param('name',header='content-disposition')
                fields.setdefault(name,[]).append(part.get_payload(decode=True).decode('utf-8'))
        else:
            return False
        return (set(fields) == {'action','nonce'} and fields['action'] == ['loraleya_get_cart']
                and len(fields['nonce']) == 1 and bool(re.fullmatch(r'[A-Za-z0-9]{1,64}',fields['nonce'][0])))
    except Exception:
        return False

def main():
    vault = credentials()
    results = []
    with sync_playwright() as pw:
        browser = pw.chromium.launch(headless=True)
        def context(mode):
            return browser.new_context(http_credentials={'username':vault['username'],'password':vault['password'],'origin':ORIGIN},
                 storage_state=vault['state'], viewport={'width':1366,'height':768} if mode=='desktop' else {'width':390,'height':844},
                 service_workers='block', is_mobile=mode=='mobile', has_touch=mode=='mobile')
        def login(ctx):
            user = input('WordPress username: ')
            password = getpass('WordPress password (hidden): ')
            r = ctx.request.get(LOGIN,max_redirects=0,timeout=30000)
            if r.status != 200:
                raise RuntimeError('LOGIN_PAGE_HTTP_'+str(r.status))
            r = ctx.request.post(LOGIN,form={'log':user,'pwd':password,'wp-submit':'Log In','redirect_to':BASE,'testcookie':'1','rememberme':'forever'},max_redirects=0,timeout=30000)
            print('WP_LOGIN_HTTP',r.status,flush=True)
            if not any(c['name'].startswith('wordpress_logged_in_') for c in ctx.storage_state()['cookies']):
                raise RuntimeError('WP_LOGIN_COOKIE_ABSENT')
        def setup(ctx):
            blocked, errors, bad, carts = [], [], [], []
            def guard(route):
                req = route.request
                cart = cart_request(req)
                if not cart and (req.method not in ('GET','HEAD') or not safe_url(req.url)):
                    blocked.append((req.method,urlsplit(req.url).netloc,urlsplit(req.url).path)); route.abort(); return
                try:
                    response = route.fetch(max_redirects=0,timeout=20000)
                    if 300 <= response.status < 400 and response.status != 304:
                        blocked.append(('REDIRECT',urlsplit(req.url).netloc,urlsplit(req.url).path)); route.abort(); return
                    if cart:
                        try:
                            obj = response.json()
                            ok = response.status == 200 and obj.get('success') is True and isinstance(obj.get('data',{}).get('cart_count'),int)
                        except Exception:
                            ok = False
                        carts.append((response.status,ok))
                    route.fulfill(response=response)
                except Exception:
                    if cart: carts.append(('NETWORK_ERROR',False))
                    route.abort()
            ctx.route('**/*',guard)
            ctx.route_web_socket('**/*',lambda ws:ws.close())
            page = ctx.new_page()
            page.set_default_timeout(10000)
            page.on('pageerror',lambda e:errors.append(str(getattr(e,'stack',None) or e)[:1000]))
            page.on('response',lambda r:bad.append((r.status,urlsplit(r.url).path)) if r.status>=400 else None)
            return page,blocked,errors,bad,carts
        def load(page,path):
            r=page.goto(BASE+path,wait_until='domcontentloaded',timeout=45000)
            if r is None or r.status != 200 or not safe_url(page.url):
                raise RuntimeError('PAGE_HTTP_'+str(r.status if r else 'NONE'))
        for mode in ('desktop','mobile'):
            ctx=context(mode)
            if vault['state'] is None:
                login(ctx)
            page,blocked,errors,bad,carts=setup(ctx)
            load(page,'individualnyy-zakaz/')
            if not page.locator('#customOrderForm').count() and mode=='desktop' and vault['state'] is not None and page.get_by_role('button',name='Вход',exact=True).count():
                print('WP_SESSION_EXPIRED',flush=True)
                ctx.close(); vault['state']=None; ctx=context(mode); login(ctx)
                page,blocked,errors,bad,carts=setup(ctx); load(page,'individualnyy-zakaz/')
            expect(page.locator('#customOrderForm')).to_be_visible()
            print(mode,'QA_ACCESS_PASS',flush=True)
            if mode=='desktop':
                vault['state']=ctx.storage_state(); save(vault); print('AUTH_VAULT_SAVED',flush=True)
            for path,marker in (('',None),('curtains/','[data-ll05-open="velvet"]'),('individualnyy-zakaz/','#customOrderForm')):
                blocked.clear(); errors.clear(); bad.clear(); carts.clear()
                try:
                    load(page,path)
                    if marker: expect(page.locator(marker).first).to_be_visible()
                    page.wait_for_timeout(2000)
                    ok=bool(carts) and all(c[1] for c in carts) and not errors and not bad
                    results.append(ok)
                    print(mode,'/test/'+path,'PASS' if ok else 'NOT_PASS',flush=True)
                    print('CART_AJAX',json.dumps(carts),'JS_ERRORS',json.dumps(errors),'HTTP_ERRORS',json.dumps(bad),flush=True)
                    print('BLOCKED_REQUESTS',json.dumps(sorted(set(blocked))),flush=True)
                except Exception as e:
                    results.append(False); print(mode,'PAGE_ERROR',type(e).__name__,flush=True)
            ctx.close()
        browser.close()
    print('QA_JS_SUMMARY',sum(results),'/',len(results),flush=True)
    return 0 if all(results) else 1

if __name__=='__main__':
    try:
        sys.exit(main())
    except Exception as e:
        print('QA_BLOCKED',type(e).__name__,flush=True)
        print('If HTTP credentials changed: --reset. To renew WP session: --renew.',flush=True)
        sys.exit(2)
