<?php
define('ABSPATH','/var/www/test/');define('ARRAY_A','ARRAY_A');
function home_url($p){return 'https://loraleya.ru/test/';} function site_url($p){return home_url($p);}
function add_action(...$a){} function add_filter(...$a){} function has_filter($tag,$fn){return ['lldfix_rates'=>120,'llra_rates'=>121][$fn]??false;}
function wc_get_price_decimals(){return 2;} function esc_attr($v){return htmlspecialchars($v,ENT_QUOTES,'UTF-8');} function wp_json_encode($v){return json_encode($v);} function wp_hash($v){return hash_hmac('sha256',$v,'local-fixture-not-a-secret');} function wp_unslash($v){return $v;}
class StubDB {public $base_prefix='wpstg0_',$last_error='',$row=[];function prepare($q,$id){return $q;} function get_results($q,$format){return [$this->row];}}
$GLOBALS['wpdb']=new StubDB();
class WC_Product {function get_id(){return 1;} function get_weight(){return '1';} function get_length(){return '3';} function get_width(){return '2';} function get_height(){return '1';}}
class WC_Shipping_Rate {public $cost=250,$meta=[],$taxes=[];function get_method_id(){return 'fivepost_shipping_method';}function get_meta_data(){return $this->meta;}function add_meta_data($k,$v){$this->meta[$k]=$v;}function get_cost(){return $this->cost;}function set_cost($v){$this->cost=$v;}function get_taxes(){return $this->taxes;}function set_taxes($v){$this->taxes=$v;}}
class StubCart {
 public $lines,$items=2880.0,$fee=0.0,$tax=0.0,$ship=250.0,$shipTax=0.0,$total=3130.0;
 function get_cart(){return $this->lines;} function get_shipping_total(){return $this->ship;} function get_shipping_tax(){return $this->shipTax;}
 function get_cart_contents_total(){return $this->items;} function get_fee_total(){return $this->fee;} function get_total_tax(){return $this->tax;} function get_total($context='view'){return $this->total;}
}
class StubOrderLine {public $total=2880.0,$tax=0.0,$qty=1;function get_product_id(){return 1;}function get_variation_id(){return 0;}function get_quantity(){return $this->qty;}function get_total($context='view'){return $this->total;}function get_total_tax(){return $this->tax;}function get_method_id(){return 'fivepost_shipping_method';}}
class WC_Order {
 public $meta=[],$ship=250.0,$shipTax=0.0,$tax=0.0,$total=3130.0,$items=[],$address='';
 function get_items($type){return $this->items[$type]??[];}function get_shipping_total($context='view'){return $this->ship;}function get_shipping_tax($context='view'){return $this->shipTax;}
 function get_total_tax($context='view'){return $this->tax;}function get_total($context='view'){return $this->total;}
 function get_billing_city(){return 'Санкт-Петербург';}function get_billing_state(){return 'Санкт-Петербург';}function get_meta($k){return $this->meta[$k]??'';}
 function set_billing_address_1($v){$this->address=$v;}function update_meta_data($k,$v){$this->meta[$k]=$v;}
}
class Fivepost_Shipping_Method {static function sign_search_params($params){unset($params['sig']);return hash('sha256',json_encode($params));}}
function mock_search($city='Санкт-Петербург',$state='Санкт-Петербург'){$p=['city'=>$city,'state'=>$state,'postcode'=>'','country'=>'RU'];$p['sig']=Fivepost_Shipping_Method::sign_search_params($p);return base64_encode(json_encode($p));}
class StubSession {public $methods=['fivepost_shipping_method:pickup'];function get($key,$default){return $this->methods;}}
class StubShipping {public $packages;function get_packages(){return $this->packages;}}
class StubWC {public $cart,$session,$ship;function shipping(){return $this->ship;}}
function WC(){return $GLOBALS['wc'];}
function lldfix_selection(){return [$_POST['fivepost_point_id']??'',$_POST['fivepost_point_zone']??''];}
function lldfix_quote($rate,$package){return abs($rate->get_cost()-302.133)<1e-5?($rate->get_meta_data()['_lldfix_quote']??null):null;}
require __DIR__.'/lora-delivery-locality-adapter.php';
$n=0;function check($name,$ok){global $n;if(!$ok)throw new RuntimeException('FAIL '.$name);echo "PASS $name\n";$n++;}
$id='3165b19c-112d-4d04-bc44-98547185f144';$a=array_combine(llr2loc_fields(),['Санкт-Петербург г','г','Санкт-Петербург','г','fixture']);
$wpdb->row=$a+['id'=>$id,'is_active'=>1,'ext_status'=>'ACTIVE','date_sync'=>date('Y-m-d H:i:s',time()-3600),'full_address'=>'Тестовый адрес'];
$wc=new StubWC();$wc->cart=new StubCart();$wc->session=new StubSession();$wc->ship=new StubShipping();
$wc->cart->lines=['key'=>['product_id'=>1,'variation_id'=>0,'quantity'=>1,'data'=>new WC_Product()]];
$rate=new WC_Shipping_Rate();$q=['id'=>$id,'zone'=>'3','carrier'=>302.13,'customer'=>250.0];$rate->meta=['_lldfix_quote'=>$q,'rates'=>['3'=>(object)['delivery_price'=>302.133]],'search_params'=>mock_search(),'points'=>1];
$pkg=['contents'=>$wc->cart->lines,'destination'=>['city'=>'Санкт-Петербург','state'=>'Санкт-Петербург','country'=>'RU'],'rates'=>['fivepost_shipping_method:pickup'=>$rate]];
$wc->ship->packages=[$pkg];
$_POST=['billing_city'=>'Санкт-Петербург','billing_state'=>'Санкт-Петербург','fivepost_point_id'=>$id,'fivepost_point_zone'=>'3','llra_locality'=>llra_token($a),'shipping_method'=>['fivepost_shipping_method:pickup']];
check('token integrity',llra_unpack($_POST['llra_locality'])===$a);
check('tampered token rejected',llra_unpack($_POST['llra_locality'].'x')===null);
check('R3 original amount restored precisely',is_array(llra_quote($rate,$pkg,$_POST)));
llra_rates([$rate],$pkg);check('matching quote confirmed',is_array($rate->meta['_llra_confirmed']));
check('fresh server quote passes',ll_delivery_r2_verify_checkout($_POST));
$order=new WC_Order();$line=new StubOrderLine();$shipLine=new StubOrderLine();$shipLine->total=250.0;
$order->items=['line_item'=>[$line],'shipping'=>[$shipLine]];
$order->meta=['_fivepost_point_id'=>$id,'_ll_fivepost_point_id'=>$id,'_fivepost_point_zone'=>'3','_ll_fivepost_point_zone'=>'3','_ll_delivery_service'=>'fivepost','_ll_delivery_rate_id'=>'fivepost_shipping_method:pickup'];
check('actual order total 2880 + 250 = 3130 passes',ll_delivery_r2_verify_checkout($_POST,$order));
$order->total=2880;check('shipping line 250 but grand total omits shipping rejected',!ll_delivery_r2_verify_checkout($_POST,$order));$order->total=3130;
$order->ship=0;check('shipping line valid but order shipping total zero rejected',!ll_delivery_r2_verify_checkout($_POST,$order));$order->ship=250;
$wc->cart->total=2880;check('cart grand total omits confirmed delivery rejected',!ll_delivery_r2_verify_checkout($_POST));$wc->cart->total=3130;
$wc->cart->ship=0;check('cart shipping total inconsistent with quote rejected',!ll_delivery_r2_verify_checkout($_POST));$wc->cart->ship=250;
$line->total=2879.99;check('final order line amounts do not reconcile rejected',!ll_delivery_r2_verify_checkout($_POST,$order));$line->total=2880;
$wc->cart->items=2600.25;$wc->cart->fee=19.75;$wc->cart->tax=140.0;$wc->cart->total=3010.0;
$line->total=2600.25;$feeLine=new StubOrderLine();$feeLine->total=19.75;$order->items['fee']=[$feeLine];$order->tax=140;$order->total=3010;
check('discounted net goods plus fee tax and delivery reconcile',ll_delivery_r2_verify_checkout($_POST,$order));
$wc->cart->ship=0;$wc->cart->total=2760.0;$order->ship=0;$order->total=2760;
check('confirmed zero delivery reconciles totals',llra_totals_match(0,$order));
$wc->cart->items=2880;$wc->cart->fee=0;$wc->cart->tax=0;$wc->cart->ship=250;$wc->cart->total=3130;
$line->total=2880;unset($order->items['fee']);$order->tax=0;$order->ship=250;$order->total=3130;
$_POST['llra_review_epoch']='current-1';$receipt=llra_review_fragment([])['#llra-review-receipt'];
check('current review receipt ready when signed map matches',strpos($receipt,'data-llra-epoch="current-1"')!==false&&strpos($receipt,'data-llra-ready="1"')!==false);
$oldSearch=$rate->meta['search_params'];$rate->meta['search_params']=mock_search('Другой город');
check('stale signed map payload cannot yield ready receipt',!llra_review_ready($_POST));$rate->meta['search_params']=$oldSearch;
$rate->meta['points']=0;check('missing native points denies readiness',!llra_review_ready($_POST));$rate->meta['points']=1;
$_POST['llra_review_epoch']='bad"';$receipt=llra_review_fragment([])['#llra-review-receipt'];
check('malformed receipt marker not reflected',strpos($receipt,'data-llra-epoch=""')!==false&&strpos($receipt,'data-llra-ready="0"')!==false);unset($_POST['llra_review_epoch']);
$old=$_POST;$_POST['billing_state']='Другой регион';check('forged region rejected',!ll_delivery_r2_verify_checkout($_POST));$_POST=$old;
$oldrow=$wpdb->row;$wpdb->row['address_region']='Другой регион';check('wrong-region point rejected',!ll_delivery_r2_verify_checkout($_POST));$wpdb->row=$oldrow;
$wc->cart->lines['key']['quantity']=2;check('changed basket rejected',!ll_delivery_r2_verify_checkout($_POST));$wc->cart->lines['key']['quantity']=1;
$oldproof=$rate->meta['_llra_confirmed'];$rate->meta['_llra_confirmed']['expires']=time()-1;check('expired confirmation rejected',!ll_delivery_r2_verify_checkout($_POST));$rate->meta['_llra_confirmed']=$oldproof;
$rate->cost=0;check('unconfirmed zero rejected',!ll_delivery_r2_verify_checkout($_POST));$rate->cost=250;
$wc->ship->packages=[$pkg,$pkg];check('multi-package scenario rejected',!ll_delivery_r2_verify_checkout($_POST));$wc->ship->packages=[$pkg];
$wpdb->row['date_sync']=date('Y-m-d H:i:s',time()-8*86400);check('stale point rejected',!ll_delivery_r2_verify_checkout($_POST));$wpdb->row=$oldrow;
$_POST['llra_locality']='invalid';llra_rates([$rate],$pkg);check('invalid locality pending not free',$rate->cost===0&&$rate->meta['_lldfix_quote']===false&&$rate->meta['_llra_confirmed']===false);
echo "TOTAL $n PASS\n";
