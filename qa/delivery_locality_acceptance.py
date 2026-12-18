"""LORA-DELIVERY-01: targeted staging checkout acceptance, no orders.
Reuse Windows DPAPI vault and read-only cart checks. Only the two supported
checkout-review/lookup actions and native map lookup can POST. No production.
Manual interaction: choose two different regional pickup points, then one
Moscow-oblast point. All other checks are automated; no final checkout submit.
"""
import json
import re
import sys
import time
from decimal import Decimal
from urllib.parse import urlsplit, parse_qs

from runtime import BASE, ORIGIN, AJAX, credentials, safe_url, cart_request, sync_playwright
from commerce_readonly import allowed_get, require, price_number

CHECKOUT = BASE + 'checkout/'
FIVE = 'fivepost_shipping_method:pickup'
MANUAL = 'll_cdek:manager'
KNOWN_CITIES = ('Санкт-Петербург', 'Казань', 'Раменское', 'Москва', 'Берёзовка', 'Александровка')
UUID_RE = re.compile(r'^[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}$')
WARNING_RE = re.compile(r'Warning:|Fatal error|TypeError|Deprecated:', re.I)
MAP_HOSTS = {'api-maps.yandex.ru','suggest-maps.yandex.ru','geocode-maps.yandex.ru',
             'yastatic.net','maps.yandex.ru','core-renderer-tiles.maps.yandex.net',
             'core-renderer-tiles.maps.yandex.ru'}

def log(*a):
    print(*a, flush=True)

def pk(s):
    return str(s) if s in KNOWN_CITIES else 'OTHER'

def form_fields(req):
    if req.method != 'POST':
        return {}
    raw = req.post_data_buffer or b''
    if len(raw) > 200000:
        return {}
    if not req.headers.get('content-type','').startswith('application/x-www-form-urlencoded'):
        return {}
    try:
        return parse_qs(raw.decode('utf-8'), strict_parsing=True, keep_blank_values=True, max_num_fields=400)
    except (ValueError, UnicodeError):
        return {}

def lookup_allowed(req, fields=None):
    if req.method != 'POST' or req.url != AJAX:
        return False
    f = form_fields(req) if fields is None else fields
    return (len(req.post_data_buffer or b'') <= 2048 and set(f) == {'action','nonce','q'}
            and f['action'] == ['llra_lookup'] and len(f['nonce']) == len(f['q']) == 1
            and bool(re.fullmatch(r'[A-Za-z0-9]{1,64}', f['nonce'][0]))
            and 1 <= len(f['q'][0]) <= 70)

def is_map_asset(req, u):
    return (req.method == 'GET' and u.scheme == 'https' and
            (u.hostname in MAP_HOSTS or bool(re.fullmatch(r'[a-z0-9-]+\.maps\.yandex\.net',u.hostname or ''))) and
            req.resource_type in ('script','stylesheet','image','font','xhr','fetch'))

def map_allowed(req, u, q, f):
    if req.method != 'POST' or u.scheme != 'https' or u.netloc != 'loraleya.ru' or u.path != urlsplit(AJAX).path:
        return False
    if f.get('action') != ['fivepost_load_points'] or set(q.get('action',[])) - {'fivepost_load_points'}:
        return False
    if any(k.lower() in ('wc-ajax','rest_route','add-to-cart','pay_for_order','remove_item') for k in q):
        return False
    if any(str(x).strip().lower() not in ('','0','-1','null','undefined','false')
           for data in (q,f) for k,vals in data.items()
           if k.lower() in ('order_id','order','order_key','orderid','order-id','orderkey') for x in vals):
        return False
    return len(req.post_data_buffer or b'') <= 200000

def update_allowed(req, u, q, f):
    return (req.method == 'POST' and u.scheme == 'https' and u.netloc == 'loraleya.ru'
            and u.path in ('/test/','/test/checkout/') and q == {'wc-ajax':['update_order_review']}
            and 0 < len(req.post_data_buffer or b'') <= 32000 and len(f.get('post_data',[])) == 1
            and not any(k.lower() in ('action','rest_route','pay_for_order','add-to-cart','remove_item','order_id','order_key') for k in f))

