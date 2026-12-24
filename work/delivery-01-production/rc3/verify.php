<?php
// Synthetic records only. Use both actual RC2/RC3 modules, not a second price algorithm.
if(PHP_SAPI!=='cli'||$argc!==3)exit(64);
const LLP_BOUND=true,ARRAY_A=1,PVZ='b81751cb-2fed-48cc-a832-81f127be1001',CITY='0c5b2444-70a0-4932-980c-b4dc0d3f02b5';
function ok($test,$why){if(!$test)throw new RuntimeException($why);}
function add_action(...$a){$GLOBALS['hooks'][$a[0]][]=$a[1];}
function has_action($tag,$fn){return ['llodg_before_save'=>PHP_INT_MAX,'loraleya_checkout_create_order'=>20][$fn]??false;}
function remove_filter($tag,$fn,$n){return $fn==='loraleya_checkout_available_gateways'&&$n===100;}
function add_filter(...$a){if($a[0]==='woocommerce_shipping_chosen_method')$GLOBALS['preserve']=$a[1];}
function has_filter($name,$callback){return ['loraleya_checkout_available_gateways'=>100,'lldfix_rates'=>120,'llra_rates'=>121][$callback]??false;}
function wp_json_encode($v){return json_encode($v,JSON_THROW_ON_ERROR);}
function wp_hash($v){return hash_hmac('sha256',$v,'fixture');}
require __DIR__.'/woo.inc';
function lls1_pvz_is_excluded($id){return false;}

function loraleya_checkout_delivery_rates($rates,$package){return $rates;}
class WC_Product{
    function is_type($t){return in_array('variation',$t,true);}
    function needs_shipping(){return true;}
    function is_purchasable(){return true;}
    function get_stock_status(){return 'instock';}
    function is_on_backorder($q){return false;}
    function has_enough_stock($q){return true;}
    function get_meta($k){return '';}
    function get_id(){return 1;}
    function get_weight(){return '1';}
    function get_length(){return '10';}
    function get_width(){return '10';}
    function get_height(){return '10';}
}
class Fivepost_Shipping_Method{
    static function sign_search_params($p){unset($p['sig']);return wp_hash(serialize($p));}
}

$wpdb=new class{
    public $base_prefix='fixture_',$last_error='',$rows=[],$point=[];
    function prepare($sql,$v){return $sql;}
    function esc_like($s){return $s;}
    function get_results($sql,$format){return str_contains($sql,'DISTINCT')?array_values(array_filter($this->rows,fn($v)=>str_starts_with($v['address_city'],'Мос'))):[$this->point];}
    function get_row($sql){return (object)$this->point;}
};
$root=$argv[1].'/private/release/delivery-01-single-scan';
$rc3=$argv[2]==='rc3';
require $root.'/single-scan-vendor.php';
require $root.'/lora-delivery-checkout-fix-r3.php';
require $root.'/lora-delivery-locality-adapter.php';
require $root.'/lora-delivery-order-guard.php';
// Only the SQL-backed context factory is doubled. Load exact filters from each extracted package.
$src=file_get_contents($root.'/single-scan-checkout.php');
$pos=strpos($src,'function lls1_checkout_packages(');
ok($pos!==false,'checkout filters');
file_put_contents($argv[1].'/filters.php',"<?php\n".substr($src,$pos));
require $argv[1].'/filters.php';
date_default_timezone_set('UTC');
$a=['address_city'=>'Москва г','address_region'=>'Москва','address_city_type'=>'г','address_region_type'=>'город','locality_fias_code'=>CITY];
$b=['address_region'=>'Москва город']+$a;
$c=['address_city_type'=>'','address_region_type'=>'']+$b;
$otherTown=['address_city'=>'Сосенкое п']+$b;
$wpdb->rows=[$a,$b,$c,$otherTown];
$rate=['zone'=>'1','rateType'=>'HUB Moscow','rateCurrency'=>'RUB','rateValue'=>101.1,'rateExtraValue'=>10.1,'rateValueWithVat'=>123.45,'rateExtraValueWithVat'=>12.3,'vat'=>22];
$point=$b+['id'=>PVZ,'is_active'=>1,'ext_status'=>'ACTIVE','full_address'=>'Москва, Арбат, 24','date_sync'=>gmdate('Y-m-d H:i:s'),
    'max_weight'=>15000000,'max_cell_length'=>500,'max_cell_width'=>500,'max_cell_height'=>500,'work_hours'=>'[]',
    'latitude'=>'55.7501','longitude'=>'37.65','return_allowed'=>1,'cash_allowed'=>0,'card_allowed'=>1,'loyalty_allowed'=>0,
    'gabs_hash'=>0,'delivery_sl'=>1,'rates'=>json_encode([$rate])]+array_fill_keys(lls1_vendor_columns(),'');
