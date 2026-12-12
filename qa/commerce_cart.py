"""Phase 2: pilot cart only. Preserves preexisting nonpilot lines, restores only pilot lines created here.
No checkout, stock writes, orders, payment, or external requests.
"""
import json
from html import unescape
import sys
import re
from decimal import Decimal
from urllib.parse import urlsplit
from runtime import BASE, ORIGIN, AJAX, credentials, sync_playwright, expect, cart_request
from commerce_readonly import MATRIX, IDS, allowed_get, quote_fields, price_number, require

def main():
    vault=credentials()
    if not vault.get('state'): print('QA_BLOCKED SAVED_WP_SESSION_REQUIRED'); return 2
    results=[]
    owned={}
    baseline={}
    baseline_count=0
    baseline_total=None
    with sync_playwright() as pw:
        browser=pw.chromium.launch(headless=True)
        ctx=browser.new_context(http_credentials={'username':vault['username'],'password':vault['password'],'origin':ORIGIN},
            storage_state=vault['state'],viewport={'width':1366,'height':768},service_workers='block')
        ui_gate={'id':None}
        def guard(route):
            req=route.request
            allowed=allowed_get(req) or cart_request(req) or quote_fields(req)
            if not allowed and ui_gate['id'] is not None and req.url==AJAX and req.method=='POST':
                from urllib.parse import parse_qs
                try:
                    f=parse_qs(req.post_data or '',strict_parsing=True)
                    allowed=(set(f)=={'action','nonce','variation_id','quantity'} and f['action']==['lora_ready_add'] and f['variation_id']==[str(ui_gate['id'])] and f['quantity']==['1'] and f['nonce']==[nonce])
                except Exception: allowed=False
            response=None
            try:
                if not allowed: route.abort(); return
                response=route.fetch(max_redirects=0,timeout=30000)
                if 300<=response.status<400 and response.status!=304: route.abort(); return
                route.fulfill(response=response)
            except Exception:
                try: route.abort()
                except Exception: pass
            finally:
                if response is not None:
                    try: response.dispose()
                    except Exception: pass
        ctx.route('**/*',guard)
        ctx.route_web_socket('**/*',lambda ws:ws.close())
        page=ctx.new_page()
        page.set_default_timeout(15000)
        nonce=None
        def call(action,**fields):
            # Direct API calls bypass browser route interception; exact endpoint and schema enforced here.
            schemas={'loraleya_get_cart':set(),'lora_ready_quote':{'variation_id'},'lora_ready_add':{'variation_id','quantity'},'loraleya_add_to_cart':{'product_id','variation_id','quantity'},'loraleya_update_cart_item':{'cart_key','quantity'}}
            require(action in schemas and set(fields)==schemas[action],'action schema')
            if 'variation_id' in fields: require(fields['variation_id'] in IDS,'pilot ID only')
            if 'product_id' in fields: require(fields['product_id'] in (1038,1043),'pilot parent only')
            if 'cart_key' in fields: require(fields['cart_key'] in owned,'owned line only')
            token=nonce if action.startswith('lora_ready_') else legacy
            require(bool(re.fullmatch('[A-Za-z0-9]{1,64}',token)),'nonce format')
            r=ctx.request.post(AJAX,form={'action':action,'nonce':token,**{k:str(v) for k,v in fields.items()}},max_redirects=0,timeout=30000)
            try:
                require(not 300<=r.status<400,'redirect')
                return r.status,r.json()
            finally: r.dispose()
        def ok(pair):
            status,j=pair; require(status==200 and j.get('success') is True,'expected success HTTP '+str(status)); return j['data']
        def rejected(pair,status):
            s,j=pair; require(s==status and j.get('success') is False,'expected rejection HTTP '+str(s))
        def cart():
            return ok(call('loraleya_get_cart'))
        def snapshot():
            c=cart(); return sorted((x['cart_key'],x['product_id'],x['variation_id'],x['quantity']) for x in c['items'])
        def fingerprint(x):
            return (x['product_id'],x['variation_id'],x['quantity'],str(x['price_raw']),x['subtotal'],json.dumps(x['variation'],sort_keys=True,ensure_ascii=False))
        def preserve(c):
            current={x['cart_key']:fingerprint(x) for x in c['items'] if x['cart_key'] in baseline}
            require(current==baseline,'preexisting cart changed')
            require(all(x['cart_key'] in baseline or (x['variation_id'] in IDS and x['product_id'] in (1038,1043)) for x in c['items']),'unexpected new nonpilot line')
        def remember(vid):
            c=cart()
            preserve(c)
            for x in c['items']:
                if x['variation_id']==vid and x['cart_key'] not in baseline and x['product_id']==next(r[0] for r in MATRIX if r[1]==vid): owned[x['cart_key']]=vid
            return c
        def quote(vid):
            return ok(call('lora_ready_quote',variation_id=vid))['quote']
        def line(vid,qty):
            c=remember(vid); rows=[x for x in c['items'] if x['variation_id']==vid]
            require(len(rows)==1,'one merged cart line')
            x=rows[0]; row=next(r for r in MATRIX if r[1]==vid)
            require(x['product_id']==row[0] and x['quantity']==qty,'parent or quantity')
            require(Decimal(str(x['price_raw']))==row[6],'cart price')
            require(x['variation'].get('attribute_llready_shade')==shades[vid],'cart shade')
            require(tuple(map(int,re.findall(r'\d+',x['variation'].get('attribute_llready_size',''))))==row[5],'cart size')
            subtotal_text=unescape(re.sub('<[^>]+>','',x['subtotal']))
            actual=price_number(subtotal_text)
            expected=row[6]*qty
            print('QA_LINE_SUBTOTAL',vid,'QTY',qty,'ACTUAL',str(actual),'EXPECTED',expected,flush=True)
            require(actual==expected,'line subtotal actual='+str(actual)+' expected='+str(expected))
            require(c['cart_count']==sum(y['quantity'] for y in c['items']),'cart count')
            q=quote(vid); require(q['stock']==row[7] and q['available']==row[7]-qty,'physical stock and available')
            return x['cart_key']
        def add(vid,n,old=False):
            args={'variation_id':vid,'quantity':n}
            if old: args['product_id']=next(r[0] for r in MATRIX if r[1]==vid)
            pair=call('loraleya_add_to_cart' if old else 'lora_ready_add',**args)
            remember(vid)
            return pair
        def update(key,n):
            return call('loraleya_update_cart_item',cart_key=key,quantity=n)
        def unchanged(fn,status):
            before=snapshot(); rejected(fn(),status); require(snapshot()==before,'rejected request changed cart')
        def check(name,fn):
            try: fn(); preserve(cart()); results.append(True); print(name,'PASS',flush=True)
            except AssertionError as e: results.append(False); print(name,'FAIL',str(e)[:160],flush=True); raise
            except Exception as e: results.append(False); print(name,'NOT_PASS',type(e).__name__,flush=True); raise
        def cleanup():
            # Never clear the cart globally or touch a preexisting line.
            for key,vid in list(owned.items()):
                c=cart(); rows=[x for x in c['items'] if x['cart_key']==key]
                if not rows: continue
                require(key not in baseline and len(rows)==1 and rows[0]['variation_id']==vid and rows[0]['product_id']==next(r[0] for r in MATRIX if r[1]==vid),'cleanup identity')
                ok(update(key,0))
            final=cart(); preserve(final)
            require({x['cart_key']:fingerprint(x) for x in final['items']}==baseline,'baseline not restored')
            require(final['cart_count']==baseline_count and final['cart_total']==baseline_total,'baseline count or total not restored')
            print('QA_CART_CLEANUP PASS',flush=True)
        started=False
        cleanup_ok=False
        try:
            r=page.goto(BASE+'curtains/',wait_until='domcontentloaded',timeout=90000)
            require(r is not None and r.status==200 and page.url==BASE+'curtains/','page access')
            cfg=json.loads(page.locator('#lora-ready-config').text_content())
            require(cfg['ajax']==AJAX and {x['id'] for x in cfg['rows']}==IDS,'pilot config')
            nonce=cfg['nonce']
            legacy=page.evaluate('window.loraleya && window.loraleya.nonce')
            require(page.evaluate('window.loraleya && window.loraleya.ajax_url')==AJAX,'legacy endpoint')
            shades={x['id']:x['shade'] for x in cfg['rows']}
            initial=cart()
            require(not any(x['variation_id'] in IDS or x['product_id'] in (1038,1043) for x in initial['items']),'PREEXISTING_PILOT_STOP')
            baseline={x['cart_key']:fingerprint(x) for x in initial['items']}
            baseline_count=initial['cart_count']; baseline_total=initial['cart_total']
            print('QA_BASELINE_CART',len(baseline),'LINES',baseline_count,'UNITS',flush=True)
            for row in MATRIX:
                q=quote(row[1]); require(q['stock']==row[7] and q['available']==row[7],'baseline stock/holds changed')
            print('QA_CART_BASELINE_AND_STOCK_PASS',flush=True)
            started=True
            def ui_add():
                page.locator('[data-ll05-open="velvet"]').first.click()
                page.locator('#ll05-variants button').nth(0).click()
                size=page.locator('#lora-ready-size')
                size.select_option('1039')
                buy=page.locator('#ll05-dialog .ll05-buy')
                page.locator('#ll05-qty').fill('1')
                expect(buy).to_be_enabled(timeout=30000)
                ui_gate['id']=1039
                try:
                    with page.expect_response(lambda r:r.url==AJAX and 'action=lora_ready_add' in (r.request.post_data or ''),timeout=30000) as info: buy.click()
                    response=info.value
                    remember(1039)
                    ok((response.status,response.json()))
                finally:
                    ui_gate['id']=None
                expect(page.locator('#lora-ready-cart')).to_be_visible()
                line(1039,1)
            check('C01 UI add velvet',ui_add)
            check('C02 repeated add',lambda:(ok(add(1039,2)),line(1039,3)))
            check('C03 repeated overstock',lambda:unchanged(lambda:add(1039,3),409))
            check('C04 zero velvet',lambda:unchanged(lambda:add(1040,1),409))
            check('C05 zero tulle',lambda:unchanged(lambda:add(1045,1),409))
            check('C06 invalid quantity zero',lambda:unchanged(lambda:add(1039,0),400))
            check('C07 invalid quantity fractional',lambda:unchanged(lambda:add(1039,'1.5'),400))
            check('C08 legacy add tulle',lambda:(ok(add(1044,2,True)),line(1044,2)))
            check('C09 legacy overstock',lambda:unchanged(lambda:add(1044,5,True),409))
            check('C10 legacy zero stock',lambda:unchanged(lambda:add(1045,1,True),409))
            check('C11 mixed cart',lambda:require(cart()['cart_count']==baseline_count+5 and len(cart()['items'])==len(baseline)+2,'mixed cart count'))
            key=line(1039,3)
            check('C12 update to exact stock',lambda:(ok(update(key,5)),line(1039,5)))
            check('C13 update overstock',lambda:unchanged(lambda:update(key,6),409))
            check('C14 update fractional',lambda:unchanged(lambda:update(key,'2.5'),400))
            check('C15 reduce quantity',lambda:(ok(update(key,1)),line(1039,1)))
            check('C16 separate shade',lambda:(ok(add(1041,1)),line(1041,1)))
            check('C17 physical stocks unchanged',lambda:require(all(quote(r[1])['stock']==r[7] for r in MATRIX),'stock changed'))
        except Exception as e:
            print('QA_STOP',type(e).__name__,str(e)[:160] if isinstance(e,AssertionError) else '',flush=True)
        finally:
            if started:
                try:
                    # Recover only new pilot lines, never baseline keys, even after timeout.
                    for x in cart()['items']:
                        if x['cart_key'] not in baseline and x['variation_id'] in IDS and x['product_id']==next(r[0] for r in MATRIX if r[1]==x['variation_id']): owned[x['cart_key']]=x['variation_id']
                    cleanup(); cleanup_ok=True
                except Exception as e: print('QA_CART_CLEANUP HOLD',type(e).__name__,flush=True)
            ctx.unroute_all(behavior='wait')
            ctx.close(); browser.close()
    print('COMMERCE_CART_SUMMARY',sum(results),'/',len(results),'EXPECTED',17,flush=True)
    return 0 if len(results)==17 and all(results) and cleanup_ok else 1
if __name__=='__main__':
    try: sys.exit(main())
    except Exception as e: print('QA_BLOCKED',type(e).__name__,flush=True); sys.exit(2)
