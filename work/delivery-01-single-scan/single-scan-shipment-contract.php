<?php
/** Static 5Post 1.0.12 shipment contract from Configurator, 19.12.2026.
 * This module is a fail-closed validator, not a sender. No WP writes or HTTP.
 * $expected MUST be built independently from trusted order/settings and
 * the reviewed native price/warehouse/recipient mapping, never from $body.
 * Until that adapter is attested, no runtime authorization is possible.
 */
require_once __DIR__.'/single-scan-core.php';
function lls1_ship_nonempty($x): bool {
    return is_string($x)&&trim($x)!==''&&strlen($x)<=512&&!preg_match('/[\x00-\x1f\x7f]/',$x);
}
function lls1_ship_units(string $s,int $places): int {
    if(!in_array($places,[1,6],true)||!preg_match('/\A[0-9]{1,6}(?:\.[0-9]{1,3})?\z/D',$s))llsd_fail('SHIP_UNIT');
    [$whole,$frac]=array_pad(explode('.',$s,2),2,'');
    if(strlen(rtrim($frac,'0'))>$places)llsd_fail('SHIP_UNIT_PRECISION');
    $n=(int)$whole*(10**$places)+(int)str_pad(substr($frac,0,$places),$places,'0');
    if($n<=0)llsd_fail('SHIP_UNIT');
    return $n;
}
function lls1_ship_payload($body,array $snapshot,array $form,array $expected): string {
    if(!is_string($body)||$body===''||strlen($body)>1024*1024)llsd_fail('SHIP_BODY');
    $v=json_decode($body,true,64,JSON_THROW_ON_ERROR);
    if(!is_array($v)||array_keys($v)!==['partnerOrders']||!llsd_list($v['partnerOrders'])||count($v['partnerOrders'])!==1)llsd_fail('SHIP_ORDER_COUNT');
    $o=$v['partnerOrders'][0];
    if(!is_array($o)||($snapshot['order_id']??null)!==($form['order_id']??null))llsd_fail('SHIP_ORDER');
    $uuid=llsd_uuid($snapshot['uuid']??null);
    if(($o['receiverLocation']??null)!==$uuid)llsd_fail('SHIP_POINT');
    foreach(['senderOrderId','clientOrderId','senderLocation','clientName','clientPhone','brandName'] as $k)
        if(!lls1_ship_nonempty($o[$k]??null))llsd_fail('SHIP_FIELD');
    if(!preg_match('/\A[0-9]{14,80}\z/D',$o['senderOrderId'])||$o['clientOrderId']!==$o['senderOrderId']
        ||($expected['partnerOrders'][0]['senderOrderId']??null)!==$o['senderOrderId'])llsd_fail('SHIP_ORDER_ID');
    if(!in_array($o['undeliverableOption']??null,['RETURN','UTILIZATION'],true))llsd_fail('SHIP_RETURN');
    if(!llsd_list($o['cargoes']??null)||count($o['cargoes'])!==1)llsd_fail('SHIP_CARGO_COUNT');
    $c=$o['cargoes'][0];
    if(!is_array($c)||!lls1_ship_nonempty($c['senderCargoId']??null)||($c['currency']??null)!=='RUB'
        ||!llsd_list($c['productValues']??null)||!$c['productValues'])llsd_fail('SHIP_CARGO');
    foreach(['weight'=>['package_weight',6],'length'=>['package_length',1],'width'=>['package_width',1],'height'=>['package_height',1]] as $key=>[$f,$places]){
        if(!is_int($c[$key]??null)||!is_string($form[$f]??null)||$c[$key]!==lls1_ship_units($form[$f],$places))llsd_fail('SHIP_UNIT_MISMATCH');
    }
    $cost=$o['cost']??null;
    if(!is_array($cost)||!array_key_exists('paymentType',$cost))llsd_fail('SHIP_COST');
    foreach(['deliveryCostCurrency','paymentCurrency','priceCurrency'] as $k)
        if(array_key_exists($k,$cost)&&$cost[$k]!=='RUB')llsd_fail('SHIP_CURRENCY');
    // Exact semantic equality catches every additional/missing/changed field,
    // including optional fields omitted by the SDK, all product values,
    // payment, senderLocation, receiver contacts and all prices.
    // No implicit float/string coercion; schema/type uncertainty fails closed.
    if(!$expected||llsd_fingerprint($v)!==llsd_fingerprint($expected))llsd_fail('SHIP_EXPECTED_MISMATCH');
    return llsd_fingerprint($v);
}
function lls1_ship_meta_state($remote,$sender,$cargo): string {
    $empty=static fn($v)=>$v===null||$v===''||$v===0||$v==='0'||$v===[];
    if($empty($remote)&&$empty($sender)&&$empty($cargo))return 'UNSENT';
    // The precise cargo metadata structure must be confirmed by actual
    // serialized fixture; until then no complete metadata is certified SENT.
    return 'PRESENT_OR_UNKNOWN';
}
/** Adapter supplies SDK normalized result and separately verified identifiers.
 * 200/202 alone cannot mean success. Unknown cannot be retried automatically.
 */
function lls1_ship_result($status,$created,$identifiersVerified): string {
    if(!in_array($status,[200,202],true)||!is_bool($created))return 'UNKNOWN';
    if($created===false)return 'REFUSED';
    return $identifiersVerified===true?'CREATED':'UNKNOWN';
}