DOM = """()=>{const $=s=>document.querySelector(s), id=s=>document.getElementById(s);
const field=id('billing_state_field'), form=$('form.checkout'), row=$('.llui-shipping-summary'), receipt=id('llra-review-receipt');
const epoch=$('[name=llra_review_epoch]')?.value||'', point=id('fivepost_point_id')?.value||'', zone=id('fivepost_point_zone')?.value||'';
const map=[...document.querySelectorAll('.fivepost-button-map,#ll-fivepost-map-action')].some(e=>e.getClientRects().length>0);
const methods=[...document.querySelectorAll('input[name^=shipping_method]:checked,input[type=hidden][name^=shipping_method]')].map(e=>e.value);
return {city:id('billing_city')?.value||'',region:id('billing_state')?.value||'',state_visible:!!field?.getClientRects().length,
token:!!$('[name=llra_locality]')?.value,receipt:!!epoch&&receipt?.dataset.llraEpoch===epoch&&receipt?.dataset.llraReady==='1',
point,zone,method:methods[0]||'',map,locked:!!form?.classList.contains('llra-wait'),
status:row?.dataset.lluiStatus||'',delivery:row?.querySelector('td')?.innerText.trim()||'',
total:$('.order-total .amount')?.innerText||'',subtotal:$('.cart-subtotal .amount')?.innerText||'',
options:[...document.querySelectorAll('.llra-options button')].map(e=>e.innerText.trim()),
message:$('.llra-message')?.innerText||'',overflow:document.documentElement.scrollWidth>innerWidth,
modules:!!id('llra-ui')&&!!id('llui-checkout-errors')&&!!receipt&&!!$('[name=llra_locality]')};}"""

