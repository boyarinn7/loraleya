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
from commerce_readonly import allowed_get,require,quote_fields,price_number
from checks.functional import modal_to_form
from html.parser import HTMLParser
from urllib.parse import urljoin

class PublicHTML(HTMLParser):
    def __init__(self):
        super().__init__(); self.links=[]; self.anchor=None; self.heading=None; self.headings=[]; self.password=False; self.checkout=False; self.title=''; self.in_title=False
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=='a': self.anchor=[a.get('href',''),'']
        if tag in ('h1','h2'): self.heading=''
        if tag=='title': self.in_title=True
        if tag=='input' and a.get('type')=='password':self.password=True
        if tag=='form' and 'checkout' in a.get('class','').split():self.checkout=True
    def handle_data(self,d):
        if self.anchor is not None:self.anchor[1]+=d
        if self.heading is not None:self.heading+=d
        if self.in_title:self.title+=d
    def handle_endtag(self,tag):
        if tag=='a' and self.anchor is not None:self.links.append(tuple(self.anchor));self.anchor=None
        if tag in ('h1','h2') and self.heading is not None:self.headings.append(self.heading.strip());self.heading=None
        if tag=='title':self.in_title=False

def public_get(api,url,base):
    u=urlsplit(url); root=urlsplit(base)
    if u.scheme!='https' or u.netloc!='loraleya.ru' or u.query or u.fragment or '%' in u.path or '..' in u.path or not u.path.startswith(root.path) or (root.path=='/' and u.path.startswith('/test/')) or any(x in u.path for x in ('wp-admin','wp-login','wp-json','wp-cron','order-pay','order-received','my-account','xmlrpc')):
        print('PUBLIC_DENIED',u.path,flush=True);return None
    response=None
    try:
        response=api.get(url,max_redirects=0,timeout=30000)
        print('PUBLIC_GET',u.path,'HTTP',response.status,flush=True)
        if response.status!=200:return None
        p=PublicHTML();p.feed(response.text())
        print('PUBLIC_CONTENT',u.path,'TITLE',p.title.strip()[:120],'H1_H2',p.headings[:3],'PASSWORD_FORM',p.password,'CHECKOUT_FORM',p.checkout,flush=True)
        return p
    except Exception as e: print('PUBLIC_STOP',u.path,type(e).__name__,flush=True);return None
    finally:
        if response is not None:response.dispose()

def catalog_audit(api,base):
    home=public_get(api,base,base)
    if not home:
        print('CATALOG_LINK HOLD',base,flush=True);return
    urls={urljoin(base,h) for h,t in home.links if ' '.join(t.lower().split())=='каталог'}
    if not urls: print('CATALOG_LINK NOT_FOUND',base,flush=True)
    for url in sorted(urls):
        print('CATALOG_MENU_TARGET',urlsplit(url).path,flush=True)
        p=public_get(api,url,base)
        print('CATALOG_TARGET',urlsplit(url).path,'PASS_HTTP_PAGE' if p and not p.password else 'HOLD',flush=True)

def legal_audit(api,base,explicit=None):
    print('LEGAL_SCOPE',base,flush=True)
    home=public_get(api,base,base)
    candidates={'offer':set(),'privacy':set()}
    if home:
        for href,label in home.links:
            label=label.lower()
            if 'оферт' in label:candidates['offer'].add(urljoin(base,href))
            if 'политик' in label or 'персональн' in label:candidates['privacy'].add(urljoin(base,href))
    if explicit:
        for f in explicit:
            k='privacy' if f['id']=='ll_privacy_consent' else 'offer'
            for a in f['links']:
                url=a['href']; print('CHECKOUT_LEGAL_LINK',k,urlsplit(url).path,flush=True)
                if urlsplit(url).path==urlsplit(base+'checkout/').path:print('LEGAL_SELF_LINK FAIL',k,flush=True)
                else:candidates[k].add(url)
    for k,urls in candidates.items():
        if not urls:print('LEGAL_LINK_NOT_FOUND',k,flush=True)
        for url in sorted(urls):
            p=public_get(api,url,base)
            if p is not None:
                heading=' '.join([p.title]+p.headings).lower()
                match=('оферт' in heading) if k=='offer' else ('политик' in heading or 'персональн' in heading)
                print('LEGAL_DOCUMENT',k,urlsplit(url).path,'TITLE_MATCH',match,'PASSWORD_FORM',p.password,flush=True)
    if base==ORIGIN+'/':
        # Public GET only; never populate a production cart or post checkout.
        public_get(api,base+'checkout/',base)
        for suffix in ('individualnyy-zakaz/','catalog/'):
            public_get(api,base+suffix,base)

