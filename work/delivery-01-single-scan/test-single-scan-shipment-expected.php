<?php
require_once __DIR__.'/single-scan-shipment-expected.php';
$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
function reject($f){try{$f();}catch(DomainException $e){ck(true,$e->getMessage());return;}throw new RuntimeException('expected reject');}
$o=['order_id'=>4201,'number'=>'9021','currency'=>'RUB','paid'=>true,'status'=>'processing','refunded_minor'=>0,'fees_minor'=>0,'shipping_count'=>1,
    'uuid'=>'11111111-1111-4111-8111-111111111111','first_name'=>'Fixture','last_name'=>'Buyer','phone'=>'+79000000000','email'=>'buyer@example.invalid',
    'products'=>[['quantity'=>2,'name'=>'Fixture textile','sku'=>'FIX-SKU-01','vat'=>20,'catalog_minor'=>125025,'saved_minor'=>250050]],
    'delivery_minor'=>25000,'verified_delivery_minor'=>25000,'delivery_tax_minor'=>0,'total_minor'=>275050];
$f=['order_id'=>4201,'ptype'=>'0','wh'=>'2','package_weight'=>'1.25','package_length'=>'30.5','package_width'=>'20','package_height'=>'10',
    'first_name'=>'Fixture','last_name'=>'Buyer','phone'=>'+79000000000','email'=>'buyer@example.invalid'];
$c=['partner'=>'1234','brand'=>'Fixture brand','warehouse_code'=>'2','warehouse_uuid'=>'22222222-2222-4222-8222-222222222222','unclaimed'=>'mode1'];
$p=['id'=>$o['uuid'],'is_active'=>1,'ext_status'=>'ACTIVE','excluded'=>false,'zone_ok'=>true,'max_weight'=>15000000,'max_cell_length'=>610,'max_cell_width'=>360,'max_cell_height'=>400];
$e=lls1_ship_expected($o,$f,$c,$p);$wire=$e['partnerOrders'][0];
ck($wire['senderOrderId']==='12340000009021','display number not WC ID');
ck($wire['cargoes'][0]['weight']===1250000&&$wire['cargoes'][0]['length']===305,'native units');
ck($wire['cost']['prepaymentSum']===2750.5&&$wire['cost']['paymentValue']===0,'paid amount');
ck(lls1_ship_payload(json_encode($e),$o,$f,$e)===llsd_fingerprint($e),'exact wire');
foreach(['ptype'=>'1','phone'=>'+79100000000','package_weight'=>'15.001','wh'=>'3'] as $k=>$v)reject(fn()=>lls1_ship_expected($o,array_replace($f,[$k=>$v]),$c,$p));
foreach(['is_active'=>0,'ext_status'=>'INACTIVE','excluded'=>true,'zone_ok'=>false] as $k=>$v)reject(fn()=>lls1_ship_expected($o,$f,$c,array_replace($p,[$k=>$v])));
foreach(['paid'=>false,'total_minor'=>265050,'refunded_minor'=>1,'verified_delivery_minor'=>0,'delivery_tax_minor'=>1] as $k=>$v)reject(fn()=>lls1_ship_expected(array_replace($o,[$k=>$v]),$f,$c,$p));
$d=$o;$d['products'][0]['saved_minor']=240050;$d['total_minor']=265050;reject(fn()=>lls1_ship_expected($d,$f,$c,$p));
echo "$n SHIPMENT EXPECTED PASS\n";
