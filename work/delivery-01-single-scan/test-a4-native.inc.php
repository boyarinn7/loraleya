<?php
if(PHP_SAPI!=='cli'||!defined('FIX_POINT')||defined('ABSPATH'))exit(64);
require_once __DIR__.'/single-scan-dispatch.php';
require_once __DIR__.'/fixture-a4-yookassa.php';
$ledger=new FixtureLedger();
$native=new Fiber(fn()=>run_case('A4-native-captured-no-discount','0','4201',FIX_SENDER));
[$url,$args]=$native->start();
must($GLOBALS['fixtureOrder']->saveCount===0,'Premature save');
$contact=['first_name'=>'Fixture','last_name'=>'Buyer','phone'=>'+79000000000','email'=>'buyer@example.invalid'];
$form=$contact+['order_id'=>4201,'package_weight'=>'1.25','package_length'=>'30.5','package_width'=>'20','package_height'=>'10','ptype'=>'0','wh'=>'2'];
$values=$contact+['order_id'=>4201,'number'=>'4201','currency'=>'RUB','paid'=>true,'status'=>'processing','shipping_count'=>1,
    'refunded_minor'=>0,'fees_minor'=>0,'uuid'=>FIX_POINT,'delivery_minor'=>25000,'delivery_tax_minor'=>0,'verified_delivery_minor'=>25000,
    'total_minor'=>275050,'products'=>[['name'=>'Fixture textile','sku'=>'FIX-SKU-01','quantity'=>2,'catalog_minor'=>125025,'saved_minor'=>250050,'vat'=>20]]];
$config=['warehouse_code'=>'2','warehouse_uuid'=>FIX_WAREHOUSE,'partner'=>'1234','brand'=>'Fixture brand','unclaimed'=>'mode1'];
$point=['id'=>FIX_POINT,'is_active'=>1,'ext_status'=>'ACTIVE','excluded'=>false,'zone_ok'=>true,'max_weight'=>15000000,'max_cell_length'=>500,'max_cell_width'=>500,'max_cell_height'=>500];
$expected=lls1_ship_expected($values,$form,$config,$point);
$snapshot=a4snapshot()+['uuid'=>FIX_POINT];
$decision=['allow'=>true];
$context=compact('expected','snapshot','decision','form');
$http=new A4OfflineHttp();
$result=lls1_a4_yk_dispatch($ledger,$url,$args,fn()=>$context,
    function($url,$args)use($native,$ledger){
        must($ledger->records[4201]['state']==='RESERVED'&&$args['redirection']===0,'Reservation required');
        $native->resume();
        return ['response'=>['code'=>200],'body'=>json_encode($GLOBALS['a4response'],JSON_THROW_ON_ERROR)];
    },fn($id)=>wc_get_order($id)->meta,fn($s)=>lls1_yk_receipt($s,a4links(),A4_SHOP,$http));
same($http->trace->paths,['/payments/'.A4_TX,'/refunds'],'Payment and refund reads');
same($result['state'],'CREATED','Final state');
same($native->getReturn()['result'],'PASS','Native result');
echo "A4 YooKassa SDK -> native JSON -> reservation -> simulated response -> native metadata PASS\n";
