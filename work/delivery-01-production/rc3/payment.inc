// Only replace the theme's own decision, at its existing priority. Do not
// resurrect gateways removed by WooCommerce or another gateway filter.
function llra_theme_bridge(){
    $tag='woocommerce_available_payment_gateways';
    if(has_filter($tag,'loraleya_checkout_available_gateways')===100
        &&has_action('woocommerce_checkout_create_order','loraleya_checkout_create_order')===20
        &&remove_filter($tag,'loraleya_checkout_available_gateways',100)){
        add_filter($tag,'llra_gateways',100);
        add_action('woocommerce_checkout_create_order','llra_online_order',PHP_INT_MAX,2);
        add_action('woocommerce_checkout_order_created','llra_saved_order',0);
    }
}
add_action('wp_loaded','llra_theme_bridge',1);
function llra_ready_cart(){
    $lines=WC()->cart?WC()->cart->get_cart():[];
    if(!$lines)return false;
    foreach($lines as $line){
        $p=$line['data']??null;
        if(!($p instanceof WC_Product)||!$p->is_type(['simple','variation'])
            ||!$p->needs_shipping()||!$p->is_purchasable()||$p->get_stock_status()!=='instock'
            ||$p->is_on_backorder($line['quantity'])||!$p->has_enough_stock($line['quantity'])
            ||!empty($line['_ll_custom_request_id'])||$p->get_meta('_ll_custom_request_id'))return false;
    }
    return true;
}
function llra_gateways($available){
    $normal=loraleya_checkout_available_gateways($available);
    $gateway=$available['yookassa_epl']??null;
    if(!in_array($_GET['wc-ajax']??'',['update_order_review','checkout'],true)
        ||is_wc_endpoint_url('order-pay')||!wp_doing_ajax()
        ||array_keys($normal)!==['ll_manager_confirmation']
        ||!($gateway instanceof YooKassaGatewayEPL)||$gateway->enabled!=='yes'
        ||!llp_enabled('sales'))return $normal;
    $form=llra_request();
    if(array_values((array)($form['shipping_method']??[]))!==['fivepost_shipping_method:pickup'])return $normal;
    // Woo asks again after the order is persisted and the publication mutex
    // has been released. Only use the very same guarded object in this request.
    if(isset($GLOBALS['llra_paid_path'])){
        if(empty($GLOBALS['llra_saved'])||($_GET['wc-ajax']??'')!=='checkout')return $normal;
    }elseif(!llra_ready_cart()||!llodg_verify($form))return $normal;
    return ['yookassa_epl'=>$gateway];
}
// Registered after the independent guard at the same final priority.
function llra_online_order($order,$data){
    if(!llodg_relevant($data,$order))return;
    $method=$order->get_payment_method('edit');
    if($method!=='yookassa_epl'&&($data['payment_method']??'')!=='yookassa_epl')return;
    if($method!=='yookassa_epl'||($data['payment_method']??'')!==$method
        ||($_GET['wc-ajax']??'')!=='checkout'||!llp_enabled('sales')||!llra_ready_cart()
        ||$order->get_meta('_ll_custom_request_id')||$order->get_meta('_ll_custom_conversion_complete')
        ||$order->get_meta('_ll_manager_confirmation_required')!=='yes'
        ||$order->get_meta('_ll_preliminary_shipping_cost')!=='informational'
        ||has_action('woocommerce_checkout_create_order','llodg_before_save')!==PHP_INT_MAX
        ||!llodg_verify($data,$order))throw new RuntimeException(llodg_error_message());
    $order->update_meta_data('_ll_manager_confirmation_required','no');
    $order->update_meta_data('_ll_preliminary_shipping_cost','confirmed');
    $GLOBALS['llra_paid_path']=$order;
}
function llra_saved_order($order){
    $GLOBALS['llra_saved']=($GLOBALS['llra_paid_path']??null)===$order&&$order->get_id()>0;
}
