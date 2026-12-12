"""LORA-COMMERCE-01 phase 1: read-only pilot matrix, UI and regression.
Uses the existing DPAPI vault. No order/cart mutation, no payment, no login POST.
"""
import sys
import json
import re
from decimal import Decimal
from urllib.parse import urlsplit, parse_qs
from runtime import BASE, ORIGIN, AJAX, credentials, safe_url, cart_request, sync_playwright, expect
from checks.functional import modal_to_form

MATRIX = [
 (1038,1039,'velvet','plain',0,(140,260),5900,5),
 (1038,1040,'velvet','plain',0,(150,270),6500,0),
 (1038,1041,'velvet','plain',1,(140,260),6100,3),
 (1038,1042,'velvet','plain',1,(150,270),6700,7),
 (1043,1044,'tulle','mesh',0,(150,260),2400,6),
 (1043,1045,'tulle','mesh',0,(200,270),2900,0),
 (1043,1046,'tulle','mesh',1,(150,260),2500,4),
 (1043,1047,'tulle','mesh',1,(200,270),3000,8),
]
IDS = {r[1] for r in MATRIX}
PAGES = {BASE,BASE+'curtains/',BASE+'individualnyy-zakaz/'}
def require(ok, label):
    if not ok: raise AssertionError(label)
def quote_fields(req):
    if req.method != 'POST' or req.url != AJAX: return False
    try:
        if not req.headers.get('content-type','').startswith('application/x-www-form-urlencoded'): return False
        raw=req.post_data_buffer or b''
        if len(raw)>1024: return False
        f=parse_qs(raw.decode('utf-8'),strict_parsing=True,keep_blank_values=True)
        return (set(f)=={'action','nonce','variation_id'} and f['action']==['lora_ready_quote'] and
                len(f['nonce'])==1 and bool(re.fullmatch('[A-Za-z0-9]{1,64}',f['nonce'][0])) and
                len(f['variation_id'])==1 and f['variation_id'][0] in {str(i) for i in IDS})
    except Exception: return False
def allowed_get(req):
    if req.method not in ('GET','HEAD') or not safe_url(req.url): return False
    u=urlsplit(req.url)
    # Strict page or static asset allowlist, not arbitrary GET endpoints.
    if req.resource_type=='document':
        return ORIGIN+u.path in PAGES and set(parse_qs(u.query)) <= {'lora_item','lora_material','lora_variant','lora_shade','lora_quantity'}
    return (u.path.startswith(('/test/wp-content/','/test/wp-includes/')) and
            bool(re.search(r'\.(?:css|js|mjs|png|jpe?g|webp|gif|svg|ico|woff2?|ttf|otf|avif)$',u.path,re.I)) and
            set(parse_qs(u.query)) <= {'ver','v'})
def price_number(s):
    t=re.sub(r'[^0-9,.]','',str(s))
    if ',' in t and '.' in t:
        if t.rfind(',')>t.rfind('.'): t=t.replace('.','').replace(',','.')
        else: t=t.replace(',','')
    elif ',' in t:
        t=t.replace(',','.') if len(t.rsplit(',',1)[1])==2 else t.replace(',','')
    elif '.' in t and len(t.rsplit('.',1)[1])==3: t=t.replace('.','')
    return Decimal(t)
def check_quote(q, row):
    _,vid,_,_,_,_,price,stock=row
    require(q['id']==vid,'quote variation id')
    require(price_number(q['price'])==price,'quote price')
    require(q['stock']==stock,'physical stock')
    require(type(q['available']) is int and 0<=q['available']<=stock,'available range')
    require(q['purchasable'] is (stock>0),'purchasable flag')
    if stock==0: require(q['available']==0,'zero stock available')
