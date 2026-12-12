<?php
/**
 * Plugin Name: LoraLeya ready curtains pilot (staging only)
 * Description: LORA-COMMERCE-01; WooCommerce variable products, no custom stock ledger.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (rtrim(home_url('/'), '/') !== 'https://loraleya.ru/test' || rtrim(site_url('/'), '/') !== 'https://loraleya.ru/test') return;
const LLR_OPTION = 'lora_commerce_01_pilot';
const LLR_MARKER = 'LORA-COMMERCE-01';
function llr_state() { $s = get_option(LLR_OPTION, []); return is_array($s) ? $s : []; }
function llr_running() { return (llr_state()['status'] ?? '') === 'installed'; }
function llr_ids() { $s = llr_state(); return array_map('intval', is_array($s['variations'] ?? null) ? $s['variations'] : []); }
function llr_parents() { $s = llr_state(); return array_map('intval', is_array($s['products'] ?? null) ? $s['products'] : []); }
function llr_qty($raw, $allow_zero = false) {
    if (!is_string($raw) && !is_int($raw)) return null;
    $raw = (string) $raw;
    if ($allow_zero && $raw === '0') return 0;
    return preg_match('/^[1-9][0-9]{0,2}$/D', $raw) ? (int) $raw : null;
}
function llr_post($key) { return isset($_POST[$key]) && is_scalar($_POST[$key]) ? wp_unslash((string) $_POST[$key]) : ''; }
function llr_variation($id) {
    if (!function_exists('wc_get_product') || !in_array((int) $id, llr_ids(), true)) return null;
    $v = wc_get_product((int) $id);
    if (!$v instanceof WC_Product_Variation || !in_array((int) $v->get_parent_id(), llr_parents(), true) || $v->get_meta('_lora_ready_pilot') !== LLR_MARKER) return null;
    $p = wc_get_product($v->get_parent_id());
    if (!$p instanceof WC_Product_Variable || $p->get_meta('_lora_ready_pilot') !== LLR_MARKER) return null;
    return $v;
}
function llr_cart() {
    if (!function_exists('WC')) return null;
    if (!WC()->cart && function_exists('wc_load_cart')) wc_load_cart();
    return WC()->cart;
}
function llr_stock_config($v) {
    return get_option('woocommerce_manage_stock') === 'yes' && $v->get_manage_stock() === true &&
        (int) $v->get_stock_managed_by_id() === (int) $v->get_id() && $v->get_backorders() === 'no' && $v->get_stock_quantity() !== null;
}
function llr_available($v, $cart, $exclude_key = '') {
    if (!llr_stock_config($v)) return 0;
    $stock = max(0, (int) $v->get_stock_quantity());
    $held = function_exists('wc_get_held_stock_quantity') ? max(0, (int) wc_get_held_stock_quantity($v)) : 0;
    $used = 0;
    if ($cart) foreach ($cart->get_cart() as $key => $line) {
        if ($key === $exclude_key) continue;
        $product = $line['data'] ?? null;
        if ($product instanceof WC_Product && (int) $product->get_stock_managed_by_id() === (int) $v->get_id()) $used += max(0, (int) $line['quantity']);
    }
    return max(0, $stock - $held - $used);
}
function llr_quote($v, $cart) {
    $p = wc_get_product($v->get_parent_id());
    $valid = llr_stock_config($v);
    $stock = $valid ? max(0, (int) $v->get_stock_quantity()) : 0;
    $purchasable = $valid && $p && $p->get_status() === 'publish' && $v->get_status() === 'publish' && $v->is_purchasable() && $v->is_in_stock() && !$v->is_sold_individually();
    $price = $v->get_price() === '' ? 'Цена не указана' : html_entity_decode(wp_strip_all_tags(wc_price(wc_get_price_to_display($v))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return ['id' => $v->get_id(), 'price' => $price, 'stock' => $stock, 'available' => $purchasable ? llr_available($v, $cart) : 0, 'purchasable' => (bool) $purchasable];
}
function llr_fail($message, $status = 400, $quote = null) { wp_send_json_error(['message' => $message, 'quote' => $quote], $status); }
function llr_auth($nonce_action = 'lora_ready_01') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') llr_fail('Требуется POST.', 405);
    if (!check_ajax_referer($nonce_action, 'nonce', false)) llr_fail('Обновите страницу и повторите.', 403);
    if (!llr_running()) llr_fail('Покупка готовых изделий временно недоступна.', 409);
}
function llr_read_variation() {
    $raw = llr_post('variation_id');
    return preg_match('/^[1-9][0-9]{0,15}$/D', $raw) ? llr_variation((int) $raw) : null;
}
function llr_ajax_quote() {
    llr_auth(); $v = llr_read_variation(); $cart = llr_cart();
    if (!$v || !$cart) llr_fail('Товар не найден или корзина недоступна.', 404);
    wp_send_json_success(['quote' => llr_quote($v, $cart)]);
}
function llr_add($v, $quantity, $cart) {
    if (!$v || !$cart || $quantity === null) llr_fail('Выберите допустимые размер и количество.');
    $quote = llr_quote($v, $cart);
    if (!$quote['purchasable'] || $quantity > $quote['available']) llr_fail('Недостаточно товара на складе.', 409, $quote);
    $parent = (int) $v->get_parent_id(); $attrs = $v->get_variation_attributes();
    if (!apply_filters('woocommerce_add_to_cart_validation', true, $parent, $quantity, $v->get_id(), $attrs)) llr_fail('WooCommerce отклонил добавление.', 409, $quote);
    try { $key = $cart->add_to_cart($parent, $quantity, $v->get_id(), $attrs); }
    catch (Throwable $e) { $key = false; }
    if (!$key) llr_fail('WooCommerce не добавил товар. Проверьте корзину и наличие.', 409, llr_quote($v, $cart));
    $cart->calculate_totals();
    wp_send_json_success(['cart_key' => $key, 'cart_count' => $cart->get_cart_contents_count(), 'cart_total' => $cart->get_cart_total(), 'quote' => llr_quote($v, $cart)]);
}
function llr_ajax_add() { llr_auth(); llr_add(llr_read_variation(), llr_qty(llr_post('quantity')), llr_cart()); }
foreach (['lora_ready_quote' => 'llr_ajax_quote', 'lora_ready_add' => 'llr_ajax_add'] as $action => $handler) {
    add_action('wp_ajax_' . $action, $handler); add_action('wp_ajax_nopriv_' . $action, $handler);
}
// Guard the existing theme AJAX paths only for pilot product/variation IDs.
function llr_legacy_add() {
    $p = (int) llr_post('product_id'); $id = (int) llr_post('variation_id');
    if (!in_array($p, llr_parents(), true) && !in_array($p, llr_ids(), true) && !in_array($id, llr_ids(), true)) return;
    llr_auth('loraleya_nonce'); $v = llr_read_variation();
    if (!$v || (int) $v->get_parent_id() !== $p) llr_fail('Несовместимые товар и вариация.');
    llr_add($v, llr_qty(llr_post('quantity')), llr_cart());
}
function llr_legacy_update() {
    $cart = llr_cart(); if (!$cart) return;
    $key = llr_post('cart_key'); $line = $cart->get_cart_item($key);
    if (!$line || !in_array((int) ($line['variation_id'] ?? 0), llr_ids(), true)) return;
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !check_ajax_referer('loraleya_nonce', 'nonce', false)) llr_fail('Обновите страницу и повторите.', 403);
    $qty = llr_qty(llr_post('quantity'), true); $v = llr_variation($line['variation_id']);
    if ($qty === null) llr_fail('Количество должно быть целым от 0 до 999.');
    if ($qty > 0 && (!$v || !$v->is_in_stock() || !$v->is_purchasable() || $qty > llr_available($v, $cart, $key))) llr_fail('Недостаточно товара на складе.', 409);
    // Let the existing handler perform the standard update/removal.
}
foreach (['wp_ajax_', 'wp_ajax_nopriv_'] as $prefix) {
    add_action($prefix . 'loraleya_add_to_cart', 'llr_legacy_add', 1);
    add_action($prefix . 'loraleya_update_cart_item', 'llr_legacy_update', 1);
}
add_filter('woocommerce_update_cart_validation', function ($passed, $key, $values, $quantity) {
    if (!$passed || !in_array((int) ($values['variation_id'] ?? 0), llr_ids(), true) || (int) $quantity === 0) return $passed;
    $v = llr_variation($values['variation_id']); $qty = llr_qty($quantity);
    if ($qty === null || !$v || !$v->is_in_stock() || !$v->is_purchasable() || $qty > llr_available($v, llr_cart(), $key)) {
        wc_add_notice('Недостаточно готовых изделий на складе.', 'error'); return false;
    }
    return true;
}, 10, 4);
add_filter('woocommerce_attribute_label', function ($label, $name) {
    return ['llready_size' => 'Размер', 'llready_shade' => 'Оттенок'][$name] ?? $label;
}, 10, 2);
// Native WooCommerce owns line-item metadata, checkout reservations and stock transitions.
add_action('wp_footer', function () {
    $state = llr_state();
    if (!llr_running() || !is_page((int) ($state['page_id'] ?? 0)) || !function_exists('wc_get_cart_url')) return;
    $rows = [];
    foreach (llr_ids() as $id) {
        $v = llr_variation($id); if (!$v || $v->get_status() !== 'publish') continue;
        $p = wc_get_product($v->get_parent_id()); if (!$p || $p->get_status() !== 'publish') continue;
        $a = $v->get_attributes();
        $material = (string) $p->get_meta('_lora_ready_material'); $group = (string) $p->get_meta('_lora_ready_group');
        if (empty($a['llready_size']) || empty($a['llready_shade']) || !$material || !$group) continue;
        $rows[] = ['id' => $id, 'material' => $material, 'group' => $group, 'shade' => $a['llready_shade'], 'size' => $a['llready_size']];
    }
    $ajax = admin_url('admin-ajax.php'); $cart = wc_get_cart_url();
    if ($ajax !== 'https://loraleya.ru/test/wp-admin/admin-ajax.php' || strpos($cart, 'https://loraleya.ru/test/') !== 0) return;
    $config = ['ajax' => $ajax, 'cart' => $cart, 'nonce' => wp_create_nonce('lora_ready_01'), 'rows' => $rows];
    echo '<style>#lora-ready-field{margin:0 0 1rem;padding:0;border:0}#lora-ready-field label{display:block;color:#e8e0d0;margin-bottom:.35rem}#lora-ready-size{display:block;width:100%;padding:.55rem;background:#1a1917;color:#e8e0d0;border:1px solid #c5a55a}#lora-ready-field[hidden],#lora-ready-cart[hidden]{display:none!important}</style>';
    echo '<script type="application/json" id="lora-ready-config">' . wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . '</script>';
    echo '<script>';
    echo <<<'LORA_READY_JS'
(function () {
    'use strict';
    const cfgEl = document.getElementById('lora-ready-config');
    const dialog = document.getElementById('ll05-dialog');
    const order = document.getElementById('ll05-modal-order');
    const qty = document.getElementById('ll05-qty');
    const buy = dialog && dialog.querySelector('.ll05-buy');
    const note = document.getElementById('ll05-buy-note');
    if (!cfgEl || !dialog || !order || !qty || !buy || !note) return;
    const cfg = JSON.parse(cfgEl.textContent);
    const field = document.createElement('fieldset');
    field.id = 'lora-ready-field'; field.hidden = true;
    const label = document.createElement('label');
    label.htmlFor = 'lora-ready-size'; label.textContent = 'Размер готового изделия';
    const size = document.createElement('select');
    size.id = 'lora-ready-size'; size.setAttribute('aria-describedby', 'll05-buy-note');
    field.append(label, size);
    qty.closest('.ll05-qty').before(field);
    const cart = document.createElement('a');
    cart.id = 'lora-ready-cart'; cart.className = 'll05-btn';
    cart.href = cfg.cart; cart.textContent = 'Перейти в корзину'; cart.hidden = true;
    note.after(cart); note.setAttribute('aria-live', 'polite');
    let selection = '', quote = null, serial = 0, adding = false, loading = false, prefix = '';
    const defaultNote = note.textContent;
    function validQuantity() { return /^[1-9][0-9]{0,2}$/.test(qty.value) ? Number(qty.value) : 0; }
    function paint(message) {
        buy.disabled = adding || loading || !quote || !quote.purchasable || !validQuantity() || validQuantity() > quote.available;
        if (typeof message === 'string') { note.textContent = message; return; }
        if (!quote) return;
        const details = quote.price + ' за шт. · Остаток: ' + quote.stock + ' шт. · Доступно для добавления: ' + quote.available + ' шт.';
        const warning = !quote.purchasable || !quote.available ? ' Сейчас недоступно.' :
            !validQuantity() ? ' Укажите целое количество от 1 до 999.' :
            validQuantity() > quote.available ? ' Недостаточно остатка.' : '';
        note.textContent = (prefix ? prefix + ' ' : '') + details + warning;
    }
    function setOptions(rows) {
        size.replaceChildren(new Option('Выберите размер', ''));
        rows.forEach(row => size.add(new Option(row.size, String(row.id))));
    }
    async function request(action, fields) {
        const endpoint = new URL(cfg.ajax, location.href);
        if (location.origin !== 'https://loraleya.ru' || !location.pathname.startsWith('/test/') ||
            endpoint.origin !== location.origin || endpoint.pathname !== '/test/wp-admin/admin-ajax.php') throw Error('unsafe endpoint');
        const body = new URLSearchParams(Object.assign({action, nonce: cfg.nonce}, fields));
        const response = await fetch(endpoint.href, {method: 'POST', credentials: 'same-origin', redirect: 'error', body, cache: 'no-store'});
        const result = await response.json();
        if (!result || typeof result.success !== 'boolean') throw Error('invalid response');
        if (!response.ok && result.success) throw Error('invalid status');
        return result;
    }
    function sync() {
        const params = new URL(order.href).searchParams;
        const material = params.get('lora_material') || '';
        const group = params.get('lora_variant') || '';
        const shade = params.get('lora_shade') || '';
        const relevant = dialog.open && !order.hidden && !!material;
        const key = relevant ? JSON.stringify([material, group, shade]) : '';
        if (selection === key) return;
        selection = key; ++serial; quote = null; loading = false; prefix = ''; cart.hidden = true;
        const rows = relevant && shade ? cfg.rows.filter(r => r.material === material && r.group === group && r.shade === shade) : [];
        field.hidden = !rows.length;
        setOptions(rows);
        paint(!relevant ? defaultNote : !shade ? 'Для покупки готового изделия выберите оттенок.' :
            rows.length ? 'Тестовый ассортимент. Выберите размер, чтобы узнать цену и наличие.' :
            'Готовых изделий этого оттенка пока нет. Доступен индивидуальный пошив.');
    }
    async function refresh() {
        const ticket = ++serial; quote = null; prefix = ''; cart.hidden = true;
        if (!size.value || field.hidden) { loading = false; paint('Выберите размер.'); return; }
        loading = true; paint('Проверяем цену и складской остаток…');
        try {
            const r = await request('lora_ready_quote', {variation_id: size.value});
            if (ticket !== serial) return;
            if (r.success) quote = r.data.quote;
            else { loading = false; paint(r.data && r.data.message || 'Не удалось получить наличие.'); return; }
            loading = false; paint();
        } catch (_) {
            if (ticket !== serial) return;
            loading = false; paint('Не удалось получить цену и наличие. Выберите размер повторно.');
        }
    }
    size.addEventListener('change', refresh);
    qty.addEventListener('input', () => { if (quote) paint(); });
    buy.addEventListener('click', async () => {
        if (buy.disabled || adding || !quote || !validQuantity()) return;
        const ticket = serial, id = size.value, amount = validQuantity();
        adding = true; size.disabled = true; qty.disabled = true; paint('Добавляем в корзину…');
        try {
            const r = await request('lora_ready_add', {variation_id: id, quantity: String(amount)});
            if (r.success) {
                document.querySelectorAll('.cart-count').forEach(el => { el.textContent = String(r.data.cart_count); });
                document.body.dispatchEvent(new CustomEvent('lora-ready-cart-updated', {detail: {cart_count: r.data.cart_count}}));
                if (ticket === serial) { quote = r.data.quote; prefix = 'Добавлено: ' + amount + ' шт.'; cart.hidden = false; }
            } else if (ticket === serial) {
                quote = r.data && r.data.quote || null;
                prefix = r.data && r.data.message || 'Не удалось добавить товар.';
            }
        } catch (_) {
            if (ticket === serial) { quote = null; prefix = 'Не удалось подтвердить добавление. Проверьте корзину перед повтором.'; cart.hidden = false; }
        } finally {
            adding = false; size.disabled = false; qty.disabled = false;
            if (ticket === serial) { if (quote) paint(); else paint(prefix || 'Выберите размер повторно.'); }
            else if (quote) paint(); else buy.disabled = true;
        }
    });
    const observer = new MutationObserver(sync);
    observer.observe(order, {attributes: true, attributeFilter: ['href', 'hidden']});
    observer.observe(dialog, {attributes: true, attributeFilter: ['open']});
    sync();
})();
LORA_READY_JS;
    echo '</script>';
}, 99);
