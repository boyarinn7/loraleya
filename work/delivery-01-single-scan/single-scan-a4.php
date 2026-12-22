<?php
/** A4 shared boundary. No registered transport on TEST. Adapters are supplied
 * by an isolated harness or a separately reviewed release, never by POST. */
require_once __DIR__.'/single-scan-dispatch-inputs.php';

function lls1_a4_paid(array $snapshot,array $expected,array $receipt): void {
    // Must come from the payment provider's verified capture record.
    $cost=$expected['partnerOrders'][0]['cost']??[];
    $tx=$snapshot['transaction']??null;
    if(!lls1_ship_nonempty($tx)||!lls1_ship_nonempty($snapshot['payment_method']??null)
        ||($receipt['order_id']??null)!==$snapshot['order_id']
        ||($receipt['transaction']??null)!==$tx
        ||($receipt['gateway']??null)!==$snapshot['payment_method']
        ||($receipt['state']??null)!=='CAPTURED'||($receipt['currency']??null)!=='RUB'
        ||($receipt['refunded_minor']??null)!==0
        ||($cost['paymentType']??null)!=='PREPAYMENT'||($cost['paymentValue']??null)!==0
        ||($receipt['amount_minor']??null)!==lls1_ship_minor($snapshot['total'])
        ||$receipt['amount_minor']!==lls1_dispatch_money_value($cost['prepaymentSum']??null))
        llsd_fail('SHIP_CAPTURE_UNVERIFIED');
}

function lls1_a4_saved_ids(array $content,string $sender,array $saved): bool {
    if(!llsd_list($content['cargoes']??null)||count($content['cargoes'])!==1)return false;
    $cargo=$content['cargoes'][0];
    $remote=$content['orderId']??null;
    $id=$cargo['cargoId']??null;
    $barcode=$cargo['barcode']??null;
    if(!lls1_ship_nonempty($remote)||!lls1_ship_nonempty($id)||!lls1_ship_nonempty($barcode)
        ||($content['senderOrderId']??null)!==$sender||($cargo['senderCargoId']??null)!==$sender)return false;
    // Compare the exact native representation, never unserialize arbitrary data.
    return ($saved['_fivepost_order_id']??null)===$remote
        &&($saved['_fivepost_sender_order_id']??null)===$sender
        &&($saved['_fivepost_order_cargoes']??null)===serialize([['id'=>$id,'snd'=>$sender,'bc'=>$barcode]]);
}

/** Read-only reconciliation. Cannot release an existing reservation. */
function lls1_a4_reconcile(array $record,array $remote,array $saved): string {
    $sender=$record['sender']??null;
    if(!lls1_ship_nonempty($sender)||!in_array($record['state']??null,['RESERVED','UNKNOWN'],true)
        ||($remote['created']??null)!==true||!lls1_a4_saved_ids($remote,$sender,$saved))return 'MANUAL_REVIEW';
    return 'MATCHED_NO_RESEND';
}

/** The trusted context factory runs inside the final wire boundary.
 * Only one request per order. The transport must disable redirects and retries.
 * Readback loads the persisted order after native save, outside the HTTP filter. */
function lls1_a4_once(Lls1A4Ledger $ledger,string $url,array $args,callable $context,
    callable $capture,callable $transport,callable $readback): string {
    $ctx=$context();
    if(($ctx['decision']['allow']??null)!==true)llsd_fail('SHIP_PREFLIGHT_DENIED');
    $snapshot=$ctx['snapshot'];$id=$snapshot['order_id'];$expected=$ctx['expected'];
    $sender=$expected['partnerOrders'][0]['senderOrderId'];
    lls1_a4_paid($snapshot,$expected,$capture($id));
    $digest=lls1_dispatch_wire_check($url,$args,$snapshot,$ctx['form'],$expected);
    $owner=bin2hex(random_bytes(32));
    $ledger->reserve($id,$sender,$digest,$owner,time());
    $status=null;$created=null;$verified=false;
    try{
        $args['redirection']=0;$args['sslverify']=true;$args['blocking']=true;
        $response=$transport($url,$args);
        $status=$response['response']['code']??null;
        $body=$response['body']??null;
        if(!is_string($body)||strlen($body)>1048576)llsd_fail('SHIP_RESPONSE');
        $list=json_decode($body,true,32,JSON_THROW_ON_ERROR);
        if(!llsd_list($list)||count($list)!==1||($list[0]['senderOrderId']??null)!==$sender)
            llsd_fail('SHIP_RESPONSE');
        $row=$list[0];
        $created=$row['created']??null;
        if($created===false&&(!empty($row['orderId'])||!empty($row['cargoes'])||!empty($row['conflictsInfo'])))$created=null;
        if($created===true&&in_array($status,[200,202],true))
            $verified=lls1_a4_saved_ids($row,$sender,$readback($id));
    }catch(Throwable $e){$created=null;}
    try{return $ledger->finish($id,$owner,$status,$created,$verified,time())['state'];}
    catch(Throwable $e){return 'UNKNOWN';} // durable RESERVED is never reusable
}
