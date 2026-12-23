<?php
/** Plugin Name: Lora Leya — 5Post Store API guard */
defined('ABSPATH')||exit;
if(basename(rtrim(ABSPATH,'/'))==='test'||str_starts_with((string)$GLOBALS['wpdb']->base_prefix,'wpstg'))return;
if(!function_exists('llp_store_api_guard')){
// Classic checkout is the only supported 5Post checkout. Keep both Store API
// boundaries independent of the private release and its integrity checks.
function llp_store_api_guard($order,$request=null): void {
    $methods=[];
    if(function_exists('WC')&&WC()&&WC()->session)
        $methods=(array)WC()->session->get('chosen_shipping_methods',[]);
    if(is_object($request)&&is_callable([$request,'get_param']))
        $methods=array_merge($methods,(array)$request->get_param('shipping_method'));
    if(is_object($order)&&is_callable([$order,'get_items']))
        foreach($order->get_items('shipping') as $line)$methods[]=$line->get_method_id();
    $blocked=is_object($order)&&is_callable([$order,'get_meta'])&&$order->get_meta('_ll_delivery_service')==='fivepost';
    foreach($methods as $m)if(is_string($m)&&($m==='fivepost_shipping_method'||str_starts_with($m,'fivepost_shipping_method:')))$blocked=true;
    if(!$blocked)return;
    $msg='Для доставки 5Post используйте обычную форму оформления заказа.';
    if(class_exists(\Automattic\WooCommerce\StoreApi\Exceptions\RouteException::class))
        throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException('llodg_classic_required',$msg,400);
    throw new RuntimeException($msg);
}
add_action('woocommerce_store_api_checkout_update_order_from_request','llp_store_api_guard',PHP_INT_MIN,2);
add_action('woocommerce_store_api_checkout_order_processed','llp_store_api_guard',PHP_INT_MIN,1);
}
