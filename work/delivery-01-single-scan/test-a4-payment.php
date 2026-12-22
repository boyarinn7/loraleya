<?php
require_once __DIR__.'/fixture-a4-yookassa.php';
$checks=0;
function verifyPayment($ok,$label){
    if(!$ok)throw new RuntimeException($label);
    ++$GLOBALS['checks'];
}
$http=new A4OfflineHttp();
$proof=lls1_yk_receipt(a4snapshot(),a4links(),A4_SHOP,$http);
verifyPayment($proof['amount_minor']===275050&&$proof['refunded_minor']===0&&$proof['state']==='CAPTURED','proof');
verifyPayment($http->trace->paths===['/payments/'.A4_TX,'/refunds'],'exact reads');
function manualCase(string $label,callable $edit){
    $s=a4snapshot();$http=new A4OfflineHttp();$links=a4links();$shop=A4_SHOP;
    $edit($http,$s,$links,$shop);
    $ledger=new FixtureLedger();$calls=0;$reads=0;
    $ctx=['decision'=>['allow'=>true],'snapshot'=>$s,'expected'=>['partnerOrders'=>[['cost'=>['paymentType'=>'PREPAYMENT','paymentValue'=>0,'prepaymentSum'=>2750.5]]]]];
    $load=function()use(&$reads,$ctx,$label){
        ++$reads;
        if($label==='changed'&&$reads===2)$ctx['snapshot']['total']='1.00';
        return $ctx;
    };
    $result=lls1_a4_yk_dispatch($ledger,'https://api-preprod-omni.x5.ru/api/v3/orders',[],$load,
        function()use(&$calls){++$calls;},fn()=>[],fn($x)=>lls1_yk_receipt($x,$links,$shop,$http));
    verifyPayment($result['state']==='MANUAL_REVIEW'&&isset($result['message'])&&$calls===0
        &&$ledger->records===[]&&count($http->trace->paths)<=2,$label);
}
foreach(['payment_method'=>'cod','refund_total'=>'0.01','transaction'=>'bad','currency'=>'USD','status'=>'cancelled','total'=>'2750.51'] as $k=>$v)
    manualCase('wc-'.$k,function($h,&$s)use($k,$v){$s[$k]=$v;});
foreach(['test'=>true,'id'=>'2a173000-000f-4000-8000-012345678902','status'=>'waiting_for_capture','paid'=>false,
    'amount'=>['value'=>'2750.49','currency'=>'RUB'],'recipient'=>['account_id'=>'99'],
    'refunded_amount'=>['value'=>'0.01','currency'=>'RUB']] as $k=>$v)
    manualCase('provider-'.$k,function($h)use($k,$v){$h->payment[$k]=$v;});
foreach(['captured_at','test','paid'] as $k)manualCase('missing-'.$k,function($h)use($k){unset($h->payment[$k]);});
manualCase('full',function($h){$h->payment['refunded_amount']=$h->payment['amount'];});
manualCase('missing-link',function($h,$s,&$l){$l=[];});
manualCase('duplicate',function($h,$s,&$l){$l[]=$l[0];});
manualCase('another-order',function($h,$s,&$l){$l[0]['order_id']='999';});
manualCase('no-shop',function($h,$s,$l,&$shop){$shop='';});
foreach(['pending','succeeded','canceled'] as $state)
    manualCase($state,function($h)use($state){$h->refunds['items'][]=['status'=>$state,'payment_id'=>A4_TX];});
manualCase('incomplete',function($h){unset($h->refunds['items']);});
manualCase('object',function($h){$h->refunds['items']=new stdClass();});
manualCase('cursor',function($h){$h->refunds['next_cursor']='more';});
foreach(['/payments/'.A4_TX,'/refunds'] as $path)manualCase('timeout',function($h)use($path){$h->fail=$path;});
manualCase('changed',function(){});
echo "A4 payment checks PASS $checks, external calls 0\n";