def main():
    v = credentials()
    require(bool(v.get('state')), 'SAVED_WP_SESSION_REQUIRED')
    with sync_playwright() as pw:
        browser = pw.chromium.launch(headless=False, timeout=60000)
        ctx = browser.new_context(http_credentials={'username':v['username'],'password':v['password'],'origin':ORIGIN},
                                  storage_state=v['state'], service_workers='block', viewport={'width':1366,'height':900})
        # UI safety in addition to the network allowlist. Do not mask errors by
        # clicking submit; clickability is exercised with synthetic DOM notices.
        ctx.add_init_script("""document.addEventListener('submit',e=>{e.preventDefault();e.stopImmediatePropagation()},true);
          document.addEventListener('click',e=>{if(e.target.closest?.('#place_order, button[name=woocommerce_checkout_place_order]')){e.preventDefault();e.stopImmediatePropagation()}},true);""")
        page = ctx.new_page()
        reviews=[]; lookups=[]; blocked=set(); errors=[]; http_errors=[]; map_count=0; injected=0; fault=False
        counts={'PASS':0,'FAIL':0,'HOLD':0}; stage='START'; baseline=None; nonce=None
        def guard(route):
            nonlocal map_count,injected
            req=route.request; u=urlsplit(req.url); q=parse_qs(u.query,keep_blank_values=True); f=form_fields(req)
            act=f.get('action',[''])[0]; wc=q.get('wc-ajax',[''])[0]
            isdoc=req.method=='GET' and req.resource_type=='document' and req.url in (BASE,CHECKOUT) and safe_url(req.url)
            asset=allowed_get(req) and req.resource_type!='document'
            lookup=lookup_allowed(req,f)
            points=map_allowed(req,u,q,f)
            review=update_allowed(req,u,q,f)
            external=is_map_asset(req,u)
            if not (isdoc or asset or lookup or points or review or external or cart_request(req)):
                if req.resource_type in ('xhr','fetch','document'):
                    tag=(req.method,u.hostname,u.path,act if re.fullmatch(r'[a-zA-Z0-9_]{1,80}',act) else '',wc if re.fullmatch(r'[a-zA-Z0-9_]{1,80}',wc) else '')
                    if tag not in blocked: blocked.add(tag);log('BLOCKED',*tag)
                route.abort();return
            if lookup and fault:
                injected+=1;log('QA_INJECTED_LOOKUP_FAILURE',injected)
                route.fulfill(status=503,content_type='application/json',body='{"success":false,"data":{"message":"QA simulated lookup failure"}}')
                return
            response=None
            try:
                # The exact allowlist is enforced before network access; never
                # follow redirects, including from AJAX/asset responses.
                response=route.fetch(max_redirects=0,timeout=30000)
                if 300<=response.status<400 and response.status!=304:
                    log('BLOCKED_REDIRECT',u.path,response.status);route.abort();return
                if lookup:
                    j=response.json(); d=j.get('data') or {}
                    row={'q':pk(f['q'][0]),'http':response.status,'status':d.get('status','ERROR'),
                         'items':len(d.get('items') or []),'success':j.get('success') is True}
                    lookups.append(row);log('LOCALITY_LOOKUP',json.dumps(row,ensure_ascii=False))
                elif points:
                    map_count+=1
                    log('MAP_AJAX',response.status,'PHP_WARNING',bool(WARNING_RE.search(response.text())))
                elif review:
                    nested=parse_qs(f['post_data'][0],keep_blank_values=True)
                    j=response.json();frags=j.get('fragments') or {}; receipt=frags.get('#llra-review-receipt','')
                    table=frags.get('.woocommerce-checkout-review-order-table','')
                    row={'city':pk(nested.get('billing_city',[''])[0]),'http':response.status,'result':j.get('result'),
                         'token':bool(nested.get('llra_locality',[''])[0]),'receipt_ready':'data-llra-ready="1"' in receipt,
                         'point':bool(nested.get('fivepost_point_id',[''])[0]),'zone':bool(nested.get('fivepost_point_zone',[''])[0]),
                         'summary':next((s for s in ('confirmed','pending','manual') if 'data-llui-status="'+s+'"' in table),'MISSING'),
                         'php_warning':bool(WARNING_RE.search(response.text()))}
                    reviews.append(row);log('CHECKOUT_REVIEW',json.dumps(row,ensure_ascii=False))
                if response.status>=400:
                    http_errors.append((u.hostname,u.path,response.status));log('HTTP_ERROR',response.status,u.hostname,u.path)
                route.fulfill(response=response)
            except Exception as e:
                log('NETWORK_OR_RESPONSE_ERROR',u.path,type(e).__name__)
                try:route.abort()
                except Exception:pass
            finally:
                if response is not None:
                    try:response.dispose()
                    except Exception:pass
        ctx.route('**/*',guard);ctx.route_web_socket('**/*',lambda ws:ws.close())
        page.on('pageerror',lambda e:(errors.append(type(e).__name__),log('JS_ERROR',type(e).__name__)))
        def cart():
            r=ctx.request.post(AJAX,form={'action':'loraleya_get_cart','nonce':nonce},max_redirects=0,timeout=30000)
            try:
                require(r.status==200,'cart HTTP');j=r.json();require(j.get('success') is True,'cart read rejected');return j['data']
            finally:r.dispose()
        def fp(c):
            return sorted((str(x['cart_key']),int(x['product_id']),int(x['variation_id']),int(x['quantity']),str(x['price_raw']),str(x.get('subtotal','')))
                          for x in c['items'])
        def snap():return page.evaluate(DOM)
        def report_state(label,s=None):
            s=s or snap()
            # No customer address, nonce, token, personal fields or raw request.
            log(label,json.dumps({k:s[k] for k in ('city','region','state_visible','token','receipt','method','map','locked','status','delivery','total','subtotal','overflow') }|
                                 {'point':s['point'] if UUID_RE.fullmatch(s['point']) else ('OTHER' if s['point'] else ''),
                                  'zone':s['zone'] if re.fullmatch(r'\d{1,5}',s['zone']) else '',
                                  'option_count':len(s['options'])},ensure_ascii=False))
        def wait(predicate,seconds=45):
            deadline=time.monotonic()+seconds
            while time.monotonic()<deadline:
                if page.is_closed():raise RuntimeError('BROWSER_CLOSED')
                s=snap()
                if predicate(s):return s
                page.wait_for_timeout(250)
            raise AssertionError('condition timeout')
        def check(name,fn):
            nonlocal stage
            stage=name;log('QA_CASE',name)
            try:fn();counts['PASS']+=1;log(name,'PASS');return True
            except AssertionError as e:
                counts['FAIL']+=1;log(name,'FAIL',str(e)[:160])
                try:report_state(name+'_STATE')
                except Exception:pass
            except Exception as e:
                counts['HOLD']+=1;log(name,'HOLD',type(e).__name__)
            return False
        def change_city(city):
            # Real input events, including key transitions and focus loss when
            # requested separately. Do not force update_checkout to hide L02.
            elem=page.locator('#billing_city')
            elem.click();elem.press('Control+a');elem.press('Backspace')
            elem.press_sequentially(city,delay=35);elem.press('End')
        def select_carrier(method):
            el=page.locator('input[name^=shipping_method][value="'+method+'"]')
            require(el.count()==1,'carrier control not unique')
            el.check(timeout=10000)
        def unique(city):
            start=len(lookups);change_city(city)
            s=wait(lambda s:s['city']==city and s['token'] and s['receipt'] and not s['locked'] and s['map'] and not s['state_visible'] and bool(s['region']),60)
            require(any(e['q']==city and e['status']=='UNIQUE' and e['success'] for e in lookups[start:]),'unique lookup evidence missing')
            report_state('LOCALITY_READY',s);return s
        def confirmed(s,city,fee,old=None):
            try:
                return (s['city']==city and s['method']==FIVE and s['status']=='confirmed' and s['token'] and s['receipt']
                        and UUID_RE.fullmatch(s['point']) and re.fullmatch(r'\d{1,5}',s['zone'])
                        and (old is None or s['point']!=old)
                        and price_number(s['subtotal'])==subtotal and price_number(s['total'])==subtotal+fee
                        and (('бесплат' in s['delivery'].lower() or price_number(s['delivery'])==0) if fee==0 else price_number(s['delivery'])==fee))
            except Exception:return False
        def point(city,fee,old=None):
            log('ДЕЙСТВИЕ: откройте карту, выберите '+('ДРУГОЙ ПВЗ в ' if old else 'один ПВЗ в ')+city+'. Нажмите только «Выбрать». Заказ НЕ оформлять.')
            s=wait(lambda s:confirmed(s,city,fee,old),300)
            report_state('PVZ_CONFIRMED',s);return s
        try:
            stage='HOME';log('QA_STAGE',stage)
            r=page.goto(BASE,wait_until='commit',timeout=90000);require(r and r.status==200 and page.url==BASE,'staging access')
            page.wait_for_function('window.loraleya && window.loraleya.nonce',timeout=60000)
            cfg=page.evaluate('window.loraleya || {}');require(cfg.get('ajax_url')==AJAX,'AJAX endpoint')
            nonce=cfg.get('nonce','');require(bool(re.fullmatch(r'[A-Za-z0-9]{1,64}',nonce)),'cart nonce')
            c=cart();baseline=fp(c);require(bool(baseline),'nonempty existing cart required')
            subtotal=sum((Decimal(str(x['price_raw']))*int(x['quantity']) for x in c['items']),Decimal('0'))
            require(subtotal>0,'positive basket subtotal')
            log('BASELINE_CART',[(x[1],x[2],x[3]) for x in baseline],'SUBTOTAL',str(subtotal),'READ_ONLY')
            stage='CHECKOUT';log('QA_STAGE',stage)
            page.goto(CHECKOUT,wait_until='domcontentloaded',timeout=90000)
            page.locator('form.checkout').wait_for(timeout=60000)
            page.wait_for_function("document.querySelector('[name=llra_locality]') && document.querySelector('.llui-shipping-summary')",timeout=60000)
            report_state('INITIAL')
            require(snap()['modules'],'installed locality/interface markers missing')
            if snap()['method']!=FIVE:select_carrier(FIVE)
            selected={}
            def regional():
                # Change text even if the session already starts in SPb.
                unique('Санкт-Петербург');selected['regional']=point('Санкт-Петербург',Decimal('250'))
            if not check('A01_AUTO_REGION_AND_250',regional):
                raise AssertionError('regional confirmation required for targeted fault test')
            def change_point():
                selected['regional']=point('Санкт-Петербург',Decimal('250'),selected['regional']['point'])
            check('A02_CHANGE_PVZ',change_point)
            def failed_lookup():
                nonlocal fault
                require(confirmed(snap(),'Санкт-Петербург',Decimal('250')),'confirmed baseline required')
                start=injected;before=len(reviews)
                try:
                    fault=True;change_city('Казань')
                    wait(lambda s:injected>start and 'недоступен' in s['message'].lower(),20)
                    page.wait_for_timeout(5000);focused=snap();report_state('FAULT_FOCUSED',focused)
                    page.locator('#billing_city').press('Tab');page.wait_for_timeout(5000);blurred=snap();report_state('FAULT_BLURRED',blurred)
                    log('FAULT_REVIEW_COUNT',len(reviews)-before)
                    require(not blurred['token'] and not blurred['point'] and not blurred['zone'] and blurred['locked'],'stale selection after lookup failure')
                    require(focused['status']!='confirmed' and blurred['status']!='confirmed','stale confirmed shipping summary after simulated lookup failure')
                    require(price_number(blurred['total'])==subtotal,'old charged total retained after failure')
                finally:fault=False
            check('A03_LOOKUP_FAILURE_AFTER_CONFIRMED',failed_lookup)
            def free():
                unique('Раменское');selected['free']=point('Раменское',Decimal('0'))
            if not check('A04_MOSCOW_OBLAST_FREE',free):
                log('QA_NOTE','manual carrier test needs verified 5Post point')
            def manual():
                require(confirmed(snap(),'Раменское',Decimal('0')),'confirmed free point required')
                # Only test state, not actual delivery address or submission.
                select_carrier(MANUAL)
                s=wait(lambda s:s['method']==MANUAL and s['status']=='manual' and s['state_visible'] and not s['token'] and not s['point'] and not s['zone'],60)
                require(not page.locator('#billing_address_1').input_value().strip(),'PVZ-derived address leaked onto manual carrier')
                require(price_number(s['total'])==subtotal,'manual unexpected shipping total')
                report_state('MANUAL_READY',s)
                select_carrier(FIVE)
                # Re-entering 5Post must have fresh locality confirmation and no old point.
                s=wait(lambda s:s['method']==FIVE and s['token'] and s['receipt'] and not s['locked'] and not s['point'] and not s['zone'] and s['status']=='pending',60)
                report_state('FIVEPOST_RETURN',s)
            check('A05_SWITCH_CARRIER',manual)
            if snap()['method']!=FIVE:select_carrier(FIVE)
            def ambiguous():
                for city in ('Берёзовка','Александровка'):
                    start=len(lookups);change_city(city)
                    s=wait(lambda s:any(e['q']==city and e['success'] for e in lookups[start:]) and s['city']==city and 'Поиск населённого пункта' not in s['message'],40)
                    entry=next((e for e in reversed(lookups[start:]) if e['q']==city),None)
                    if entry and entry['status']=='AMBIGUOUS' and entry['items']>1:
                        require(not s['token'] and s['locked'] and not s['point'] and not s['zone'],'ambiguous city auto-selected')
                        labels=s['options'];require(len(labels)>1 and len(set(labels))==len(labels),'duplicate indistinguishable locality labels')
                        log('AMBIGUOUS',city,'OPTIONS',len(labels),'DISTINCT_LABELS',len(set(labels)))
                        # Synthetic new city only, no order. Click real option.
                        page.locator('.llra-options button').first.click()
                        resolved=wait(lambda s:s['token'] and bool(s['region']) and not s['point'] and not s['zone'],40)
                        report_state('AMBIGUOUS_SELECTED',resolved)
                        return
                raise AssertionError('no ambiguous control fixture in two known names')
            check('A06_AMBIGUOUS_LOCALITY',ambiguous)
            def clickable(mobile):
                if mobile:page.set_viewport_size({'width':390,'height':844});page.wait_for_timeout(500)
                require(snap()['method']==FIVE and not snap()['state_visible'],'5Post hidden region required')
                page.evaluate("""()=>{document.getElementById('qa-llra-errors')?.remove();const list=document.createElement('ul');list.id='qa-llra-errors';list.className='woocommerce-error';const li=document.createElement('li');li.dataset.id='billing_state';li.textContent='Укажите регион доставки (QA).';list.appendChild(li);document.querySelector('form.checkout').prepend(list);}""")
                try:
                    a=page.locator('#qa-llra-errors a.llui-error-link');a.wait_for(timeout=10000);a.click(timeout=10000)
                    vis=page.evaluate("""()=>{const e=document.getElementById('billing_city');const a=document.querySelector('#qa-llra-errors a');return {target:a?.dataset.lluiTarget,focus:document.activeElement===e,visible:!!e?.getClientRects().length,overflow:document.documentElement.scrollWidth>innerWidth}}""")
                    log('ERROR_LINK', 'MOBILE' if mobile else 'DESKTOP',json.dumps(vis))
                    require(vis['target']=='#billing_city_field' and vis['focus'] and vis['visible'],'error link fails visible focus')
                    require(not vis['overflow'],'horizontal overflow')
                finally:page.evaluate("document.getElementById('qa-llra-errors')?.remove()")
            check('A07_ERROR_LINK_DESKTOP',lambda:clickable(False))
            check('A08_ERROR_LINK_MOBILE_VIEWPORT',lambda:clickable(True))
        except Exception as e:
            log('QA_STOP',stage,type(e).__name__,str(e)[:120] if isinstance(e,AssertionError) else '')
        finally:
            if baseline is not None:
                try:log('CART_PRESERVED',fp(cart())==baseline)
                except Exception:log('CART_PRESERVED','UNVERIFIED')
            log('LOCALITY_ACCEPTANCE_SUMMARY',json.dumps(counts),'EXPECTED',8,'LOOKUPS',len(lookups),'REVIEWS',len(reviews),
                'MAP',map_count,'FAULT_INJECTIONS',injected,'JS_ERRORS',len(errors),'HTTP_ERRORS',len(http_errors),'BLOCKED',len(blocked))
            try:ctx.close()
            finally:browser.close()

if __name__=='__main__':main()
