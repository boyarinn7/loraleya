<?php
function is_admin(){return !empty($GLOBALS['admin']);}
function is_checkout(){return true;}
function is_wc_endpoint_url($k){return !empty($GLOBALS['pay']);}
function wp_doing_ajax(){return !empty($_GET['wc-ajax']);}
function loraleya_checkout_available_gateways($g){
    if(is_admin()&&!wp_doing_ajax())return $g;
    if(is_wc_endpoint_url('order-pay')){unset($g['ll_manager_confirmation']);return $g;}
    if(is_checkout()||wp_doing_ajax())return isset($g['ll_manager_confirmation'])?['ll_manager_confirmation'=>$g['ll_manager_confirmation']]:$g;
    return $g;
}
class YooKassaGatewayEPL{public $enabled='yes';}
class WC_Order{
    public $meta=['_ll_manager_confirmation_required'=>'yes','_ll_preliminary_shipping_cost'=>'informational',
        '_ll_delivery_service'=>'fivepost','_ll_delivery_rate_id'=>METHOD,'_fivepost_point_id'=>PVZ,
        '_ll_fivepost_point_id'=>PVZ,'_fivepost_point_zone'=>'1','_ll_fivepost_point_zone'=>'1'];
    public $method='yookassa_epl';
    function get_payment_method(){return $this->method;}
    function get_meta($k){return $this->meta[$k]??'';}
    function update_meta_data($k,$v){$this->meta[$k]=$v;}
    function get_items($type){return $type==='fee'?[]:[new class($type){
        function __construct(public $type){}
        function get_product_id(){return 1;}
        function get_variation_id(){return 0;}
        function get_quantity(){return 1;}
        function get_method_id(){return 'fivepost_shipping_method';}
        function get_total(){return $this->type==='shipping'?$GLOBALS['shipping']:350;}
        function get_total_tax(){return 0;}
    }];}
    function get_id(){return 42;}
    function get_shipping_total(){return $GLOBALS['shipping'];}
    function get_shipping_tax(){return 0;}
    function get_total(){return 350+$GLOBALS['shipping'];}
    function get_total_tax(){return 0;}
    function get_billing_city(){return $_POST['billing_city'];}
    function get_billing_state(){return $_POST['billing_state'];}
    function set_billing_address_1($v){$this->meta['address']=$v;}
}
function check_theme(){
    global $contents,$proof;
    $m=['ll_manager_confirmation'=>new stdClass];
    $y=['yookassa_epl'=>new YooKassaGatewayEPL];
    $all=$m+$y;
    $form=$_POST;
    $_GET=['wc-ajax'=>'update_order_review'];
    $_POST=['post_data'=>http_build_query($form)];
    ok(loraleya_checkout_available_gateways($all)===$m&&llra_gateways($all)===$y,'review gateway');
    ok(llra_gateways($m)===$m,'missing gateway');
    $y['yookassa_epl']->enabled='no';ok(llra_gateways($all)===$m,'disabled gateway');$y['yookassa_epl']->enabled='yes';
    $_POST=$form;
    foreach(['ll_cdek:manager','ll_yandex:manager'] as $manual){
        $_POST['shipping_method']=[$manual];ok(llra_gateways($all)===$m,'other carrier');
    }
    $_POST=$form;
    $contents[]=$contents[0]+['_ll_custom_request_id'=>1];
    ok(!llra_ready_cart()&&llra_gateways($all)===$m,'mixed');
    array_pop($contents);
    $_GET=[];$GLOBALS['admin']=true;ok(llra_gateways($all)===$all,'admin');$GLOBALS['admin']=false;
    $GLOBALS['pay']=true;ok(llra_gateways($all)===$y,'order-pay');$GLOBALS['pay']=false;
    $_GET=['wc-ajax'=>'checkout'];
    $_POST['fivepost_point_zone']='2';ok(llra_gateways($all)===$m,'wrong zone gateway');
    $_POST=$form;
    $o=new WC_Order;
    $o->method='ll_manager_confirmation';
    llra_online_order($o,$form+['payment_method'=>$o->method]);
    ok($o->get_meta('_ll_manager_confirmation_required')==='yes','manager path');
    $o=new WC_Order;
    $_POST['payment_method']=$o->method;
    ok(llra_gateways($all)===$y,'final gateway');
    $o->meta['_ll_custom_request_id']=9;
    try{llra_online_order($o,$_POST);throw new LogicException('custom admitted');}catch(RuntimeException $e){}
    unset($o->meta['_ll_custom_request_id']);
    llodg_before_save($o,$_POST);
    llra_online_order($o,$_POST);
    ok($o->get_meta('_ll_manager_confirmation_required')==='no'&&$o->get_meta('_ll_preliminary_shipping_cost')==='confirmed'
        &&$o->get_meta('_lls1_order_generation')===$GLOBALS['context']['generation'],'order metadata');
    llra_saved_order($o);
    $proof=false;
    ok(llra_gateways($all)===$y,'gateway after unlock');
    $proof=true;unset($GLOBALS['llra_paid_path'],$GLOBALS['llra_saved']);
}
