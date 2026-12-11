from runtime import *
from checks.functional import modal_to_form

def main():
    vault = credentials()
    results = []
    functional = []
    suite = next((x.split("=", 1)[1] for x in sys.argv[1:] if x.startswith("--suite=")), "all")
    if suite not in ("all", "js", "functional"):
        raise ValueError("UNKNOWN_SUITE")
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
            if suite in ('all','functional'):
                def check(name, fn):
                    try:
                        fn()
                        functional.append(True)
                        print(mode, name, 'PASS', flush=True)
                    except Exception as e:
                        functional.append(False)
                        print(mode, name, 'FAIL', type(e).__name__, flush=True)
                if mode == 'desktop':
                    check('home', lambda: load(page,''))
                    check('order form', lambda: (load(page,'individualnyy-zakaz/'), expect(page.locator('#customOrderForm')).to_be_visible()))
                for material in (('velvet','tulle') if mode=='desktop' else ('tulle',)):
                    check(material+' modal-to-form', lambda: modal_to_form(page, lambda path: load(page,path), material))
            if suite in ('all','js'):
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
    if suite in ('all','functional'):
        print('QA_FUNCTIONAL_SUMMARY',sum(functional),'/',len(functional),flush=True)
    if suite in ('all','js'):
        print('QA_JS_SUMMARY',sum(results),'/',len(results),flush=True)
    return 0 if (results or functional) and all(results+functional) else 1

if __name__=='__main__':
    try:
        sys.exit(main())
    except Exception as e:
        print('QA_BLOCKED',type(e).__name__,flush=True)
        print('If HTTP credentials changed: --reset. To renew WP session: --renew.',flush=True)
        sys.exit(2)
