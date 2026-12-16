<?php
/** Plugin Name: LoraLeya delivery order guard (R2 development, staging only) */
defined('ABSPATH') || exit;
if (rtrim(home_url('/'), '/') !== 'https://loraleya.ru/test'
    || rtrim(site_url('/'), '/') !== 'https://loraleya.ru/test'
    || substr(rtrim(str_replace('\\','/',ABSPATH),'/'),-5) !== '/test'
    || $GLOBALS['wpdb']->base_prefix !== 'wpstg0_') return;

// This module must remain loaded even if the calculator or locality adapter fails.
// A missing verifier is a denial, never a successful free delivery.
function llodg_is_fivepost($method) {
    return is_string($method) && ($method === 'fivepost_shipping_method'
        || strpos($method, 'fivepost_shipping_method:') === 0);
}
function llodg_contains_fivepost($methods) {
    foreach ((array)$methods as $method) if (llodg_is_fivepost($method)) return true;
    return false;
}
function llodg_chosen_methods() {
    return function_exists('WC') && WC() && WC()->session
        ? (array)WC()->session->get('chosen_shipping_methods', []) : [];
}
function llodg_relevant($data, $order = null) {
    if (llodg_contains_fivepost(llodg_chosen_methods())
        || llodg_contains_fivepost($data['shipping_method'] ?? [])) return true;
    if ($order instanceof WC_Order) {
        foreach ($order->get_items('shipping') as $item) {
            if (llodg_is_fivepost($item->get_method_id())) return true;
        }
        if ($order->get_meta('_ll_delivery_service') === 'fivepost') return true;
    }
    return false;
}
function llodg_verify($data, $order = null) {
    // Deliberately do not use an allow-by-default filter or trust a client flag.
    if (!is_callable('ll_delivery_r2_verify_checkout')) return false;
    try {
        return ll_delivery_r2_verify_checkout($data, $order) === true;
    } catch (Throwable $e) {
        error_log('Lora delivery guard: verification failed');
        return false;
    }
}
function llodg_error_message() {
    return 'Стоимость доставки 5Post не подтверждена. Проверьте населённый пункт и выберите доступный пункт выдачи повторно.';
}
function llodg_validate($data, $errors) {
    if (llodg_relevant($data) && !llodg_verify($data)) {
        $errors->add('llodg_unconfirmed', llodg_error_message(), ['id'=>'billing_city']);
    }
}
function llodg_before_save($order, $data) {
    if (llodg_relevant($data, $order) && !llodg_verify($data, $order)) {
        throw new RuntimeException(llodg_error_message());
    }
}
// Register independently of after_setup_theme and all R3 activation checks.
add_action('woocommerce_after_checkout_validation','llodg_validate',PHP_INT_MAX,2);
add_action('woocommerce_checkout_create_order','llodg_before_save',PHP_INT_MAX,2);