UUID='3165b19c-112d-4d04-bc44-98547185f144'
def main():
    v=credentials()
    search_only='--search-only' in sys.argv
    require('--guest' not in sys.argv,'followup uses authenticated test session; guest probe is separate')
    with sync_playwright() as pw:
        print('QA_STAGE PUBLIC_COMPARISON',flush=True)
        public=pw.request.new_context()
        try:
            if search_only:catalog_audit(public,ORIGIN+'/')
            else:legal_audit(public,ORIGIN+'/')
        finally:public.dispose()
        if not search_only:
            guest=pw.request.new_context(http_credentials={'username':v['username'],'password':v['password'],'origin':ORIGIN})
            try:
                g=public_get(guest,BASE,BASE)
                print('GUEST_ACCESS_PROBE','AUTH_FORM' if g and g.password else ('PUBLIC_HTML_ONLY' if g else 'HOLD'),'NO_WP_SESSION',flush=True)
            finally:guest.dispose()
        print('QA_STAGE BROWSER_LAUNCH',flush=True)
        browser=pw.chromium.launch(headless=False,timeout=60000)
        ctx=browser.new_context(http_credentials={'username':v['username'],'password':v['password'],'origin':ORIGIN},storage_state=v.get('state'),service_workers='block',viewport={'width':1366,'height':900} if search_only else {'width':390,'height':844},is_mobile=not search_only,has_touch=not search_only)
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
            if not (static or doc or update or read or points or mapasset or fixture or quote_fields(req)):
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
        if search_only:
            def map_response(r):
                u=urlsplit(r.url)
                if u.hostname and ('yandex' in u.hostname) and r.request.resource_type in ('xhr','fetch','script'):
                    log('MAP_EXTERNAL_HTTP',r.status,u.hostname,r.request.resource_type)
            page.on('response',map_response)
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
            log('CART_PRESERVE_MODE','read only cart' if search_only else 'temporary exact fixture mutations with finally restoration')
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
            if search_only:
                stage='SEARCH_ONLY'
                catalog_audit(ctx.request,BASE)
                log('SEARCH_START_UI',json.dumps(inspect(),ensure_ascii=False))
                log('READY_SEARCH: open the map in Kazan, search for Аделя Кутуя, 16. Do not select or submit an order. Close the browser tab after the result.')
                previous=None
                while not page.is_closed():
                    try:
                        page.wait_for_timeout(500)
                        observation=page.evaluate("""()=>{const t=document.body.innerText;const norm=s=>s.toLowerCase().replace(/ё/g,'е');return {target_input:Array.from(document.querySelectorAll('input')).some(e=>e.getClientRects().length&&/аделя\\s+кутуя/i.test(e.value)),service_error:/сервер не смог обработать запрос|ошибка поиска|не удалось выполнить поиск/i.test(t),no_results:/ничего не найдено|по вашему запросу ничего/i.test(t),suggestions:Array.from(document.querySelectorAll('[role=option],[class*=suggest-item],[class*=suggest__item],[class*=search__result]')).filter(e=>e.getClientRects().length&&/аделя\\s+кутуя/i.test(e.innerText)).length}}""")
                        if observation!=previous:
                            log('SEARCH_DOM',json.dumps(observation,ensure_ascii=False));previous=observation
                    except Exception:break
                log('SEARCH_SUMMARY','AJAX',len(events),'JS_ERRORS',len(errors),'HTTP_ERRORS',len(http_errors),'BLOCKED',len(blocked))
                if browser.is_connected():
                    try:
                        final=cart()
                        final_fp=sorted((x['cart_key'],x['product_id'],x['variation_id'],x['quantity'],str(x['price_raw'])) for x in final['items'])
                        log('CART_PRESERVED',final_fp==baseline)
                    except Exception:log('CART_PRESERVED','UNVERIFIED')
                return
            stage='LEGAL_MOBILE'
            start=inspect();log('MOBILE_INITIAL',json.dumps(start,ensure_ascii=False))
            legal_audit(ctx.request,BASE,start['fields'])
            for f in start['fields']:
                log('CONSENT_CONTROL',f['id'],'PRESENT',f['present'],'INITIAL_CHECKED',f['checked'])
            for k in ('ll_privacy_consent','ll_offer_consent'):
                page.locator('#'+k).check()
            # One selected regional point is enough: geography was already proven.
            log('READY_MOBILE: choose one pickup point in Saint Petersburg or Kazan. Do not close the window; remaining checks are automatic.')
            selected=None
            for tick in range(1200):
                page.wait_for_timeout(500)
                if page.is_closed():break
                if events:
                    e=events[-1]
                    if e['uuid'] and e['zone'] and e['city'] in ('Санкт-Петербург','Казань') and e['http']==200 and e['result']=='success' and e['total_amounts'] and price_number(e['total_amounts'][-1])==subtotal+250:
                        sample=inspect()
                        if sample['point']==e['uuid'] and price_number(sample['total'])==subtotal+250:
                            selected=e;break
            require(selected is not None,'MOBILE_REGION_SELECTION_NOT_CONFIRMED')
            point=selected['uuid'];zone=selected['zone']
            log('MOBILE_SELECTED',json.dumps(inspect(),ensure_ascii=False))
            log('MOBILE_TARIFF PASS','POINT',point,'ZONE',zone,'TOTAL',str(subtotal+250))
            log('MOBILE_HORIZONTAL_OVERFLOW',inspect()['overflow'])
            def check(label,fn):
                try:fn();log(label,'PASS')
                except Exception as e:log(label,'FAIL',str(e)[:120] if isinstance(e,AssertionError) else type(e).__name__)
            def refresh(expected,privacy=True,offer=True):
                n=len(events)
                page.evaluate("()=>jQuery(document.body).trigger('update_checkout')")
                for i in range(120):
                    page.wait_for_timeout(500)
                    if len(events)<=n:continue
                    e=events[-1];sample=inspect()
                    if e['http']==200 and e['result']=='success' and e['uuid']==point and e['zone']==zone and e['total_amounts'] and price_number(e['total_amounts'][-1])==expected and sample['point']==point and sample['total'] and price_number(sample['total'])==expected:
                        require(e['consent_post']=={'ll_privacy_consent':privacy,'ll_offer_consent':offer},'serialized consent')
                        require([f['checked'] for f in sample['fields']]==[privacy,offer],'DOM consent')
                        log('REFRESH_CONFIRMED','TOTAL',str(expected),'POINT',point,'CONSENTS',privacy,offer)
                        return
                raise AssertionError('no matching checkout recalculation')
            def consent_cycle():
                page.locator('#ll_offer_consent').uncheck()
                refresh(subtotal+250,True,False)
                page.locator('#ll_offer_consent').check()
                refresh(subtotal+250)
            check('MOBILE_CONSENT_TOGGLE',consent_cycle)
            page.locator('#ll_privacy_consent').check();page.locator('#ll_offer_consent').check()
            def fp(c):
                return {x['cart_key']:(x['product_id'],x['variation_id'],x['quantity'],str(x['price_raw']),x['subtotal'],json.dumps(x['variation'],sort_keys=True,ensure_ascii=False)) for x in c['items']}
            original=fp(c)
            key=control['cart_key']
            def mutate(action,form):
                allowed={'loraleya_update_cart_item':{'cart_key','quantity'},'loraleya_add_to_cart':{'product_id','variation_id','quantity'}}
                require(action in allowed and set(form)==allowed[action],'cart mutation schema')
                if action=='loraleya_add_to_cart':require(form=={'product_id':'1038','variation_id':'1039','quantity':'1'},'pilot scope')
                else:require((form['cart_key']==key and form['quantity'] in ('1','2')) or (form['cart_key'] not in original and form['quantity']=='0'),'update scope')
                response=ctx.request.post(AJAX,form={'action':action,'nonce':nonce,**form},max_redirects=0,timeout=30000)
                try:require(response.status==200 and response.json().get('success') is True,'cart mutation rejected')
                finally:response.dispose()
            def quantity_case():
                require(fp(cart())==original,'baseline changed')
                try:
                    mutate('loraleya_update_cart_item',{'cart_key':key,'quantity':'2'})
                    current=fp(cart())
                    require(set(current)==set(original) and all(current[k]==original[k] for k in original if k!=key) and current[key][2]==2,'quantity readback')
                    require(current[key][:2]==original[key][:2] and current[key][3]==original[key][3] and current[key][5]==original[key][5],'quantity identity')
                    refresh(subtotal+980+250)
                finally:
                    current=fp(cart())
                    require(set(current)==set(original) and all(current[k]==original[k] for k in original if k!=key),'quantity cleanup HOLD unexpected rows')
                    require(current[key][:2]==original[key][:2] and current[key][2] in (1,2) and current[key][5]==original[key][5],'quantity cleanup HOLD identity')
                    if current[key][2]==2:mutate('loraleya_update_cart_item',{'cart_key':key,'quantity':'1'})
                    require(fp(cart())==original,'quantity restore failed')
                    log('QUANTITY_RESTORE PASS')
                refresh(subtotal+250)
            check('CHECKOUT_QUANTITY_CHANGE',quantity_case)
            def composition_case():
                require(fp(cart())==original,'baseline changed')
                try:
                    mutate('loraleya_add_to_cart',{'product_id':'1038','variation_id':'1039','quantity':'1'})
                    current=fp(cart())
                    require(all(current.get(k)==val for k,val in original.items()),'original lines changed')
                    added=[val for k,val in current.items() if k not in original]
                    require(len(added)==1 and added[0][:3]==(1038,1039,1),'new pilot line')
                    price=Decimal(added[0][3]);require(price==5900,'pilot price')
                    refresh(subtotal+price+250)
                finally:
                    current=fp(cart())
                    require(all(current.get(k)==val for k,val in original.items()),'composition cleanup HOLD baseline changed')
                    extras=[(k,val) for k,val in current.items() if k not in original]
                    require(len(extras)<=1 and all(val[:3]==(1038,1039,1) for k,val in extras),'composition cleanup HOLD unexpected line')
                    for k,val in extras:mutate('loraleya_update_cart_item',{'cart_key':k,'quantity':'0'})
                    require(fp(cart())==original,'composition restore failed')
                    log('COMPOSITION_RESTORE PASS')
                refresh(subtotal+250)
            check('CHECKOUT_COMPOSITION_CHANGE',composition_case)
            log('CART_FINAL_PRESERVED',fp(cart())==original)
            # Targeted regression, not the entire previously accepted suite.
            def load(path):
                q=page.goto(BASE+path,wait_until='domcontentloaded',timeout=90000)
                require(q and q.status==200 and safe_url(page.url),'regression page')
            check('INDIVIDUAL_ORDER_MODAL_MOBILE',lambda:modal_to_form(page,load,'velvet'))
            log('FOLLOWUP_COMPLETE','AJAX',len(events),'JS_ERRORS',len(errors),'HTTP_ERRORS',len(http_errors),'BLOCKED',len(blocked))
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