$wpdb->point=$point;
function digest($p){return llsd_fingerprint(lls1_index([lls1_vendor_projection($p)]));}
function legacy($v){return hash('sha256',json_encode(llsd_canonical($v),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION));}
ini_set('serialize_precision','-1');
$published=legacy([PVZ=>legacy(lls1_vendor_projection($point))]);
ok(digest($point)===$published,'publication baseline');
$contents=[['product_id'=>1,'data'=>new WC_Product(),'quantity'=>1]];
function quote($locality,$state='Москва',$city='Москва'){
    global $contents,$rate,$context,$pkg,$shipping,$rc3;
    $_GET=['wc-ajax'=>'update_order_review'];
    $form=['llra_review_epoch'=>'review-1','shipping_method'=>[METHOD],'billing_city'=>$city,'billing_state'=>$state,'llra_locality'=>llra_token($locality),'fivepost_point_id'=>PVZ,'fivepost_point_zone'=>'1'];
    $_POST=['post_data'=>http_build_query($form),'shipping_method'=>[METHOD]];
    $d=['city'=>$city,'state'=>$state,'country'=>'RU','postcode'=>''];
    $p=['destination'=>$d,'contents'=>$contents,'lls1_context'=>['deadline'=>time()+1800,'generation'=>hash('sha256','gen'),'mode'=>'NORMAL']];
    $context=$p['lls1_context'];
    $search=$d+['total_weight'=>1000,'dimensions'=>['W'=>100,'H'=>100,'L'=>100]];
    $search['sig']=Fivepost_Shipping_Method::sign_search_params($search);
    $native=new WC_Shipping_Rate(METHOD,'5Post',123.45,[],'fivepost_shipping_method');
    $native->add_meta_data('points',1);
    $native->add_meta_data('rates',[1=>(object)($rate+['delivery_price'=>123.45])]);
    $native->add_meta_data('search_params',base64_encode(json_encode($search)));
    $rates=llra_rates(lldfix_rates([METHOD=>$native],$p),$p);
    $raw=$rates[METHOD]->get_meta_data()['_llra_confirmed']??null;
    $after=lls1_checkout_rates($rates,$p);
    $r=$after[METHOD];
    $q=$r->get_meta_data()['_llra_confirmed']??null;
    if(!$rc3&&$raw){
        ok(is_string($raw['expires'])&&is_string($raw['lls1_context']['deadline'])&&!$q,'RC2 WC 11.4.1 lost quote');
        $GLOBALS['lost']=true;
    }
    if(!$q)return null;
    $pkg=$p+['rates'=>$after];$shipping=$r->get_cost();
    ok($q['id']===PVZ&&$q['carrier']==='123.45'&&(float)$q['customer']===$shipping,'bound quote');
    ok(lls1_checkout_generation_ok($form)&&llodg_verify($form),'review verified');
    $fragment=llra_review_fragment([])['#llra-review-receipt'];
    ok(str_contains($fragment,'data-llra-price="'.(int)$shipping.'"')&&str_contains($fragment,'data-llra-confirmed="1"')&&str_contains($fragment,'data-llra-epoch="review-1"'),'receipt without optional UI');
    $_POST=$form;$_GET=['wc-ajax'=>'checkout'];
    ok(llodg_verify($form),'final verification');
    return $shipping;
}
$proof=true;
$r=llr2loc_lookup('Москва');
if(!$rc3){
    ok($r['status']==='AMBIGUOUS'&&quote($a)===null&&quote($b,'Москва город')===null&&!empty($GLOBALS['lost']),'RC2 tuple mismatch');
    ini_set('serialize_precision','17');
    $proof=digest($point)===$published;
    ok(!$proof&&quote($b,'Москва город')===null,'RC2 precision mismatch');
    echo "RC2 reproduced: Moscow aliases, WC deadline string loses valid quote at 122, precision mismatch\n";
    exit;
}
require __DIR__.'/theme-test.inc';
llra_theme_bridge();
ok(in_array('llra_online_order',$hooks['woocommerce_checkout_create_order'],true),'theme bridge registration');
foreach(['17','-1','14'] as $precision){
    ini_set('serialize_precision',$precision);
    $proof=digest($point)===$published;
    ok($proof&&ini_get('serialize_precision')===$precision,'stable proof + restore');
    try{llsd_fingerprint(["\xff",1.3]);throw new RuntimeException('JSON error ignored');}catch(JsonException $e){}
    ok(ini_get('serialize_precision')===$precision,'restore after exception');
    ok($r['status']==='UNIQUE'&&count($r['matches'])===1&&count(llr2loc_lookup('Мос')['suggestions'])===1,'one suggestion');
    ok(quote($r['matches'][0])===0.0&&quote($b,'Москва город')===0.0,'Moscow');
    ok(!llr2loc_same($otherTown,$a)&&llr2loc_same($c,$b),'actual locality groups');
    check_theme();
    $method=$pkg['rates'][METHOD];
    $choices=['ll_cdek'=>new WC_Shipping_Rate('ll_cdek','СДЭК',0,[],'ll_cdek'),METHOD=>$method];
    $_GET=['wc-ajax'=>'update_order_review'];
    ok(wc_get_default_shipping_method_for_package(0,['rates'=>$choices],METHOD)===METHOD,'method reset');
    ok(wc_get_default_shipping_method_for_package(0,['rates'=>['ll_cdek'=>$choices['ll_cdek']]],METHOD)==='ll_cdek','missing rate');
    $_POST['shipping_method']=['ll_cdek'];
    ok(wc_get_default_shipping_method_for_package(0,['rates'=>$choices],METHOD)==='ll_cdek','manual change');
    $_POST['shipping_method']=[METHOD];
    $_POST['fivepost_point_zone']='2';ok(!llodg_verify($_POST),'zone change');$_POST['fivepost_point_zone']='1';
    $contents[0]['quantity']=2;ok(!llodg_verify($_POST),'cart change');$contents[0]['quantity']=1;
    $raw=$method->get_meta_data()['_llra_confirmed'];
    foreach(['expires'=>'0','deadline'=>'12abc','carrier'=>'123.4501','customer'=>'250','basket'=>'bad'] as $k=>$v){
        $method->add_meta_data('_llra_confirmed',[$k=>$v]+$raw);
        ok(!llodg_verify($_POST),'accepted altered '.$k);
    }
    $method->add_meta_data('_llra_confirmed',$raw);
    ok(llodg_verify($_POST),'roundtrip');
    $wpdb->point=$a+array_diff_key($point,$a);
    ok(quote($b)===0.0,'reverse');
    $wpdb->point=$point;
}
foreach(['locality_fias_code'=>'70bd93eb-b51a-47b6-a000-000000000002','address_region'=>'Московская область','address_city_type'=>'село'] as $key=>$v){
    $other=[$key=>$v,'address_city'=>'Москва']+$a;
    ok(llr2loc_resolve([$a,$other],'Москва')['status']==='AMBIGUOUS'&&quote($other)===null,'foreign '.$key);
}
ok(!llr2loc_same(['locality_fias_code'=>'']+$a,['locality_fias_code'=>'']+$b),'missing FIAS');
ok(llr2loc_resolve([$a,$b],'Москва',true)['status']==='REFINE','truncated');
$wpdb->point['rates']=json_encode([['rateValueWithVat'=>123.46]+$rate]);
ok(digest($wpdb->point)!==$published&&quote($a)===null,'tariff mismatch');
$wpdb->point=['address_city'=>'Химки','address_region'=>'Московская область','locality_fias_code'=>'70bd93eb-b51a-47b6-a000-000000000004']+$point;
ok(quote($wpdb->point,'Московская область','Химки')===0.0,'Moscow region');
$wpdb->point=['address_city'=>'Тула','address_region'=>'Тульская область','locality_fias_code'=>'70bd93eb-b51a-47b6-a000-000000000003']+$point;
ok(quote($wpdb->point,'Тульская область','Тула')===250.0,'regional quote');
check_theme();
echo "RC3 PASS theme filter, verified order metadata, post-save gateway, WC 11.4.1 actual rate, review and final guard, selection, zone and basket, precision 17/-1/14, restored INI, Moscow and MO 0, region 250, mismatch refused\n";
