<?php
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(64);
require_once __DIR__.'/single-scan-dispatch.php';
require_once __DIR__.'/single-scan-notice.php';
function check4($ok,$msg){
    if(!$ok)throw new RuntimeException($msg);
    ++$GLOBALS['checks'];
}
function deny4($fn,$message){
    try{$fn();}catch(DomainException $e){check4($e->getMessage()===$message,$e->getMessage());return;}
    throw new RuntimeException('missed '.$message);
}
require_once __DIR__.'/fixture-a4-ledger.php';
$checks=0;$calls=0;
$sql=($argv[1]??'')==='--sql';
if($sql){
    if(getenv('LLS1_SQL_PASSWORD')!=='fixture-only')exit(64);
    $db=new mysqli('127.0.0.1','root','fixture-only','lls1_fixture',3306);
    $db->query('CREATE TABLE lls1test_options (option_name VARCHAR(191) PRIMARY KEY,option_value LONGTEXT NOT NULL,autoload VARCHAR(16) NOT NULL) ENGINE=InnoDB');
    $ledger=new Lls1ShipmentReservation($db,'lls1test_');
}else $ledger=new FixtureLedger();
function sample4($id){
    $uuid='12345678-0000-4000-8000-012345678901';
    $person=['first_name'=>'Demo','last_name'=>'Buyer','phone'=>'+79000000000','email'=>'qa@example.invalid'];
    $form=$person+['order_id'=>$id,'ptype'=>'0','wh'=>'2','package_weight'=>'1','package_length'=>'10','package_width'=>'10','package_height'=>'10'];
    $order=$person+['order_id'=>$id,'number'=>(string)($id+100),'currency'=>'RUB','paid'=>true,'status'=>'processing','refunded_minor'=>0,
        'fees_minor'=>0,'shipping_count'=>1,'uuid'=>$uuid,'delivery_minor'=>25000,'verified_delivery_minor'=>25000,
        'delivery_tax_minor'=>0,'total_minor'=>265050,'products'=>[['quantity'=>1,'sku'=>'QA','name'=>'Fixture','vat'=>0,'catalog_minor'=>240050,'saved_minor'=>240050]]];
    $point=['id'=>$uuid,'is_active'=>1,'ext_status'=>'ACTIVE','zone_ok'=>true,'excluded'=>false,'max_weight'=>1500000,'max_cell_length'=>200,'max_cell_width'=>200,'max_cell_height'=>200];
    $expected=lls1_ship_expected($order,$form,['warehouse_code'=>'2','warehouse_uuid'=>'12345678-0000-4000-8000-012345678902','brand'=>'Fixture','partner'=>'1234','unclaimed'=>'mode1'],$point);
    $snapshot=['order_id'=>$id,'uuid'=>$uuid,'total'=>'2650.50','payment_method'=>'fixture','transaction'=>'tx'.$id];
    $receipt=['transaction'=>'tx'.$id,'order_id'=>$id,'gateway'=>'fixture','currency'=>'RUB','amount_minor'=>265050,'state'=>'CAPTURED','refunded_minor'=>0];
    $sender=$expected['partnerOrders'][0]['senderOrderId'];
    $row=['senderOrderId'=>$sender,'orderId'=>'remote','created'=>true,'cargoes'=>[['cargoId'=>'cargo','senderCargoId'=>$sender,'barcode'=>'bc']]];
    $saved=['_fivepost_order_id'=>'remote','_fivepost_sender_order_id'=>$sender,'_fivepost_order_cargoes'=>serialize([['id'=>'cargo','snd'=>$sender,'bc'=>'bc']])];
    $decision=['allow'=>true];
    $wire=['method'=>'POST','body'=>json_encode($expected)];
    return compact('snapshot','expected','form','receipt','row','saved','decision','wire');
}
function run4($c,$mode='ok'){
    global $ledger;
    return lls1_a4_once($ledger,$c['url']??'https://api-preprod-omni.x5.ru/api/v3/orders',$c['wire'],fn()=>$c,fn()=>$c['receipt'],
        function($url,$args)use($c,$mode){
            ++$GLOBALS['calls'];
            if($args['redirection']!==0||!$args['sslverify'])throw new RuntimeException();
            if($mode==='timeout')throw new RuntimeException();
            return ['response'=>['code'=>200],'body'=>json_encode([$c['row']])];
        },function()use($c,$mode){if($mode==='lost')throw new RuntimeException();return $c['saved'];});
}
$c=sample4(1);
foreach(['amount_minor'=>265051,'state'=>'AUTHORIZED','transaction'=>'other','gateway'=>'other','refunded_minor'=>1,'order_id'=>2] as $k=>$v){
    $bad=$c;$bad['receipt'][$k]=$v;deny4(fn()=>run4($bad),'SHIP_CAPTURE_UNVERIFIED');
}
$bad=$c;$bad['decision']['allow']=false;deny4(fn()=>run4($bad),'SHIP_PREFLIGHT_DENIED');
$bad=$c;$bad['wire']['body']=str_replace('Demo','Other',$bad['wire']['body']);deny4(fn()=>run4($bad),'SHIP_EXPECTED_MISMATCH');
deny4(fn()=>run4($c+['url'=>'https://example.invalid/api/v3/orders']),'SHIP_WIRE_ROUTE');
check4($calls===0,'transport called before reserve');
check4(run4($c)==='CREATED','saved');
deny4(fn()=>run4($c),'SHIP_ALREADY_RESERVED_OR_BUSY');
check4($calls===1,'repeat');
check4(run4(sample4(2),'timeout')==='UNKNOWN','timeout');
deny4(fn()=>run4(sample4(2)),'SHIP_ALREADY_RESERVED_OR_BUSY');
check4(run4(sample4(3),'lost')==='UNKNOWN','lost');
$c=sample4(4);$c['saved']['_fivepost_order_cargoes']='corrupt';
check4(run4($c)==='UNKNOWN','cargo mismatch');
$c=sample4(5);$c['row']=['created'=>false,'senderOrderId'=>$c['row']['senderOrderId']];
check4(run4($c)==='REFUSED','refusal');
$c=sample4(2);$record=$sql?$ledger->read(2):$ledger->records[2];
check4(lls1_a4_reconcile($record,$c['row'],$c['saved'])==='MATCHED_NO_RESEND','reconcile');
check4(lls1_a4_reconcile($record,$c['row'],[])==='MANUAL_REVIEW','missing saved IDs');
deny4(fn()=>run4($c),'SHIP_ALREADY_RESERVED_OR_BUSY');
$plan=lls1_notice_plan(null,['mode'=>'UNSAFE'],null,time(),str_repeat('a',64));
foreach([true,false,null] as $answer){
    $final=0;
    $result=lls1_notice_deliver($plan,fn()=>true,fn($code)=>lls1_notice_email($code,'qa@example.invalid',fn()=>$answer),
        function()use(&$final){++$final;return true;});
    check4($result['results']['UNVERIFIED']===($answer===null?'UNKNOWN':($answer?'SENT':'FAILED')),'mailer');
    check4($final===($answer===null?0:1),'unknown retained');
}
if($sql){
    $store=new Lls1NoticeStore($db,'lls1test_');
    $n=lls1_notice_run($store,time(),fn()=>['mode'=>'UNSAFE'],fn()=>'UNKNOWN');
    check4($n['results']['UNVERIFIED']==='UNKNOWN','unknown');
    $n=lls1_notice_run($store,time()+90000,fn()=>['mode'=>'UNSAFE'],fn()=>'SENT');
    check4($n['results']===[],'unknown retry');
}
echo "A4 PASS $checks, mock calls $calls, external 0, SQL ".($sql?'ON':'OFF').PHP_EOL;
