import json
from getpass import getpass
from urllib.parse import urlsplit, parse_qs
from playwright.sync_api import sync_playwright, expect

BASE = 'https://loraleya.ru/test/'
results = []
username = input("Test site HTTP username: ")
password = getpass("Test site HTTP password (hidden): ")
wp_user = input("WordPress username: ")
wp_pass = getpass("WordPress password (hidden): ")
state = None

def check(name, fn):
    try:
        fn()
        results.append((name, 'PASS', ''))
    except Exception as e:
        results.append((name, 'FAIL', str(e)[:700]))
    print(*results[-1], sep=' | ', flush=True)

def require(ok, message):
    if not ok:
        raise AssertionError(message)

def safe_url(url):
    u = urlsplit(url)
    return (u.scheme == 'https' and u.netloc == 'loraleya.ru' and
            u.path.startswith('/test/') and not any(x in u.path for x in ('/../', '/wp-admin/', '/wp-json/')) and
            not any(k.lower() in ('add-to-cart','remove_item','wc-ajax','action','rest_route','key','pay_for_order') for k in parse_qs(u.query)))

with sync_playwright() as pw:
    browser = pw.chromium.launch(headless=True)
    for mode, viewport, materials in [('desktop', {'width':1366,'height':768}, ['velvet','tulle']), ('mobile', {'width':390,'height':844}, ['tulle'])]:
        ctx = browser.new_context(http_credentials={'username':username,'password':password,'origin':'https://loraleya.ru'}, storage_state=state, viewport=viewport, service_workers='block', is_mobile=mode=='mobile', has_touch=mode=='mobile')
        if state is None:
            # Standard WordPress login, explicitly limited to the test URL.
            login = BASE + 'wp-login.php'
            try:
                r = ctx.request.get(login, max_redirects=0, timeout=30000)
                if r.status != 200:
                    raise RuntimeError('Login page HTTP ' + str(r.status))
                r = ctx.request.post(login, form={
                    'log': wp_user, 'pwd': wp_pass, 'wp-submit': 'Log In',
                    'redirect_to': BASE, 'testcookie': '1'
                }, max_redirects=0, timeout=30000)
                print('WP_LOGIN_HTTP', r.status, flush=True)
                state = ctx.storage_state()
                if not any(c['name'].startswith('wordpress_logged_in_') for c in state['cookies']):
                    raise RuntimeError('WordPress login cookie absent')
            except Exception as e:
                print('QA_ACCESS_BLOCKED: WordPress login not verified (' + type(e).__name__ + ')', flush=True)
                browser.close()
                raise SystemExit(2)
        blocked, errors, bad = [], [], []
        # Playwright routing does not intercept every redirect hop: use fetch with
        # redirects disabled, then fulfill; do not follow a Location response.
        def guard(route):
            req = route.request
            if req.method not in ('GET','HEAD') or not safe_url(req.url):
                blocked.append((req.method, urlsplit(req.url).netloc, urlsplit(req.url).path)); route.abort(); return
            try:
                response = route.fetch(max_redirects=0, timeout=15000)
                if 300 <= response.status < 400 and response.status != 304:
                    blocked.append(('REDIRECT', urlsplit(req.url).netloc, urlsplit(req.url).path)); route.abort(); return
                route.fulfill(response=response)
            except Exception:
                route.abort()
        ctx.route('**/*', guard)
        ctx.route_web_socket('**/*', lambda ws: ws.close())
        page = ctx.new_page()
        page.set_default_timeout(7000)
        page.on('pageerror', lambda e: errors.append(str(e)[:500]))
        page.on('response', lambda r: bad.append((r.status, urlsplit(r.url).path)) if r.status >= 400 else None)
        def load(path):
            r = page.goto(BASE+path, wait_until='domcontentloaded', timeout=45000)
            require(r is not None and r.status == 200 and safe_url(page.url), 'Expected HTTP 200 on test site')
        try:
            load('individualnyy-zakaz/')
            expect(page.locator('#customOrderForm')).to_be_visible(timeout=10000)
            load('curtains/')
            expect(page.locator('[data-ll05-open="velvet"]').first).to_be_visible(timeout=10000)
            print(mode, 'QA_ACCESS_PASS', flush=True)
        except Exception:
            print('QA_ACCESS_BLOCKED: storefront markers missing or inaccessible', json.dumps(bad), flush=True)
            browser.close()
            raise SystemExit(2)
        if mode == 'desktop':
            check('desktop home', lambda: load(''))
            check('desktop order form', lambda: (load('individualnyy-zakaz/'), expect(page.locator('#customOrderForm')).to_be_visible()))
        for material in materials:
            def flow():
                load('curtains/')
                page.locator(f'[data-ll05-open="{material}"]').first.click()
                expect(page.locator('#ll05-dialog')).to_be_visible()
                variants = page.locator('#ll05-variants button')
                require(variants.count() >= 2, 'Expected at least two shade options')
                variants.nth(0).click()
                photo = page.locator('#ll05-modal-photo')
                expect(photo).to_be_visible()
                first = photo.get_attribute('src')
                variants.nth(1).click()
                expect(variants.nth(1)).to_have_attribute('aria-pressed','true')
                require(photo.get_attribute('src') != first, 'Photo URL did not change')
                expect(photo).to_be_visible()
                page.wait_for_function("document.querySelector('#ll05-modal-photo').naturalWidth > 0")
                page.locator('#ll05-qty').fill('2')
                order = page.locator('#ll05-modal-order')
                href = order.get_attribute('href')
                require(href and safe_url(href), 'Unsafe order link')
                q = parse_qs(urlsplit(href).query)
                require(q.get('lora_item') == ['curtains'] and q.get('lora_material') == [material] and q.get('lora_quantity') == ['2'] and q.get('lora_variant') and q.get('lora_shade'), 'Missing/wrong order parameters')
                order.click()
                expect(page.locator('#customOrderForm')).to_be_visible()
                card = page.locator('#coProductList [data-item-card]').first
                for field, value in [('item_type','curtains'),('curtain_material',material),('curtain_variant',q['lora_variant'][0]),('curtain_shade',q['lora_shade'][0]),('quantity','2')]:
                    expect(card.locator(f'[data-item-field="{field}"]')).to_have_value(value)
                expect(card.locator('[data-curtain-fields]')).to_be_visible()
            check(mode+' '+material+' modal-to-form', flow)
        check(mode+' JavaScript', lambda: require(not errors, repr(errors)))
        print(mode, 'HTTP_ERRORS', json.dumps(bad, ensure_ascii=True), flush=True)
        print(mode, 'BLOCKED_REQUESTS', json.dumps(sorted(set(blocked)), ensure_ascii=True), flush=True)
        ctx.close()
    browser.close()
print('QA01_SUMMARY', sum(r[1]=='PASS' for r in results), '/', len(results), flush=True)
