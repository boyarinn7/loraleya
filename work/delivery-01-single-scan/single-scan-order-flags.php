<?php
/** HPOS and legacy admin flag. Actual sending remains independently blocked
 * by existing test guard; this file does not create shipment permissions. */
require_once __DIR__.'/single-scan-checkout.php';
require_once __DIR__.'/single-scan-shipment-contract.php';
function lls1_order_flag_model(string $mode,bool $stored,bool $unsent,?int $created,int $cutoff): bool {
    if(!$unsent)return false;
    if($stored||$mode!=='NORMAL'||$created===null||$created<=0||$cutoff<0)return true;
    return $created<=$cutoff;
}
function lls1_order_is_fivepost($order): bool {
    if(!($order instanceof WC_Order))return false;
    if($order->get_meta('_ll_delivery_service')==='fivepost')return true;
    foreach($order->get_items('shipping') as $item)if($item->get_method_id()==='fivepost_shipping_method')return true;
    return false;
}
function lls1_order_unsent($order): bool {
    return lls1_ship_meta_state($order->get_meta('_fivepost_order_id'),$order->get_meta('_fivepost_sender_order_id'),$order->get_meta('_fivepost_order_cargoes'))==='UNSENT';
}
function lls1_order_review_status($order): bool {
    if(!lls1_order_is_fivepost($order))return false;
    if(!lls1_order_unsent($order))return true;
    try{
        $policy=lls1_admin_policy();global $wpdb;
        $raw=$wpdb->get_var("SELECT option_value FROM wpstg0_options WHERE option_name='ll_delivery_sync_state_v2'");
        if($wpdb->last_error||!is_string($raw))return true;
        $s=json_decode($raw,true,32,JSON_THROW_ON_ERROR);$cutoff=$s['review_cutoff']??0;
        $date=$order->get_date_created();$created=$date?$date->getTimestamp():null;
        return lls1_order_flag_model($policy['mode'],$order->get_meta('_lls1_review_required')==='yes',true,$created,is_int($cutoff)?$cutoff:-1);
    }catch(Throwable $e){return true;}
}
function lls1_order_columns($columns) {
    $columns['lls1_pvz']='ПВЗ 5Post';return $columns;
}
function lls1_order_flag_html($order): void {
    if(!lls1_order_review_status($order))return;
    $msg=lls1_order_unsent($order)?'● Актуальность ПВЗ не подтверждена. Проверьте доступность перед отправкой.':'● Есть данные передачи 5Post. Перед повтором подтвердите фактическое состояние отправления.';
    echo '<strong style="color:#b32d2e" role="status">'.esc_html($msg).'</strong>';
}
function lls1_order_hpos_column($column,$order) {
    if($column==='lls1_pvz')lls1_order_flag_html($order);
}
function lls1_order_legacy_column($column,$id) {
    if($column==='lls1_pvz')lls1_order_flag_html(wc_get_order($id));
}
function lls1_order_flags_register(): void {
    add_filter('manage_woocommerce_page_wc-orders_columns','lls1_order_columns');
    add_action('manage_woocommerce_page_wc-orders_custom_column','lls1_order_hpos_column',10,2);
    add_filter('manage_edit-shop_order_columns','lls1_order_columns');
    add_action('manage_shop_order_posts_custom_column','lls1_order_legacy_column',10,2);
    add_action('woocommerce_admin_order_data_after_shipping_address','lls1_order_flag_html');
}
