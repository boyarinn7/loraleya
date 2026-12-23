<?php
// One offline checkout-to-AJAX scenario against extracted RC2 modules. PHP -n, no mysqli or HTTP.
if(PHP_SAPI!=='cli'||defined('ABSPATH')||extension_loaded('mysqli')||extension_loaded('curl'))exit(64);
define('ABSPATH',__DIR__.'/fixture/');
const LLP_BOUND=true, LLP_PREFIX='demo_',ARRAY_A='ARRAY_A',YOOKASSA_VERSION='2.18.0',A4_TX='2a173000-000f-4000-8000-012345678901',A4_SHOP='10101';
const POINT='00112233-0000-4000-8000-000000000001',WH='00112233-0000-4000-8000-000000000002',SENDER='12340000004201';
const CONTACT=['first_name'=>'Fixture','last_name'=>'Buyer','phone'=>'+79000000000','email'=>'buyer@example.invalid'];
const ROUTE='https://api-omni.x5.ru/api/v3/orders',MYSQLI_ASSOC=1;
date_default_timezone_set('UTC');
function must($v,$msg){if(!$v)throw new RuntimeException($msg);}
function outside($name){
    must(!mysqli::$held&&!mysqli::$transactions,'SQL still locked at '.$name);
    $GLOBALS['events'][]=$name;
}
class mysqli {
    static $held=false,$transactions=0,$rows=[],$proofs=0;
    public $affected_rows=1;
    function close(){return true;}
    function query($q){return true;}
    function begin_transaction(){++self::$transactions;return true;}
    function commit(){--self::$transactions;return true;}
    function rollback(){--self::$transactions;return true;}
    function execute_query($sql,$a=[]){
        $r=[];
        if(str_starts_with($sql,'SELECT IS_USED_LOCK'))$r=[[(int)self::$held]];
        elseif(str_contains($sql,'information_schema.TABLES'))$r=[['ENGINE'=>'InnoDB']];
        elseif(str_contains($sql,'STATISTICS'))$r=[['INDEX_NAME'=>'option_name']];
        elseif(str_contains($sql,'TRIGGERS'))$r=[[0]];
        elseif(str_starts_with($sql,'SELECT option_value')){
            if(isset(self::$rows[$a[0]]))$r=[['option_value'=>self::$rows[$a[0]],'autoload'=>'no']];
        }elseif(str_starts_with($sql,'INSERT')){
            must(self::$held&&self::$transactions===2&&!isset(self::$rows[$a[0]]),'unsafe reserve');
            self::$rows[$a[0]]=$a[1];
        }elseif(str_starts_with($sql,'UPDATE')){
            must(self::$rows[$a[1]]===$a[2],'CAS');self::$rows[$a[1]]=$a[0];
        }elseif(!str_starts_with($sql,'SET TRANSACTION'))throw new LogicException($sql);
        return new class($r){
            public $num_rows;
            function __construct(private $r){$this->num_rows=count($r);}
            function fetch_row(){return $this->r[0];}
            function fetch_all($mode){return $this->r;}
        };
    }
}
function lls1_wp_get_lock($db,$name){must(!mysqli::$held,'overlap');mysqli::$held=true;}
function lls1_wp_release($db,$name){must(mysqli::$held,'lost mutex');mysqli::$held=false;}
function lls1_wp_db(){return new mysqli();}
function lls1_wp_publication_lock(){return 'pub';}
function lls1_wp_old_stopped($db){}
function lls1_wp_settings(){return ['binding'=>hash('sha256','source')];}
function lls1_vendor_columns(){return [];}
class Lls1AtomicPublisher {
    function lockLiveProof($p,$fn){must(mysqli::$held&&mysqli::$transactions===1,'unlocked proof');++mysqli::$proofs;}
}
function lls1_wp_policy_for_source($s,$now,$source){must($source===$s['published']['source'],'source');return lls1_policy($s,$now);}
function llp_config(){return ['pilot_order'=>4201];}
function llp_enabled($key){return in_array($key,['sales','dispatch'],true);}
function llp_scope(){return true;}
function lls1_wp_scope(){return true;}
function wp_get_environment_type(){return 'production';}
function home_url($path){return 'https://loraleya.ru'.$path;}
function site_url($path){return home_url($path);}
function get_option($key,$fallback=''){return $key==='yookassa_shop_id'?A4_SHOP:$fallback;}
function wp_unslash($x){return $x;}
function current_user_can($cap,...$args){return $cap==='manage_woocommerce'||($cap==='edit_shop_order'&&$args===[4201]);}
function check_ajax_referer($action,$key,$die){return $action==='fivepost_admin'&&$_POST[$key]==='fixture';}
function doing_action($name){return $name==='wp_ajax_five_post_send_order';}
function add_action($name,$cb,$priority=10){$GLOBALS['hooks'][$name][$priority]=$cb;}
function add_filter(...$a){add_action(...$a);}
function has_action($name,$cb){return $cb==='llodg_before_save'?PHP_INT_MAX:false;}
function has_filter($name,$cb){return $cb==='llra_rates'?121:false;}
function llodg_before_save(){}
function ll_delivery_r2_verify_checkout(){}
function llra_active(){return true;}
function llra_match_address(...$a){return true;}
function llr2loc_point($id,$tuple){return ['full_address'=>'Office'];}
function lldfix_region_free($row){return false;}
class Fivepost_Shipping_Method {
    function get_option($k){return ['partner_number'=>'1234','sender_brand'=>'Fixture','unclaimed_orders'=>'mode1'][$k];}
}
class WC_Tax {static function get_base_tax_rates($c){return [['rate'=>20]];}}
class Item {
    function __construct(private $kind){}
    function get_method_id(){return 'fivepost_shipping_method';}
    function get_data(){return ['kind'=>$this->kind];}
    function get_meta_data(){return [];}
    function get_total(){return $this->kind==='shipping'?'250.00':'2500.50';}
    function get_total_tax(){return '0.00';}
    function get_product(){return $this;}
    function get_tax_class(){return '';}
    function get_quantity(){return 2;}
    function get_name(){return 'Textile';}
    function get_sku(){return 'S1';}
    function get_price(){return '1250.25';}
}
class WC_Order {
    static $saved=[],$saves=0;
    private $data=[];
    function __construct(private $id){}
    function get_id(){return $this->id;}
    function read_meta_data($force){$this->data=self::$saved;}
    function update_meta_data($k,$v){$this->data[$k]=$v;}
    function save_meta_data(){self::$saved=$this->data;++self::$saves;}
    function get_meta($k){
        $g=hash('sha256','generation');
        return $this->data[$k]??match($k){
            '_ll_delivery_service'=>'fivepost','_ll_delivery_rate_id'=>'fivepost_shipping_method:pickup',
            '_fivepost_point_id','_ll_fivepost_point_id'=>POINT,'_fivepost_point_zone','_ll_fivepost_point_zone'=>'1',
            '_lls1_order_generation'=>$g,'_ll_verified_delivery_quote'=>['id'=>POINT,'zone'=>'1','lls1_context'=>['generation'=>$g],
                'basket'=>$g,'carrier'=>150,'customer'=>250],default=>''};
    }
    function get_items($t){return in_array($t,['line_item','shipping'])?[new Item($t)]:[];}
    function get_address($type){return CONTACT;}
    function get_date_created(){return new DateTimeImmutable();}
    function __call($m,$args){
        return match($m){
            'get_total'=>'2750.50','get_shipping_total'=>'250.00','get_shipping_tax','get_total_tax','get_total_refunded'=>'0.00',
            'get_payment_method'=>'yookassa_epl','get_order_number'=>'4201','get_currency'=>'RUB','get_status'=>'processing',
            'get_date_paid','is_paid'=>true,'get_transaction_id'=>A4_TX,'get_billing_state','get_billing_city'=>'City',
            'get_billing_address_1'=>'Office',default=>CONTACT[substr($m,12)]};
    }
}
$wpdb=new class {
    public $prefix=LLP_PREFIX,$last_error='';
    function get_var($sql){
        if(str_contains($sql,'excluded'))return null;
        static $now=null;$now??=time();
        $s=lls1_empty_state();$s['published']=['generation'=>hash('sha256','generation'),'digest'=>hash('sha256','rows'),
            'source'=>hash('sha256','source'),'integrity'=>true,'verified_at'=>$now,'count'=>1];
        return json_encode($s);
    }
    function prepare($sql,$v){return $sql;}
    function get_results($sql,$mode){
        if(str_contains($sql,'demo_yookassa_payment'))return [['order_id'=>'4201','payment_id'=>A4_TX]];
        if(str_contains($sql,'demo_fivepost_warehouses'))return [['partner_location_id'=>WH]];
        must(str_contains($sql,'demo_fivepost_pickup_points'),'unexpected SQL');
        return [['id'=>POINT,'is_active'=>1,'ext_status'=>'ACTIVE','max_weight'=>15000000,'max_cell_length'=>500,
            'max_cell_width'=>500,'max_cell_height'=>500,'rates'=>json_encode([['zone'=>1,'rateType'=>'HUB Moscow',
            'rateCurrency'=>'RUB','vat'=>22,'rateValueWithVat'=>1,'rateExtraValueWithVat'=>1]])]];
    }
};
class WC_Payment_Gateway {public $enabled='yes';}
function WC(){return new class{
    function payment_gateways(){return new class{
        function payment_gateways(){return [$GLOBALS['gateway']->id=>$GLOBALS['gateway']];}
    };}
};}
class WP_Error{}
function wp_send_json($v){$GLOBALS['reply']=$v;throw new LogicException('AJAX_END');}
function wp_remote_request($url,$wire){
    outside('POST');
    must($url===ROUTE&&$wire['body']===$GLOBALS['payload']&&$wire['redirection']===0&&$wire['sslverify']===true,'wire');
    must(json_decode(mysqli::$rows['lls1_ship_order_4201'],true)['state']==='RESERVED'&&count(mysqli::$rows)===2,'before POST');
    $filter=$GLOBALS['hooks']['pre_http_request'][PHP_INT_MAX];
    must($filter(false,$wire,$url)===false,'ticket');
    must($filter(false,$wire,$url) instanceof WP_Error,'second ticket');
    return ['response'=>['code'=>202],'body'=>json_encode([['created'=>true,'senderOrderId'=>SENDER,'orderId'=>'remote',
        'cargoes'=>[['cargoId'=>'cid','barcode'=>'bar','senderCargoId'=>SENDER]]]])];
}
$dir=$argv[1];
require getenv('YK_RC2_ROOT').'/includes/lib/vendor/autoload.php';
require $dir.'/single-scan-dispatch.php';
require $dir.'/single-scan-admin.php';
require $argv[2];
lls1_order_confirmation_register();
$events=[];
// Use the plugin's real EPL class, inherited getApiClient, factory and SDK.
// Isolate the constructor that registers WP hooks. Inject only an offline client.
$plugin=getenv('YK_RC2_ROOT');
require $plugin.'/includes/YooKassaClientFactory.php';
require $plugin.'/gateway/YooKassaGateway.php';
require $plugin.'/gateway/YooKassaGatewayEPL.php';
$gateway=(new ReflectionClass(YooKassaGatewayEPL::class))->newInstanceWithoutConstructor();
$http=new A4OfflineHttp();
(new ReflectionProperty(YooKassaClientFactory::class,'client'))->setValue(null,new \YooKassa\Client($http));
$_SERVER['REQUEST_METHOD']='POST';
$_POST=['action'=>'five_post_send_order','lls1_fivepost_nonce'=>'fixture','form'=>CONTACT+['order_id'=>'4201','package_weight'=>'1.25',
    'package_length'=>'30.5','package_width'=>'20','package_height'=>'10','ptype'=>'0','wh'=>'2']];
