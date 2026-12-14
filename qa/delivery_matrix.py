"""LORA-DELIVERY-01: guarded interactive checkout observation.
No order submission, no order 1048 access, no production requests.
Expanded comparison matrix: fresh guest desktop/mobile staging sessions.
Unknown AJAX actions are blocked and reported for source review.
"""
import json,re,sys
from decimal import Decimal
from urllib.parse import urlsplit,parse_qs
from html import unescape
from runtime import BASE,ORIGIN,AJAX,credentials,safe_url,cart_request,sync_playwright
from commerce_readonly import allowed_get,require
UUID='3165b19c-112d-4d04-bc44-98547185f144'
def main():
    v=credentials()
    with sync_playwright() as pw:
        print('QA_STAGE BROWSER_LAUNCH',flush=True)
        browser=pw.chromium.launch(headless=False,timeout=60000)
        ctx=browser.new_context(http_credentials={'username':v['username'],'password':v['password'],'origin':ORIGIN},storage_state=None if '--guest' in sys.argv else v.get('state'),service_workers='block',viewport={'width':390,'height':844} if '--mobile' in sys.argv else {'width':1366,'height':900},is_mobile='--mobile' in sys.argv,has_touch='--mobile' in sys.argv)
        print('QA_STAGE CONTEXT_CREATED',flush=True)
        page=ctx.new_page()
        print('QA_STAGE PAGE_CREATED',flush=True)
        events=[]; blocked=set(); errors=[]; checkout=set(); state={'nonce':None}; http_errors=[]
        def log(*a): print(*a,flush=True)
        def fields(req):
            return parse_qs(req.post_data or '',keep_blank_values=True) if req.method=='POST' else parse_qs(urlsplit(req.url).query,keep_blank_values=True)
        def guard(route):
            req=route.request; u=urlsplit(req.url); q=parse_qs(u.query); f=fields(req); action=f.get('action',[''])[0]; wc=q.get('wc-ajax',[''])[0]
            is_test=u.scheme=='https' and u.netloc=='loraleya.ru' and u.path.startswith('/test/') and '%' not in u.path and '..' not in u.path
            static=allowed_get(req)
            doc=is_test and req.method=='GET' and req.resource_type=='document' and safe_url(req.url) and not u.query and (req.url==BASE or req.url in checkout)
            update=is_test and u.path in ('/test/','/test/checkout/') and req.method=='POST' and q=={'wc-ajax':['update_order_review']} and len(req.post_data or '')<32000
            read=cart_request(req)
            # Guest fixture only: add exact known textile, no real order.
            fixture=( '--guest' in sys.argv and req.url==AJAX and req.method=='POST' and f.get('action')==['loraleya_add_to_cart'] and f.get('product_id')==['39'] and f.get('variation_id')==['418'] and f.get('quantity')==['1'] and f.get('nonce')==[state['nonce']] and set(f)<={'action','nonce','product_id','variation_id','quantity'})
            # The observed frontend lookup can carry an empty order_id or a
            # cache-busting query. Match the exact endpoint and action, not the
            # literal URL; reject any actual order reference or alternate route.
            map_candidate=(is_test and u.path==urlsplit(AJAX).path and req.method=='POST'
                           and action=='fivepost_load_points')
            map_action_ok=(set(f.get('action',[]))=={'fivepost_load_points'}
                           and set(q.get('action',[]))<={'fivepost_load_points'})
            map_route_ok=not any(k.lower() in ('wc-ajax','rest_route','add-to-cart','pay_for_order','remove_item') for k in q)
            map_order_ok=all(str(x).strip().lower() in ('','0','-1','null','undefined','false')
                             for data in (q,f) for k,vals in data.items()
                             if k.lower() in ('order_id','order','order_key','orderid','order-id','orderkey')
                             for x in vals)
            map_size_ok=len(req.post_data or '')<=200000
            points=map_candidate and map_action_ok and map_route_ok and map_order_ok and map_size_ok
            if map_candidate and not points:
                log('MAP_GUARD_DENIAL','action',map_action_ok,'route',map_route_ok,'order',map_order_ok,'size',map_size_ok)
            mapasset=req.method=='GET' and u.scheme=='https' and (u.hostname in ('api-maps.yandex.ru','suggest-maps.yandex.ru','geocode-maps.yandex.ru','yastatic.net','maps.yandex.ru','core-renderer-tiles.maps.yandex.net','core-renderer-tiles.maps.yandex.ru') or bool(re.fullmatch(r'[a-z0-9-]+\.maps\.yandex\.net',u.hostname or ''))) and req.resource_type in ('script','stylesheet','image','font','xhr','fetch')
            if not (static or doc or update or read or points or mapasset or fixture):
                if req.resource_type in ('xhr','fetch','document'):
                    tag=(req.method,u.hostname,u.path,action if re.fullmatch('[a-zA-Z0-9_]{1,80}',action) else '',wc if re.fullmatch('[a-zA-Z0-9_]{1,80}',wc) else '')
                    if tag not in blocked: blocked.add(tag); log('BLOCKED',*tag)
                route.abort(); return
            response=None
            try:
                if mapasset:
                    route.continue_(); return
                if not (update or points):
                    route.continue_(); return
                response=route.fetch(max_redirects=0,timeout=30000)
                if 300<=response.status<400 and response.status!=304:
                    log('BLOCKED_REDIRECT',u.path,response.status); route.abort(); return
                if points:
                    body=response.text()
                    try:
                        jmap=response.json(); json_kind=type(jmap).__name__
                    except Exception: json_kind='INVALID_JSON'
                    log('MAP_AJAX',response.status,'JSON',json_kind,'TARGET_UUID_IN_RESPONSE',UUID in body,'PHP_WARNING',bool(re.search(r'Warning:|Fatal error|TypeError|Deprecated:',body,re.I)))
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
                            from html.parser import HTMLParser
                            class Amounts(HTMLParser):
                                def __init__(self): super().__init__(); self.row=''; self.capture=False; self.values={'shipping':[],'total':[]}
                                def handle_starttag(self,tag,attrs):
                                    cl=dict(attrs).get('class','').split()
                                    if tag=='tr': self.row='shipping' if 'woocommerce-shipping-totals' in cl else ('total' if 'order-total' in cl else '')
                                    if self.row and 'amount' in cl: self.capture=True; self.values[self.row].append('')
                                def handle_data(self,data):
                                    if self.capture and self.row: self.values[self.row][-1]+=data
                                def handle_endtag(self,tag):
                                    if tag=='span': self.capture=False
                                    if tag=='tr': self.row=''; self.capture=False
                            p=Amounts();p.feed(table);shipping,total=p.values['shipping'],p.values['total']
                    except Exception: pass
                    consent={k:bool(nested.get(k,[''])[0]) for k in ('ll_privacy_consent','ll_offer_consent')}
                    city=nested.get('billing_city',[''])[0]
                    city=city if city in ('Москва','Санкт-Петербург','Раменское','Казань') else 'OTHER'
                    row={'city':city,'consent_post':consent,'http':response.status,'result':result,'uuid':ident if re.fullmatch(r'[0-9a-fA-F-]{36}',ident) else ('OTHER' if ident else ''),'zone':zone if re.fullmatch(r'\d{1,5}',zone) else '', 'shipping_amounts':shipping,'total_amounts':total,'php_warning':warning}
                    events.append(row); log('CHECKOUT_AJAX',json.dumps(row,ensure_ascii=False))
                if response.status>=400: log('HTTP_ERROR',response.status,u.path)
                route.fulfill(response=response)
            except Exception as e:
                log('NETWORK_ERROR',u.path,type(e).__name__, 'TIMEOUT' if 'Timeout' in str(e) else 'OTHER')
                try: route.abort()
                except Exception: pass
            finally:
                if response is not None:
                    try: response.dispose()
                    except Exception: pass
        ctx.route('**/*',guard); ctx.route_web_socket('**/*',lambda ws:ws.close())
        page.on('response',lambda r:(http_errors.append(r.status),log('HTTP_ERROR',r.status,urlsplit(r.url).hostname,urlsplit(r.url).path)) if r.status>=400 else None)
        page.on('pageerror',lambda e:(errors.append(type(e).__name__),log('JS_ERROR',type(e).__name__)))
        try:
            stage='HOME_NAVIGATION'; log('QA_STAGE',stage)
            r=page.goto(BASE,wait_until='commit',timeout=90000)
            require(r and r.status==200 and page.url==BASE,'staging access')
            stage='HOME_JS'; log('QA_STAGE',stage,'HTTP',r.status)
            page.wait_for_function('window.loraleya && window.loraleya.nonce',timeout=60000)
            cfg=page.evaluate('window.loraleya || {}')
            require(cfg.get('ajax_url')==AJAX,'AJAX endpoint')
            nonce=cfg.get('nonce',''); require(re.fullmatch('[A-Za-z0-9]{1,64}',nonce),'nonce')
            def cart():
                r=ctx.request.post(AJAX,form={'action':'loraleya_get_cart','nonce':nonce},max_redirects=0,timeout=30000)
                try:
                    require(r.status==200,'cart HTTP'); j=r.json(); require(j.get('success') is True,'cart response'); return j['data']
                finally:r.dispose()
            state['nonce']=nonce
            stage='CART_READ'; log('QA_STAGE',stage)
            c=cart()
            if '--guest' in sys.argv:
                require(not c['items'],'fresh guest cart not empty')
                stage='GUEST_FIXTURE'; log('QA_STAGE',stage)
                r=ctx.request.post(AJAX,form={'action':'loraleya_add_to_cart','nonce':nonce,'product_id':'39','variation_id':'418','quantity':'1'},max_redirects=0,timeout=30000)
                try: require(r.status==200 and r.json().get('success') is True,'guest fixture rejected')
                finally:r.dispose()
                c=cart()
            rows=[(x['product_id'],x['variation_id'],x['quantity']) for x in c['items']]
            log('CART',rows)
            expected_rows=[(39,418,1)] if '--guest' in sys.argv else [(39,418,1),(50,718,1)]
            require(sorted(rows)==sorted(expected_rows),'EXPECTED_CART_REQUIRED')
            control=next(x for x in c['items'] if (x['product_id'],x['variation_id'])==(39,418))
            require(Decimal(str(control['price_raw']))==Decimal('980'),'control price')
            baseline=sorted((x['cart_key'],x['product_id'],x['variation_id'],x['quantity'],str(x['price_raw'])) for x in c['items'])
            subtotal=sum((Decimal(str(x['price_raw']))*x['quantity'] for x in c['items']),Decimal('0'))
            log('CART_LINES',json.dumps([{'product':x['product_id'],'variation':x['variation_id'],'qty':x['quantity'],'unit_price':str(x['price_raw'])} for x in c['items']]))
            log('CART_ITEMS_TOTAL',str(subtotal),'EXPECTED_MOSCOW_MO',str(subtotal),'EXPECTED_OTHER_REGIONS',str(subtotal+Decimal('250')))
            log('CART_PRESERVE_MODE','no cart mutations in authenticated session')
            # Exact checkout path independently confirmed by Owner screenshot.
            href=BASE+'checkout/'
            checkout.add(href)
            stage='CHECKOUT_NAVIGATION'; log('QA_STAGE',stage)
            page.goto(href,wait_until='commit',timeout=90000)
            stage='CHECKOUT_FORM'; log('QA_STAGE',stage)
            page.locator('form.checkout').wait_for(timeout=60000)
            stage='INTERACTIVE'; log('QA_STAGE',stage)
            page.evaluate("""()=>{document.addEventListener('submit',e=>{e.preventDefault();e.stopImmediatePropagation()},true);document.addEventListener('click',e=>{if(e.target.closest('#place_order')){e.preventDefault();e.stopImmediatePropagation()}},true)}""")
            def inspect():
                return page.evaluate("""()=>{const fields=['ll_privacy_consent','ll_offer_consent'].map(k=>{const e=document.getElementById(k);return {id:k,present:!!e,checked:!!e?.checked,links:Array.from(e?.closest('p')?.querySelectorAll('a')||[]).map(a=>({href:a.href,text:a.textContent.trim()}))}});const t=document.querySelector('.woocommerce-checkout-review-order-table');return {fields,shipping:Array.from(document.querySelectorAll('input[name^=shipping_method]:checked')).map(e=>e.value),total:t?.querySelector('.order-total')?.innerText||'',subtotal:t?.querySelector('.cart-subtotal')?.innerText||'',delivery:document.querySelector('.ll-delivery-tariff')?.innerText||'',labels:Array.from(document.querySelectorAll('input[name^=shipping_method]')).map(e=>e.closest('li')?.innerText||''),point:document.querySelector('[name=fivepost_point_id]')?.value||'',zone:document.querySelector('[name=fivepost_point_zone]')?.value||'',notices:Array.from(document.querySelectorAll('.woocommerce-error,.woocommerce-message')).map(e=>e.innerText).filter(t=>/достав|ПВЗ|согласи|оферт/i.test(t)).map(t=>t.slice(0,200)),overflow:document.documentElement.scrollWidth>innerWidth}}""")
            previous=None
            log('READY: test Moscow, Ramenskoye, Saint Petersburg and Kazan; switch pickup point; toggle consent; do not submit. Close tab when done.')
            while not page.is_closed():
                try:
                    page.wait_for_timeout(1000)
                    sample=inspect()
                    if sample!=previous:
                        log('CHECKOUT_UI',json.dumps(sample,ensure_ascii=False)); previous=sample
                except Exception: break
            log('SUMMARY','AJAX',len(events),'JS_ERRORS',len(errors),'HTTP_ERRORS',len(http_errors),'BLOCKED',len(blocked),'MATCH_UUID_ZONE',any(x['uuid']==UUID and x['zone']=='3' for x in events))
            if browser.is_connected():
                try:
                    final=cart()
                    final_rows=sorted((x['cart_key'],x['product_id'],x['variation_id'],x['quantity'],str(x['price_raw'])) for x in final['items'])
                    log('CART_PRESERVED',final_rows==baseline)
                except Exception:log('CART_PRESERVED','UNVERIFIED')
            else:log('CART_PRESERVED','UNVERIFIED_BROWSER_CLOSED')
        except Exception as e:
            log('QA_STOP',stage,type(e).__name__,str(e)[:120] if isinstance(e,AssertionError) else '')
            if not page.is_closed():
                log('QA_PAGE',urlsplit(page.url).hostname,urlsplit(page.url).path)
                log('QA_PAGE_STATE',page.evaluate('document.readyState'))
                log('QA_INSPECT: browser remains open; close it when finished.')
                while not page.is_closed():
                    try:page.wait_for_timeout(500)
                    except Exception:break
        finally:
            try:ctx.close()
            except Exception:pass
            try:browser.close()
            except Exception:pass
if __name__=='__main__':main()
