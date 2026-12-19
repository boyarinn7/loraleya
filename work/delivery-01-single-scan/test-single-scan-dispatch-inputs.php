<?php
require_once __DIR__.'/single-scan-dispatch-inputs.php';
$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
function reject($f){try{$f();}catch(DomainException|JsonException $e){ck(true,$e->getMessage());return;}throw new RuntimeException('expected reject');}
class WC_Tax {static function get_base_tax_rates($c){return [['rate'=>'20']];}}
class FixtureProduct {function get_name(){return 'Fixture textile';}function get_sku(){return 'FIX-SKU-01';}function get_price(){return '1250.25';}function get_tax_class(){return '';}}
class FixtureLine {function get_product(){return new FixtureProduct;}function get_quantity(){return 2;}function get_total($c=''){return '2500.50';}function get_total_tax($c=''){return '0';}}
class FixtureShip {function get_method_id(){return 'fivepost_shipping_method';}function get_total($c=''){return '250';}function get_total_tax($c=''){return '0';}}
class WC_Order {
    public $paid=true,$transaction='fixture-id',$method='fixture-online',$total='2750.50',$generation,$uuid;
    function __construct($g,$id){$this->generation=$g;$this->uuid=$id;}
    function get_id(){return 4201;}function get_order_number(){return '9021';}
    function get_items($type){return match($type){'shipping'=>[new FixtureShip],'line_item'=>[new FixtureLine],default=>[]};}
    function get_meta($k){return ['_ll_delivery_service'=>'fivepost','_ll_delivery_rate_id'=>'fivepost_shipping_method:pickup','_ll_fivepost_point_id'=>$this->uuid,'_ll_fivepost_point_zone'=>'3','_lls1_order_generation'=>$this->generation][$k]??'';}
    function get_shipping_total($c=''){return '250';}function get_shipping_tax($c=''){return '0';}
    function get_payment_method($c=''){return $this->method;}function get_transaction_id($c=''){return $this->transaction;}
    function is_paid(){return $this->paid;}function get_date_paid($c=''){return $this->paid?new DateTimeImmutable():null;}
    function get_currency(){return 'RUB';}function get_status(){return 'processing';}function get_total_refunded(){return '0';}
    function get_total($c=''){return $this->total;}
    function get_billing_first_name($c=''){return 'Fixture';}function get_billing_last_name($c=''){return 'Buyer';}
    function get_billing_phone($c=''){return '+79000000000';}function get_billing_email($c=''){return 'buyer@example.invalid';}
}
$g=str_repeat('a',64);$id='11111111-1111-4111-8111-111111111111';$o=new WC_Order($g,$id);
$s=['order_id'=>4201,'uuid'=>$id,'zone'=>'3','quote'=>['id'=>$id,'zone'=>'3','basket'=>$g,'lls1_context'=>['generation'=>$g],'carrier'=>302.13,'customer'=>250.0]];
$v=lls1_dispatch_order_values($o,$s);
ck($v['paid']&&$v['total_minor']===275050&&$v['number']==='9021','actual saved inputs');
$f=['order_id'=>4201,'ptype'=>'0','wh'=>'2','package_weight'=>'1.25','package_length'=>'30.5','package_width'=>'20','package_height'=>'10','first_name'=>'Fixture','last_name'=>'Buyer','phone'=>'+79000000000','email'=>'buyer@example.invalid'];
$c=['partner'=>'1234','brand'=>'Fixture brand','warehouse_code'=>'2','warehouse_uuid'=>'22222222-2222-4222-8222-222222222222','unclaimed'=>'mode1'];
$p=['id'=>$id,'is_active'=>1,'ext_status'=>'ACTIVE','excluded'=>false,'zone_ok'=>true,'max_weight'=>15000000,'max_cell_length'=>610,'max_cell_width'=>360,'max_cell_height'=>400];
$e=lls1_ship_expected($v,$f,$c,$p);$args=['method'=>'POST','body'=>json_encode($e,JSON_THROW_ON_ERROR)];
$url='https://api-omni.x5.ru/api/v3/orders';
ck(lls1_dispatch_wire_check($url,$args,$s,$f,$e)===llsd_fingerprint($e),'offline exact wire');
reject(fn()=>lls1_dispatch_wire_check('https://api-omni.x5.ru/api/v1/createOrder',$args,$s,$f,$e));
reject(fn()=>lls1_dispatch_wire_check($url,array_replace($args,['method'=>'GET']),$s,$f,$e));
$x=$e;$x['partnerOrders'][0]['cost']['paymentValue']=100;reject(fn()=>lls1_dispatch_wire_check($url,['method'=>'POST','body'=>json_encode($x)],$s,$f,$e));
$o->transaction='';ck(!lls1_dispatch_order_values($o,$s)['paid'],'missing transaction');
$o->transaction='fixture-id';$o->method='cod';ck(!lls1_dispatch_order_values($o,$s)['paid'],'COD denied');
$o->method='fixture-online';$o->total='2650.50';reject(fn()=>lls1_ship_expected(lls1_dispatch_order_values($o,$s),$f,$c,$p));
$changed=$s;$changed['quote']['lls1_context']['generation']=str_repeat('b',64);reject(fn()=>lls1_dispatch_order_values($o,$changed));
echo "$n DISPATCH INPUTS PASS\n";
