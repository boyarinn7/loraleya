<?php
require_once __DIR__.'/single-scan-shipment-contract.php';
$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
function reject($f){try{$f();}catch(DomainException|JsonException $e){ck(true,$e->getMessage());return;}throw new RuntimeException('expected reject');}
$s=['order_id'=>101,'uuid'=>'12345678-0000-0000-0000-000000000001','zone'=>'3'];
$f=['order_id'=>101,'package_weight'=>'1.5','package_length'=>'40','package_width'=>'30','package_height'=>'20'];
// Synthetic complete expected fixture; values are not an assertion about
// the vendor's exact optional field types or payment/warehouse mappings.
$o=['senderOrderId'=>'12300000000101','clientOrderId'=>'12300000000101','receiverLocation'=>$s['uuid'],'senderLocation'=>'warehouse-A',
    'clientName'=>'Fixture','clientPhone'=>'0000000000','clientEmail'=>'fixture@example.invalid','brandName'=>'Fixture',
    'undeliverableOption'=>'RETURN','cargoes'=>[['senderCargoId'=>'cargo-A','weight'=>1500000,'length'=>400,'width'=>300,'height'=>200,
    'price'=>5000,'currency'=>'RUB','productValues'=>[['name'=>'Fixture','quantity'=>1,'price'=>5000,'currency'=>'RUB']]]],
    'cost'=>['deliveryCost'=>250,'deliveryCostCurrency'=>'RUB','prepaymentSum'=>5000,'paymentValue'=>0,'paymentCurrency'=>'RUB','paymentType'=>'fixture','price'=>5250,'priceCurrency'=>'RUB']];
$e=['partnerOrders'=>[$o]];
$valid=fn($v)=>lls1_ship_payload(json_encode($v,JSON_THROW_ON_ERROR),$s,$f,$e);
ck($valid($e)===llsd_fingerprint($e),'exact payload');
ck($valid(['partnerOrders'=>[array_reverse($o,true)]])===llsd_fingerprint($e),'key order irrelevant');
ck(lls1_ship_units('0.001',6)===1000,'kg to mg');
ck(lls1_ship_units('10.1',1)===101,'cm to mm');
reject(fn()=>lls1_ship_units('10.01',1));
reject(fn()=>lls1_ship_payload('not JSON',$s,$f,$e));
reject(fn()=>lls1_ship_payload(json_encode($e),$s,$f,[]));
reject(fn()=>$valid(['partnerOrders'=>[$o,$o]]));
foreach(['receiverLocation'=>'12345678-0000-0000-0000-000000000002','senderLocation'=>'other','clientPhone'=>'changed','clientEmail'=>'changed','senderOrderId'=>'12300000000999','brandName'=>'other','undeliverableOption'=>'UTILIZATION'] as $k=>$v)
 reject(fn()=>$valid(['partnerOrders'=>[array_replace($o,[$k=>$v])]]));
foreach(['weight'=>1500001,'height'=>201,'length'=>401,'width'=>301,'price'=>5001,'productValues'=>[['name'=>'Changed']]] as $k=>$v){
    $x=$o;$x['cargoes'][0][$k]=$v;reject(fn()=>$valid(['partnerOrders'=>[$x]]));
}
foreach(['paymentType'=>'changed','deliveryCost'=>0,'paymentValue'=>1,'prepaymentSum'=>0,'price'=>1] as $k=>$v){
    $x=$o;$x['cost'][$k]=$v;reject(fn()=>$valid(['partnerOrders'=>[$x]]));
}
$x=$o;$x['unexpected']='extra';reject(fn()=>$valid(['partnerOrders'=>[$x]]));
ck(lls1_ship_meta_state('','','')==='UNSENT','empty metadata');
ck(lls1_ship_meta_state('','sender','')==='PRESENT_OR_UNKNOWN','sender-only ambiguous');
ck(lls1_ship_meta_state('remote','','')==='PRESENT_OR_UNKNOWN','partial remote');
ck(lls1_ship_result(200,null,false)==='UNKNOWN','HTTP 200 insufficient');
ck(lls1_ship_result(202,false,false)==='REFUSED','explicit rejection');
ck(lls1_ship_result(200,true,false)==='UNKNOWN','missing identifiers');
ck(lls1_ship_result(202,true,true)==='CREATED','normalized proof');
ck(lls1_ship_result(502,true,true)==='UNKNOWN','transport failure');
echo "$n SHIPMENT CONTRACT PASS\n";
