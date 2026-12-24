<?php
// Synthetic records only. Use both actual RC2/RC3 modules, not a second price algorithm.
if(PHP_SAPI!=='cli'||$argc!==3)exit(64);
const LLP_BOUND=true,ARRAY_A=1,PVZ='b81751cb-2fed-48cc-a832-81f127be1001',CITY='70bd93eb-b51a-47b6-a000-000000000001';
function ok($test,$why){if(!$test)throw new RuntimeException($why);}
function add_action(...$a){}
function add_filter(...$a){}
function has_filter($name,$callback){return $callback==='lldfix_rates'?120:false;}
function wp_json_encode($v){return json_encode($v,JSON_THROW_ON_ERROR);}
function wp_hash($v){return hash_hmac('sha256',$v,'fixture');}
function wp_unslash($v){return $v;}
function lls1_pvz_is_excluded($id){return false;}
function lls1_checkout_package_context($p){return $GLOBALS['proof']?$p['lls1_context']:null;}
function loraleya_checkout_delivery_rates($rates,$package){return $rates;}
class WC_Product{
    function get_id(){return 1;}
    function get_weight(){return '1';}
    function get_length(){return '10';}
    function get_width(){return '10';}
    function get_height(){return '10';}
}
class WC_Shipping_Rate{
    public $cost=123.45,$meta=[];
    function get_method_id(){return 'fivepost_shipping_method';}
    function get_meta_data(){return $this->meta;}
    function get_cost(){return $this->cost;}
    function set_cost($v){$this->cost=$v;}
    function set_taxes($t){}
    function get_taxes(){return [];}
    function add_meta_data($k,$v){$this->meta[$k]=$v;}
}
class Fivepost_Shipping_Method{
    static function sign_search_params($p){unset($p['sig']);return wp_hash(serialize($p));}
}
function WC(){return (object)['cart'=>new class{function get_cart(){return $GLOBALS['contents'];}}];}
$wpdb=new class{
    public $base_prefix='fixture_',$last_error='',$rows=[],$point=[];
    function prepare($sql,$v){return $sql;}
    function esc_like($s){return $s;}
    function get_results($sql,$format){return str_contains($sql,'DISTINCT')?$this->rows:[$this->point];}
    function get_row($sql){return (object)$this->point;}
};
$root=$argv[1].'/private/release/delivery-01-single-scan';
$rc3=$argv[2]==='rc3';
require $root.'/single-scan-vendor.php';
require $root.'/lora-delivery-checkout-fix-r3.php';
require $root.'/lora-delivery-locality-adapter.php';
date_default_timezone_set('UTC');
$a=['address_city'=>'Москва','address_region'=>'Москва','address_city_type'=>'г','address_region_type'=>'г','locality_fias_code'=>CITY];
$b=['address_city'=>'Москва город','address_region'=>'Москва город','address_city_type'=>'город','address_region_type'=>'город','locality_fias_code'=>CITY];
$wpdb->rows=[$a,$b];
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
    global $contents,$rate;
    $_POST=['billing_city'=>$city,'billing_state'=>$state,'llra_locality'=>llra_token($locality),'fivepost_point_id'=>PVZ,'fivepost_point_zone'=>'1'];
    $d=['city'=>$city,'state'=>$state,'country'=>'RU','postcode'=>''];
    $p=['destination'=>$d,'contents'=>$contents,'lls1_context'=>['deadline'=>time()+1800,'generation'=>hash('sha256','gen'),'mode'=>'NORMAL']];
    $search=$d+['total_weight'=>1000,'dimensions'=>['W'=>100,'H'=>100,'L'=>100]];
    $search['sig']=Fivepost_Shipping_Method::sign_search_params($search);
    $native=new WC_Shipping_Rate();
    $native->meta=['points'=>1,'rates'=>[1=>$rate+['delivery_price'=>123.45]],'search_params'=>base64_encode(json_encode($search))];
    $r=llra_rates(lldfix_rates([$native],$p),$p)[0];
    $q=$r->meta['_llra_confirmed']??false;
    if(!$q)return null;
    ok($q['id']===PVZ&&$q['carrier']===123.45&&$q['customer']===$r->cost,'bound quote');
    return $q['customer'];
}
$proof=true;
$r=llr2loc_lookup('Москва');
if(!$rc3){
    ok($r['status']==='AMBIGUOUS'&&quote($a)===null&&quote($b,'Москва город')===0.0,'RC2 tuple mismatch');
    ini_set('serialize_precision','17');
    $proof=digest($point)===$published;
    ok(!$proof&&quote($b,'Москва город')===null,'RC2 precision mismatch');
    echo "RC2 reproduced: ambiguous, cross-alias rejection, precision-dependent digest\n";
    exit;
}
foreach(['17','-1','14'] as $precision){
    ini_set('serialize_precision',$precision);
    $proof=digest($point)===$published;
    ok($proof&&ini_get('serialize_precision')===$precision,'stable proof + restore');
    try{llsd_fingerprint(["\xff",1.3]);throw new RuntimeException('JSON error ignored');}catch(JsonException $e){}
    ok(ini_get('serialize_precision')===$precision,'restore after exception');
    ok($r['status']==='UNIQUE'&&count($r['matches'])===1&&count(llr2loc_lookup('Мос')['suggestions'])===1,'one suggestion');
    ok(quote($r['matches'][0])===0.0&&quote($b,'Москва город')===0.0,'Moscow');
    $wpdb->point=$a+array_diff_key($point,$a);
    ok(quote($b)===0.0,'reverse');
    $wpdb->point=$point;
}
foreach(['locality_fias_code'=>'70bd93eb-b51a-47b6-a000-000000000002','address_region'=>'Московская область','address_city_type'=>'село'] as $key=>$v){
    $other=[$key=>$v]+$a;
    ok(llr2loc_resolve([$a,$other],'Москва')['status']==='AMBIGUOUS'&&quote($other)===null,'foreign '.$key);
}
ok(!llr2loc_same(['locality_fias_code'=>'']+$a,['locality_fias_code'=>'']+$b),'missing FIAS');
ok(llr2loc_resolve([$a,$b],'Москва',true)['status']==='REFINE','truncated');
$wpdb->point['rates']=json_encode([['rateValueWithVat'=>123.46]+$rate]);
ok(digest($wpdb->point)!==$published&&quote($a)===null,'tariff mismatch');
$wpdb->point=['address_city'=>'Тула','address_region'=>'Тульская область','locality_fias_code'=>'70bd93eb-b51a-47b6-a000-000000000003']+$point;
ok(quote($wpdb->point,'Тульская область','Тула')===250.0,'regional quote');
echo "RC3 PASS precision 17/-1/14, restored INI, Moscow 0, region 250, mismatch refused\n";