$payload=json_encode(['partnerOrders'=>[['senderOrderId'=>SENDER,'clientOrderId'=>SENDER,'brandName'=>'Fixture',
    'clientName'=>'Fixture Buyer','clientPhone'=>CONTACT['phone'],'clientEmail'=>CONTACT['email'],'senderLocation'=>WH,
    'receiverLocation'=>POINT,'undeliverableOption'=>'RETURN','cargoes'=>[['senderCargoId'=>SENDER,'weight'=>1250000,
    'length'=>305,'width'=>200,'height'=>100,'price'=>2500.50,'currency'=>'RUB','productValues'=>[['name'=>'Textile',
    'value'=>2,'price'=>1250.25,'currency'=>'RUB','vat'=>20,'vendorCode'=>'S1']]]],
    'cost'=>['deliveryCost'=>250,'deliveryCostCurrency'=>'RUB','prepaymentSum'=>2750.50,'paymentValue'=>0,
    'paymentCurrency'=>'RUB','paymentType'=>'PREPAYMENT','price'=>2500.50,'priceCurrency'=>'RUB']]]],JSON_THROW_ON_ERROR);
$start=time();
$hooks['wp_ajax_five_post_send_order'][PHP_INT_MIN+1]();
outside('native-auth');
try{
    $hooks['pre_http_request'][PHP_INT_MAX](false,['method'=>'POST','headers'=>['Authorization'=>'Bearer fixture'],'body'=>$payload],ROUTE);
    throw new RuntimeException('missing AJAX termination');
}catch(LogicException $e){must($e->getMessage()==='AJAX_END','ajax');}
must(($reply['state']??null)==='CREATED','bridge '.json_encode([$reply,$events,mysqli::$proofs]));
must($events===['native-auth','/payments/'.A4_TX,'/refunds','POST']&&mysqli::$proofs===3,'sequence');
must(json_decode(mysqli::$rows['lls1_ship_order_4201'],true)['state']==='CREATED','ledger');
must(WC_Order::$saves===1&&count(WC_Order::$saved)===5&&WC_Order::$saved['_fivepost_order_id']==='remote','readback');
$at=strtotime(WC_Order::$saved['_fivepost_sender_order_id_time']);
must($at>=$start&&$at<=time(),'vendor timestamp');
echo "PASS RC2 bridge 2.18.0, three proofs, unlocked SDK and POST, CREATED once, network 0\n";
