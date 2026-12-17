<?php
define('ABSPATH','/var/www/test/');define('ARRAY_A','ARRAY_A');
function home_url($p){return 'https://loraleya.ru/test/';} function site_url($p){return home_url($p);}
function add_action(...$a){} function add_filter(...$a){} function has_filter($tag,$fn){return ['lldfix_rates'=>120,'llra_rates'=>121][$fn]??false;}
function wp_json_encode($v){return json_encode($v);} function wp_hash($v){return hash_hmac('sha256',$v,'local-fixture-not-a-secret');} function wp_unslash($v){return $v;}
class StubDB {public $base_prefix='wpstg0_',$last_error='',$row=[];function prepare($q,$id){return $q;} function get_results($q,$format){return [$this->row];}}
$GLOBALS['wpdb']=new StubDB();
class WC_Product {function get_id(){return 1;} function get_weight(){return '1';} function get_length(){return '3';} function get_width(){return '2';} function get_height(){return '1';}}
class WC_Shipping_Rate {public $cost=250,$meta=[],$taxes=[];function get_method_id(){return 'fivepost_shipping_method';}function get_meta_data(){return $this->meta;}function add_meta_data($k,$v){$this->meta[$k]=$v;}function get_cost(){return $this->cost;}function set_cost($v){$this->cost=$v;}function get_taxes(){return $this->taxes;}function set_taxes($v){$this->taxes=$v;}}
class StubCart {public $lines;function get_cart(){return $this->lines;}}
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
$rate=new WC_Shipping_Rate();$q=['id'=>$id,'zone'=>'3','carrier'=>302.13,'customer'=>250.0];$rate->meta=['_lldfix_quote'=>$q,'rates'=>['3'=>(object)['delivery_price'=>302.133]],'search_params'=>'native-signed-fixture'];
$pkg=['contents'=>$wc->cart->lines,'destination'=>['city'=>'Санкт-Петербург','state'=>'Санкт-Петербург','country'=>'RU'],'rates'=>['fivepost_shipping_method:pickup'=>$rate]];
$wc->ship->packages=[$pkg];
$_POST=['billing_city'=>'Санкт-Петербург','billing_state'=>'Санкт-Петербург','fivepost_point_id'=>$id,'fivepost_point_zone'=>'3','llra_locality'=>llra_token($a),'shipping_method'=>['fivepost_shipping_method:pickup']];
check('token integrity',llra_unpack($_POST['llra_locality'])===$a);
check('tampered token rejected',llra_unpack($_POST['llra_locality'].'x')===null);
check('R3 original amount restored precisely',is_array(llra_quote($rate,$pkg,$_POST)));
llra_rates([$rate],$pkg);check('matching quote confirmed',is_array($rate->meta['_llra_confirmed']));
check('fresh server quote passes',ll_delivery_r2_verify_checkout($_POST));
$old=$_POST;$_POST['billing_state']='Другой регион';check('forged region rejected',!ll_delivery_r2_verify_checkout($_POST));$_POST=$old;
$oldrow=$wpdb->row;$wpdb->row['address_region']='Другой регион';check('wrong-region point rejected',!ll_delivery_r2_verify_checkout($_POST));$wpdb->row=$oldrow;
$wc->cart->lines['key']['quantity']=2;check('changed basket rejected',!ll_delivery_r2_verify_checkout($_POST));$wc->cart->lines['key']['quantity']=1;
$oldproof=$rate->meta['_llra_confirmed'];$rate->meta['_llra_confirmed']['expires']=time()-1;check('expired confirmation rejected',!ll_delivery_r2_verify_checkout($_POST));$rate->meta['_llra_confirmed']=$oldproof;
$rate->cost=0;check('unconfirmed zero rejected',!ll_delivery_r2_verify_checkout($_POST));$rate->cost=250;
$wc->ship->packages=[$pkg,$pkg];check('multi-package scenario rejected',!ll_delivery_r2_verify_checkout($_POST));$wc->ship->packages=[$pkg];
$wpdb->row['date_sync']=date('Y-m-d H:i:s',time()-8*86400);check('stale point rejected',!ll_delivery_r2_verify_checkout($_POST));$wpdb->row=$oldrow;
$_POST['llra_locality']='invalid';llra_rates([$rate],$pkg);check('invalid locality pending not free',$rate->cost===0&&$rate->meta['_lldfix_quote']===false&&$rate->meta['_llra_confirmed']===false);
echo "TOTAL $n PASS\n";