def main():
    vault=credentials()
    if not vault.get('state'): print('QA_BLOCKED SAVED_WP_SESSION_REQUIRED'); return 2
    results=[]
    def check(label, fn):
        try:
            fn(); results.append(True); print(label,'PASS',flush=True)
        except AssertionError as e:
            results.append(False); print(label,'FAIL',str(e)[:160],flush=True)
        except Exception as e:
            results.append(False); print(label,'NOT_PASS',type(e).__name__,flush=True)
    with sync_playwright() as pw:
        browser=pw.chromium.launch(headless=True)
        try:
            for mode in ('desktop','mobile'):
                ctx=browser.new_context(http_credentials={'username':vault['username'],'password':vault['password'],'origin':ORIGIN},
                    storage_state=vault['state'],viewport={'width':1366,'height':768} if mode=='desktop' else {'width':390,'height':844},
                    service_workers='block',is_mobile=mode=='mobile',has_touch=mode=='mobile')
                events={'errors':[],'network':[],'http':[],'cart':[]}
                def guard(route):
                    req=route.request
                    cart=cart_request(req)
                    quote=quote_fields(req)
                    if not (cart or quote or allowed_get(req)):
                        try: route.abort()
                        except Exception: pass
                        return
                    response=None
                    try:
                        response=route.fetch(max_redirects=0,timeout=30000)
                        if 300<=response.status<400 and response.status!=304:
                            events['network'].append(('REDIRECT',urlsplit(req.url).path))
                            route.abort(); return
                        if cart:
                            j=response.json()
                            events['cart'].append(response.status==200 and j.get('success') is True and isinstance(j.get('data',{}).get('cart_count'),int))
                        route.fulfill(response=response)
                    except Exception:
                        events['network'].append(('FETCH_ERROR',urlsplit(req.url).path))
                        try: route.abort()
                        except Exception: pass
                    finally:
                        if response is not None:
                            try: response.dispose()
                            except Exception: pass
                ctx.route('**/*',guard)
                ctx.route_web_socket('**/*',lambda ws:ws.close())
                page=ctx.new_page()
                page.set_default_timeout(12000)
                page.on('pageerror',lambda e:events['errors'].append(type(e).__name__))
                page.on('response',lambda r:events['http'].append((r.status,urlsplit(r.url).path)) if r.status>=400 else None)
                def load(path):
                    r=page.goto(BASE+path,wait_until='domcontentloaded',timeout=90000)
                    require(r is not None and r.status==200 and safe_url(page.url),'page HTTP / URL')
                try:
                    load('individualnyy-zakaz/')
                    expect(page.locator('#customOrderForm')).to_be_visible(timeout=15000)
                    print(mode,'QA_ACCESS_PASS',flush=True)
                    if mode=='desktop':
                        load('curtains/')
                        cfg=json.loads(page.locator('#lora-ready-config').text_content())
                        catalog=json.loads(page.locator('#ll05-data').text_content())
                        require(cfg.get('ajax')==AJAX and safe_url(cfg.get('cart','')),'unsafe config endpoints')
                        require(re.fullmatch('[A-Za-z0-9]{1,64}',cfg.get('nonce','')),'nonce format')
                        rows=cfg['rows']
                        require(len(rows)==8 and {r['id'] for r in rows}==IDS,'pilot ID set')
                        for row in MATRIX:
                            parent,vid,material,group,ordinal,size,price,stock=row
                            def verify(row=row):
                                parent,vid,material,group,ordinal,size,price,stock=row
                                entry=next(r for r in rows if r['id']==vid)
                                g=next(g for g in catalog[material]['groups'] if g['id']==group)
                                shade=g['variants'][ordinal]['name']
                                require(entry['material']==material and entry['group']==group and entry['shade']==shade,'catalog material/group/shade')
                                require(tuple(map(int,re.findall(r'\d+',entry['size'])))==size,'catalog size')
                                response=ctx.request.post(AJAX,form={'action':'lora_ready_quote','nonce':cfg['nonce'],'variation_id':str(vid)},max_redirects=0,timeout=30000)
                                try:
                                    require(response.status==200,'quote HTTP '+str(response.status))
                                    j=response.json(); require(j.get('success') is True,'quote success')
                                    q=j['data']['quote']; check_quote(q,row)
                                    print('VARIATION',vid,'SHADE',shade,'PRICE',price,'STOCK',q['stock'],'AVAILABLE',q['available'],flush=True)
                                finally: response.dispose()
                            check('API '+str(vid),verify)
                    for material in ('velvet','tulle'):
                        def ui(material=material):
                            load('curtains/')
                            cfg=json.loads(page.locator('#lora-ready-config').text_content())
                            catalog=json.loads(page.locator('#ll05-data').text_content())
                            group='plain' if material=='velvet' else 'mesh'
                            groups=catalog[material]['groups']; gi=next(i for i,g in enumerate(groups) if g['id']==group)
                            page.locator('[data-ll05-open="'+material+'"]').first.click()
                            expect(page.locator('#ll05-dialog')).to_be_visible()
                            if gi: page.locator('#ll05-groups button').nth(gi).click()
                            for ordinal in (0,1):
                                page.locator('#ll05-variants button').nth(ordinal).click()
                                size=page.locator('#lora-ready-size')
                                expect(size).to_be_visible()
                                expected=[r for r in MATRIX if r[2]==material and r[4]==ordinal]
                                require({v for v in size.locator('option').evaluate_all('(xs)=>xs.map(x=>x.value)') if v}=={str(r[1]) for r in expected},'UI size options')
                                for row in expected:
                                    vid=row[1]
                                    with page.expect_response(lambda r:r.url==AJAX and quote_fields(r.request),timeout=30000) as info:
                                        size.select_option(str(vid))
                                    response=info.value; require(response.status==200,'UI quote HTTP')
                                    j=response.json(); require(j.get('success') is True,'UI quote success')
                                    q=j['data']['quote']; check_quote(q,row)
                                    note=page.locator('#ll05-buy-note')
                                    expect(note).to_contain_text(q['price']+' за шт.')
                                    expect(note).to_contain_text('Остаток: '+str(row[7])+' шт.')
                                    expect(note).to_contain_text('Доступно для добавления: '+str(q['available'])+' шт.')
                                    buy=page.locator('#ll05-dialog .ll05-buy')
                                    qty=page.locator('#ll05-qty'); qty.fill('1')
                                    if q['available']>0: expect(buy).to_be_enabled()
                                    else: expect(buy).to_be_disabled()
                                    qty.fill(str(q['available']+1)); expect(buy).to_be_disabled()
                                    qty.fill('1')
                                    print(mode,'UI_VARIATION',vid,'PASS',flush=True)
                        check(mode+' UI '+material,ui)
                    for material in (('velvet','tulle') if mode=='desktop' else ('tulle',)):
                        check(mode+' regression '+material,lambda m=material:modal_to_form(page,load,m))
                    for path,marker in (('',None),('curtains/','[data-ll05-open="velvet"]'),('individualnyy-zakaz/','#customOrderForm')):
                        def js(path=path,marker=marker):
                            for x in events.values(): x.clear()
                            load(path)
                            if marker: expect(page.locator(marker).first).to_be_visible()
                            page.wait_for_timeout(2500)
                            print(mode,'JS_COUNTS',path,{k:len(v) for k,v in events.items()},flush=True)
                            require(bool(events['cart']) and all(events['cart']),'cart AJAX')
                            require(not events['errors'] and not events['http'] and not events['network'],'JS/HTTP/network')
                        check(mode+' JS '+path,js)
                finally:
                    ctx.unroute_all(behavior='wait')
                    ctx.close()
        finally: browser.close()
    print('COMMERCE_READONLY_SUMMARY',sum(results),'/',len(results),flush=True)
    return 0 if len(results)==21 and all(results) else 1
if __name__=='__main__':
    try: sys.exit(main())
    except Exception as e:
        print('QA_BLOCKED',type(e).__name__,flush=True); sys.exit(2)
