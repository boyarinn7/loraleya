<?php
if(PHP_SAPI!=='cli')exit(1);
function check($ok){if(!$ok)throw new RuntimeException('check failed at '.debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['line']);}
function add_action($tag,$fn,$n=10){$GLOBALS['hooks'][$tag][$n][]=$fn;}
function add_filter(...$a){add_action(...$a);}
function go($tag,$v=null){
    $all=$GLOBALS['hooks'][$tag];ksort($all);
    foreach($all as $list)foreach($list as $fn)$v=$fn($v);
    return $v;
}
class WC_Shipping_Rate{
    function __construct(public $id){}
    function get_method_id(){return $this->id;}
    function get_meta_data(){return [];}
}
function llra_request(){return $_POST;}
function llra_active(){return true;}
function llp_config(){return ['sales'=>true];}
function llp_enabled($key){return $GLOBALS['mode']!=='off';}
function llp_scope(){return true;}
function lls1_wp_scope(){return true;}
function lls1_wp_db(){
    throw new DomainException(match($GLOBALS['mode']){
        'busy'=>'DIRECTORY_BUSY','integrity'=>'LIVE_PROOF_MISMATCH',default=>'PRIVATE_TEXT'});
}
function WC(){return (object)['session'=>new class{function get($key,$default){return ['ll_cdek:manager'];}}];}
function part($path,$start,$end){
    $s=file_get_contents($path);$a=strpos($s,$start);$b=strpos($s,$end,$a);
    check($a!==false&&$b>$a);
    eval(substr($s,$a,$b-$a));
}
[$self,$dir,$mode]=$argv;
define('LLP_PRIVATE',$dir);
define('LLP_PREFIX','test_');
define('LLP_READY',true);
$_SERVER['REQUEST_METHOD']='POST';
$_GET=['wc-ajax'=>$mode==='other'?'checkout':'update_order_review'];
$_POST=['shipping_method'=>['fivepost_shipping_method:pickup'],'billing_address_1'=>'SECRET','fivepost_point_id'=>'PRIVATE_TEXT'];
http_response_code(200);
part($dir.'/mu-plugins/00-lora-5post-production.php','// Temporary RC3','if(!function_exists(');
part($dir.'/private/release/delivery-01-single-scan/single-scan-checkout.php','function lls1_checkout_model','function lls1_checkout_packages');
$traced=in_array($mode,['busy','integrity','unknown','off','manual'],true);
check(isset($GLOBALS['llp_diag'])===$traced);
if($traced)go('wp_loaded');
$c=new WC_Shipping_Rate('ll_cdek');
$rates=['ll_cdek:manager'=>$c];
if($mode!=='manual')$rates['fivepost_shipping_method:pickup']=new WC_Shipping_Rate('fivepost_shipping_method');
check(go('woocommerce_package_rates',$rates)===['ll_cdek:manager'=>$c]);
if($traced){
    check(go('woocommerce_update_order_review_fragments',['x'=>'SECRET'])===['x'=>'SECRET']);
    llp_diag_failure('late',new DomainException('DIRECTORY_BUSY'));
}
