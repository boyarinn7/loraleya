<?php
const ABSPATH=__DIR__.'/',METHOD='fivepost_shipping_method:pickup';
function absint($v){return abs((int)$v);}
function get_option($k,$d=false){return $d;}
function is_utf8_charset(){return true;}
function apply_filters($k,$v,...$args){
    if($k==='woocommerce_shipping_chosen_method'&&isset($GLOBALS['preserve']))return ($GLOBALS['preserve'])($v,...$args);
    return $v;
}
class PickupFixture{static function get_local_pickup_method_ids(){return [];}}
class_alias(PickupFixture::class,'Automattic\WooCommerce\StoreApi\Utilities\LocalPickupUtils');
require getenv('WP_FORMATTING');
$wc=getenv('WC_ROOT');
require $wc.'/src/Enums/ProductTaxStatus.php';
require $wc.'/includes/wc-formatting-functions.php';
require $wc.'/includes/class-wc-shipping-rate.php';
require $wc.'/includes/wc-cart-functions.php';
function llp_enabled($key){return $key==='sales';}
function lls1_checkout_context(){return $GLOBALS['proof']?$GLOBALS['context']:null;}
function WC(){
    static $wc;
    return $wc??=new class{
        public $session,$cart;
        function __construct(){
            $this->session=new class{
                function get($key,$default=null){return $key==='chosen_shipping_methods'?[METHOD]:$default;}
            };
            $this->cart=new class{
                public $cart_context='shortcode';
                function get_coupons(){return [];}
                function get_cart(){return $GLOBALS['contents'];}
                function get_shipping_total(){return $GLOBALS['shipping'];}
                function get_total($type){return 350+$GLOBALS['shipping'];}
                function get_cart_contents_total(){return 350;}
                function get_fee_total(){return 0;}
                function get_total_tax(){return 0;}
                function get_shipping_tax(){return 0;}
            };
        }
        function shipping(){return $this;}
        function get_packages(){return [$GLOBALS['pkg']];}
    };
}
