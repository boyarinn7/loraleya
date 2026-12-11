from urllib.parse import urlsplit, parse_qs
from playwright.sync_api import expect
from runtime import safe_url

def require(ok, message):
    if not ok:
        raise AssertionError(message)

def modal_to_form(page, load, material):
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

