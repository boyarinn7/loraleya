"""LORA-DELIVERY-01: guarded interactive checkout observation.
No order submission, no order 1048 access, no production requests.
Unknown AJAX actions are blocked and reported for source review.
"""
import json,re,sys
from urllib.parse import urlsplit,parse_qs
from html import unescape
from runtime import BASE,ORIGIN,AJAX,credentials,safe_url,cart_request,sync_playwright
from commerce_readonly import allowed_get,require
UUID='3165b19c-112d-4d04-bc44-98547185f144'
def main():
    v=credentials()
    with sync_playwright() as pw:
        browser=pw.chromium.launch(headless=False)
        ctx=browser.new_context(http_credentials={'username':v['username'],'password':v['password'],'origin':ORIGIN},storage_state=v.get('state'),service_workers='block',viewport={'width':1366,'height':900})
        page=ctx.new_page()
        events=[]; blocked=set(); errors=[]; checkout=set(); state={'nonce':None}
        def log(*a): print(*a,flush=True)
        def fields(req):
            return parse_qs(req.post_data or '',keep_blank_values=True) if req.method=='POST' else parse_qs(urlsplit(req.url).query,keep_blank_values=True)
        def guard(route):
            req=route.request; u=urlsplit(req.url); q=parse_qs(u.query); f=fields(req); action=f.get('action',[''])[0]; wc=q.get('wc-ajax',[''])[0]
            is_test=u.scheme=='https' and u.netloc=='loraleya.ru' and u.path.startswith('/test/') and '%' not in u.path and '..' not in u.path
            static=allowed_get(req)
            doc=is_test and req.method=='GET' and req.resource_type=='document' and safe_url(req.url) and not u.query and (req.url==BASE or req.url in checkout)
            update=is_test and u.path== '/test/' and req.method=='POST' and q=={'wc-ajax':['update_order_review']} and len(req.post_data or '')<32000
            read=cart_request(req)
            mapasset=req.method=='GET' and u.scheme=='https' and (u.hostname in ('api-maps.yandex.ru','suggest-maps.yandex.ru','geocode-maps.yandex.ru','yastatic.net','maps.yandex.ru','core-renderer-tiles.maps.yandex.net','core-renderer-tiles.maps.yandex.ru') or bool(re.fullmatch(r'[a-z0-9-]+\.maps\.yandex\.net',u.hostname or ''))) and req.resource_type in ('script','stylesheet','image','font','xhr','fetch')
            if not (static or doc or update or read or mapasset):
                if req.resource_type in ('xhr','fetch','document'):
                    tag=(req.method,u.hostname,u.path,action if re.fullmatch('[a-zA-Z0-9_]{1,80}',action) else '',wc if re.fullmatch('[a-zA-Z0-9_]{1,80}',wc) else '')
                    if tag not in blocked: blocked.add(tag); log('BLOCKED',*tag)
                route.abort(); return
            response=None
            try:
                if mapasset:
                    route.continue_(); return
                response=route.fetch(max_redirects=0,timeout=30000)
                if 300<=response.status<400 and response.status!=304:
                    log('BLOCKED_REDIRECT',u.path,response.status); route.abort(); return
                if update:
                    nested=parse_qs(f.get('post_data',[''])[0],keep_blank_values=True)
                    ident=f.get('fivepost_point_id',nested.get('fivepost_point_id',['']))[0]
                    zone=f.get('fivepost_point_zone',nested.get('fivepost_point_zone',['']))[0]
                    result='INVALID_JSON'; shipping=''; total=''; warning=False
                    try:
                        j=response.json(); result=str(j.get('result','MISSING'))
                        frag=j.get('fragments',{})
                        table=frag.get('.woocommerce-checkout-review-order-table','')
                        warning=bool(re.search(r'Warning:|Fatal error|TypeError|Deprecated:',response.text(),re.I))
                        # Parse only monetary values, not contact fields or raw HTML.
                        if table:
                            prices=page.evaluate("""html=>{const d=new DOMParser().parseFromString(html,'text/html');return [Array.from(d.querySelectorAll('.woocommerce-shipping-totals .amount')).map(x=>x.textContent),Array.from(d.querySelectorAll('.order-total .amount')).map(x=>x.textContent)]}""",table)
                            shipping,total=prices
                    except Exception: pass
                    row={'http':response.status,'result':result,'uuid':ident if ident==UUID else ('OTHER' if ident else ''),'zone':zone if re.fullmatch(r'\d{1,5}',zone) else '', 'shipping_amounts':shipping,'total_amounts':total,'php_warning':warning}
                    events.append(row); log('CHECKOUT_AJAX',json.dumps(row,ensure_ascii=False))
                if response.status>=400: log('HTTP_ERROR',response.status,u.path)
                route.fulfill(response=response)
            except Exception as e:
                log('NETWORK_ERROR',u.path,type(e).__name__)
                try: route.abort()
                except Exception: pass
            finally:
                if response is not None:
                    try: response.dispose()
                    except Exception: pass
        ctx.route('**/*',guard); ctx.route_web_socket('**/*',lambda ws:ws.close())
        page.on('pageerror',lambda e:(errors.append(type(e).__name__),log('JS_ERROR',type(e).__name__)))
        try:
            r=page.goto(BASE,wait_until='domcontentloaded',timeout=90000)
            require(r and r.status==200 and page.url==BASE,'staging access')
            cfg=page.evaluate('window.loraleya || {}')
            require(cfg.get('ajax_url')==AJAX,'AJAX endpoint')
            nonce=cfg.get('nonce',''); require(re.fullmatch('[A-Za-z0-9]{1,64}',nonce),'nonce')
            def cart():
                r=ctx.request.post(AJAX,form={'action':'loraleya_get_cart','nonce':nonce},max_redirects=0,timeout=30000)
                try:
                    require(r.status==200,'cart HTTP'); j=r.json(); require(j.get('success') is True,'cart response'); return j['data']
                finally:r.dispose()
            c=cart(); rows=[(x['product_id'],x['variation_id'],x['quantity']) for x in c['items']]
            log('CART',rows)
            require(rows==[(39,418,1)],'CONTROL_CART_REQUIRED')
            require(float(c['items'][0]['price_raw'])==980,'control price')
            # Discover checkout link from cart page only, not a guessed endpoint.
            cart_url=cfg.get('cart_url',''); require(safe_url(cart_url) and not urlsplit(cart_url).query,'cart URL')
            checkout.add(cart_url)
            page.goto(cart_url,wait_until='domcontentloaded',timeout=90000)
            link=page.locator('a.checkout-button').first
            href=link.get_attribute('href',timeout=15000)
            require(href and safe_url(href) and not urlsplit(href).query,'checkout URL')
            checkout.add(href)
            page.goto(href,wait_until='domcontentloaded',timeout=90000)
            page.locator('form.checkout').wait_for(timeout=20000)
            page.evaluate("""()=>{document.addEventListener('submit',e=>{e.preventDefault();e.stopImmediatePropagation()},true);document.addEventListener('click',e=>{if(e.target.closest('#place_order')){e.preventDefault();e.stopImmediatePropagation()}},true)}""")
            log('READY: select Saint Petersburg and 5POST-01125 in browser. Do not submit. Close browser tab when done.')
            while not page.is_closed():
                try: page.wait_for_timeout(500)
                except Exception: break
            log('SUMMARY','AJAX',len(events),'JS_ERRORS',len(errors),'BLOCKED',len(blocked),'MATCH_UUID_ZONE',any(x['uuid']==UUID and x['zone']=='3' for x in events))
        except Exception as e: log('QA_STOP',type(e).__name__,str(e)[:120] if isinstance(e,AssertionError) else '')
        finally:
            ctx.close();browser.close()
if __name__=='__main__':main()
