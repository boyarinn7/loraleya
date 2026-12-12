"""Legacy textile add/update regression on existing staging cart.
Preserves all initial lines; adds one unit of an existing textile then restores quantity.
No checkout, stock write, order, payment or external request.
"""
import json
import sys
import re
from html import unescape
from decimal import Decimal
from runtime import BASE, ORIGIN, AJAX, credentials, sync_playwright, cart_request
from commerce_readonly import IDS, allowed_get, require, price_number

def main():
    vault=credentials()
    if not vault.get('state'): print('QA_BLOCKED SAVED_WP_SESSION_REQUIRED'); return 2
    with sync_playwright() as pw:
        browser=pw.chromium.launch(headless=True)
        ctx=browser.new_context(http_credentials={'username':vault['username'],'password':vault['password'],'origin':ORIGIN},storage_state=vault['state'],service_workers='block')
        def guard(route):
            response=None
            try:
                if not (allowed_get(route.request) or cart_request(route.request)): route.abort(); return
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
        nonce=None
        target=None
        original=None
        started=False
        passed=False
        restored=False
        def call(action,fields):
            require(action in ('loraleya_get_cart','loraleya_add_to_cart','loraleya_update_cart_item'),'action')
            if action=='loraleya_get_cart': require(not fields,'read schema')
            elif action=='loraleya_add_to_cart':
                require(target is not None and fields==add_fields(),'add scope')
            else:
                require(target is not None and fields=={'cart_key':target['cart_key'],'quantity':str(target['quantity'])},'restore scope')
            r=ctx.request.post(AJAX,form={'action':action,'nonce':nonce,**fields},max_redirects=0,timeout=30000)
            try:
                require(r.status==200,'HTTP '+str(r.status))
                j=r.json(); require(j.get('success') is True,'AJAX rejected')
                return j['data']
            finally: r.dispose()
        def cart(): return call('loraleya_get_cart',{})
        def fingerprint(x):
            return (x['product_id'],x['variation_id'],x['quantity'],str(x['price_raw']),x['subtotal'],json.dumps(x['variation'],sort_keys=True,ensure_ascii=False))
        def snapshot(c): return {x['cart_key']:fingerprint(x) for x in c['items']}
        def add_fields():
            return {'product_id':str(target['product_id']),'variation_id':str(target['variation_id']),'quantity':'1',**{'variation['+k+']':str(v) for k,v in target['variation'].items()}}
        try:
            r=page.goto(BASE,wait_until='domcontentloaded',timeout=90000)
            require(r is not None and r.status==200 and page.url==BASE,'page access')
            require(page.evaluate('window.loraleya && window.loraleya.ajax_url')==AJAX,'endpoint')
            nonce=page.evaluate('window.loraleya && window.loraleya.nonce')
            require(bool(re.fullmatch('[A-Za-z0-9]{1,64}',nonce or '')),'nonce')
            original=cart()
            require(original['items'] and not any(x['variation_id'] in IDS or x['product_id'] in (1038,1043) for x in original['items']),'expected existing nonpilot cart')
            candidates=[x for x in original['items'] if x['variation_id']>0 and x['variation'] and x['quantity']==1 and x['name'].lower().startswith(('дорожка','скатерть'))]
            require(bool(candidates),'no known textile candidate')
            target=candidates[0]
            key=target['cart_key']
            print('QA_TEXTILE_BASELINE',len(original['items']),'LINES',original['cart_count'],'UNITS',flush=True)
            print('QA_TEXTILE_TARGET',target['product_id'],target['variation_id'],flush=True)
            started=True
            added=call('loraleya_add_to_cart',add_fields())
            current=cart()
            require(added['cart_key']==key,'legacy add did not merge')
            before=snapshot(original); after=snapshot(current)
            require(set(after)==set(before),'cart keys changed')
            require(all(after[k]==before[k] for k in before if k!=key),'other cart lines changed')
            x=next(x for x in current['items'] if x['cart_key']==key)
            require(x['quantity']==target['quantity']+1 and x['product_id']==target['product_id'] and x['variation_id']==target['variation_id'] and x['variation']==target['variation'],'textile variation or quantity')
            require(Decimal(str(x['price_raw']))==Decimal(str(target['price_raw'])),'price')
            require(price_number(unescape(re.sub('<[^>]+>','',x['subtotal'])))==Decimal(str(x['price_raw']))*x['quantity'],'subtotal')
            require(current['cart_count']==original['cart_count']+1,'cart count')
            passed=True; print('QA_TEXTILE_ADD PASS',flush=True)
        except Exception as e:
            print('QA_TEXTILE_STOP',type(e).__name__,str(e)[:160] if isinstance(e,AssertionError) else '',flush=True)
        finally:
            if started:
                try:
                    current=cart(); before=snapshot(original); after=snapshot(current)
                    require(set(after)==set(before),'unexpected cart keys; no automatic restore')
                    require(all(after[k]==before[k] for k in before if k!=target['cart_key']),'other lines changed; no automatic restore')
                    x=next(x for x in current['items'] if x['cart_key']==target['cart_key'])
                    require(x['product_id']==target['product_id'] and x['variation_id']==target['variation_id'] and x['variation']==target['variation'],'restore identity')
                    require(x['quantity'] in (target['quantity'],target['quantity']+1),'unexpected quantity; no automatic restore')
                    if x['quantity']!=target['quantity']: call('loraleya_update_cart_item',{'cart_key':target['cart_key'],'quantity':str(target['quantity'])})
                    final=cart()
                    require(snapshot(final)==before and final['cart_count']==original['cart_count'] and final['cart_total']==original['cart_total'],'restore comparison')
                    restored=True; print('QA_TEXTILE_RESTORE PASS',flush=True)
                except Exception as e: print('QA_TEXTILE_RESTORE HOLD',type(e).__name__,flush=True)
            ctx.unroute_all(behavior='wait')
            ctx.close(); browser.close()
    print('QA_TEXTILE_SUMMARY',int(passed)+int(restored),'/ 2',flush=True)
    return 0 if passed and restored else 1
if __name__=='__main__':
    try: sys.exit(main())
    except Exception as e: print('QA_BLOCKED',type(e).__name__,flush=True); sys.exit(2)
