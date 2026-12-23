<?php
// Offline production delta, temporary fake root only.
if(PHP_SAPI!=='cli'||$argc!==3||!is_file($argv[1].'/isolated'))exit(64);
define('ABSPATH',$argv[1].'/www/loraleya.ru/');
$base=$argv[1].'/lora-5post-production';
$wpdb=(object)['prefix'=>'shop42_','base_prefix'=>'shop42_','options'=>'shop42_options'];
function home_url(){return 'https://loraleya.ru';}
function site_url(){return home_url();}
function is_multisite(){return false;}
function wp_get_environment_type(){return 'production';}
function add_action($name,$cb,$priority=10){$GLOBALS['calls'][$name][$priority][]=$cb;}
function add_filter(...$a){add_action(...$a);}
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
class WP_Error{function __construct(...$a){}}
function current_time(){return '2026-12-23 12:00:00';}
class WC_Order{
    static $saved=[];private $meta=[];
    function __construct(private $id){}
    function get_id(){return $this->id;}
    function get_meta($key){return $this->meta[$key]??'';}
    function read_meta_data($force){$this->meta=self::$saved;}
    function update_meta_data($key,$v){$this->meta[$key]=$v;}
    function save_meta_data(){self::$saved=$this->meta;}
}
$p=json_decode(file_get_contents($base.'/profile.example.json'),true);
$p['prefix']=$argv[2]==='mismatch'?'other_':'shop42_';$p['root']=rtrim(ABSPATH,'/');
function profile(){global $base,$p;file_put_contents($base.'/profile.json',json_encode($p));}
profile();
if($argv[2]==='hold')touch($base.'/HOLD');
if($argv[2]==='damage')file_put_contents($base.'/release/migration.php','x',FILE_APPEND);
$mu=ABSPATH.'wp-content/mu-plugins/';
if($argv[2]!=='fallback')require $mu.'00-lora-5post-guard.php';
if($argv[2]!=='absent')require $mu.'00-lora-5post-production.php';
function WC(){return (object)['session'=>new class{function get($key,$default){return $GLOBALS['chosen']??[];}}];}
foreach(['woocommerce_store_api_checkout_update_order_from_request','woocommerce_store_api_checkout_order_processed'] as $name){
    $guards=$calls[$name][PHP_INT_MIN]??[];
    check($guards===['llp_store_api_guard'],'independent Store API hooks');
    foreach(['shipping','session','meta','other'] as $case){
        $chosen=[$case==='session'?'fivepost_shipping_method:pickup':'other:1'];
        $order=new class($case){
            function __construct(private $case){}
            function get_items($type){return [$this];}
            function get_method_id(){return $this->case==='shipping'?'fivepost_shipping_method':'other';}
            function get_meta($key){return $this->case==='meta'?'fivepost':'';}
        };
        $denied=false;
        try{$guards[0]($order);}catch(RuntimeException $e){$denied=true;}
        check($denied===($case!=='other'),'Store API '.$case);
    }
}
if($argv[2]==='absent'||$argv[2]==='fallback'){echo "PASS $argv[2]\n";exit;}
check(isset($calls['wp_ajax_five_post_send_order'][PHP_INT_MIN]),'guard');
check(!llp_enabled('dispatch'),'default');
if($argv[2]!=='normal'){check(!defined('LLP_READY'),'scope');echo "PASS $argv[2]\n";exit;}
check(defined('LLP_READY')&&class_exists('Lls1ShipmentReservation')&&function_exists('lls1_yk_wp_receipt'),'dependencies');
check(in_array('lls1_dispatch_http_hold',$calls['pre_http_request'][PHP_INT_MAX]),'wire');
$p['sales']=$p['dispatch']=true;profile();
check(!llp_can_send(43),'empty pilot');
$p['pilot_order']=43;profile();
check(llp_can_send(43)&&!llp_can_send(44),'pilot');
check(lls1_dispatch_http_hold(false,['method'=>'POST'],'https://api-omni.x5.ru/api/v3/orders') instanceof WP_Error,'unclaimed');
require $base.'/release/migration.php';
$c=['DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>50,'ENGINE'=>'InnoDB','CHARACTER_SET_NAME'=>'utf8mb4','COLLATION_NAME'=>'utf8mb4_unicode_ci','COLUMN_KEY'=>'','IS_NULLABLE'=>'YES','EXTRA'=>'','COLUMN_COMMENT'=>'','COLUMN_DEFAULT'=>null];
foreach(['shop42_fivepost_pickup_points','shop42_llsd_candidate'] as $table){
    check(str_contains(llp_city_sql($table,$c),'VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL'),'widen');
    foreach([255,512] as $len)check(llp_city_sql($table,['CHARACTER_MAXIMUM_LENGTH'=>$len]+$c)===null,'no shrink');
    foreach([['COLUMN_KEY'=>'MUL'],['IS_NULLABLE'=>'NO'],['ENGINE'=>'MyISAM']] as $bad){
        try{llp_city_sql($table,$bad+$c);throw new RuntimeException('unsafe');}catch(DomainException $e){}
    }
}
$item=['created'=>true,'orderId'=>'remote','senderOrderId'=>'s43','cargoes'=>[['cargoId'=>'cid','barcode'=>'bar','senderCargoId'=>'s43']]];
$response=['response'=>['code'=>202],'body'=>json_encode([$item])];
check(llp_save_ids(43,'wrong',$response)===[]&&!WC_Order::$saved,'mismatch');
check(lls1_a4_saved_ids($item,'s43',llp_save_ids(43,'s43',$response))&&count(WC_Order::$saved)===5,'save');
check(llp_save_ids(43,'s43',$response)===[],'overwrite');
touch($base.'/HOLD');check(!llp_can_send(43),'stop');
echo "PASS normal\n";
