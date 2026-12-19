<?php
/** Degraded-order review model. No hooks, WooCommerce writes or shipment.
 * Integration must derive all binding data from the actual saved order and
 * actual submission parameters, never trust posted hashes or client flags.
 */
require_once __DIR__.'/single-scan-core.php';
function lls1_review_binding($v) {
    if(!is_array($v)||!is_int($v['order_id']??null)||$v['order_id']<=0
        ||!is_string($v['zone']??null)||!preg_match('/\A[0-9]{1,5}\z/D',$v['zone'])
        ||!lls1_hash($v['conditions']??null)||!lls1_hash($v['review_revision']??null)) llsd_fail('REVIEW_BINDING');
    return ['order_id'=>$v['order_id'],'uuid'=>llsd_uuid($v['uuid']??null),'zone'=>$v['zone'],
        'conditions'=>$v['conditions'],'review_revision'=>$v['review_revision']];
}
/* Existing flag is sticky until the individual order is resolved; a global
 * successful refresh does not erase it. Caller persists when mode degrades,
 * including already-created and not yet transmitted orders.
 */
function lls1_review_flag($mode,$prior,$unsent) {
    if(!in_array($mode,['NORMAL','DEGRADED','UNSAFE'],true)||!is_bool($prior)||!is_bool($unsent)) llsd_fail('REVIEW_STATE');
    return $prior||($unsent&&$mode==='DEGRADED');
}
function lls1_review_confirmation($binding,$manager,$now,$source,$checks,$authorized) {
    if($authorized!==true||!is_int($manager)||$manager<=0||!is_int($now)||$now<=0
        ||!in_array($source,['partner_cabinet','provider_support','provider_api'],true)
        ||!is_array($checks)||($checks['available']??null)!==true
        ||($checks['limits']??null)!==true||($checks['tariff']??null)!==true) llsd_fail('REVIEW_CONFIRMATION');
    return ['schema'=>1,'binding'=>lls1_review_binding($binding),'manager'=>$manager,'confirmed_at'=>$now,'source'=>$source,
        'checks'=>['available'=>true,'limits'=>true,'tariff'=>true]];
}
/* Moscow operating day; confirmation on a later day must be renewed.
 * No global date reset, no automatically cleared order warning.
 */
function lls1_review_day($ts) {
    return (new DateTimeImmutable('@'.$ts))->setTimezone(new DateTimeZone('Europe/Moscow'))->format('Y-m-d');
}
function lls1_review_gate($mode,$flag,$binding,$confirmation,$now,$existingGuards) {
    $out=['allow'=>false,'reason'=>'EXISTING_GUARD','flag'=>true];
    if($existingGuards!==true||!is_int($now)||$now<=0||!is_bool($flag)
        ||!in_array($mode,['NORMAL','DEGRADED','UNSAFE'],true)) return $out;
    if($mode==='UNSAFE') return ['allow'=>false,'reason'=>'UNSAFE','flag'=>true];
    try{$b=lls1_review_binding($binding);}catch(Throwable $e){return ['allow'=>false,'reason'=>'REVIEW_BINDING','flag'=>true];}
    $required=lls1_review_flag($mode,$flag,true);
    if(!$required) return ['allow'=>true,'reason'=>'NORMAL','flag'=>false];
    if(!is_array($confirmation)||($confirmation['schema']??null)!==1
        ||!is_int($confirmation['confirmed_at']??null)||$confirmation['confirmed_at']<=0||$confirmation['confirmed_at']>$now
        ||lls1_review_day($confirmation['confirmed_at'])!==lls1_review_day($now)) return ['allow'=>false,'reason'=>'REVIEW_REQUIRED','flag'=>true];
    try{
        $valid=lls1_review_confirmation($confirmation['binding']??null,$confirmation['manager']??null,$confirmation['confirmed_at'],
            $confirmation['source']??null,$confirmation['checks']??null,true);
    }catch(Throwable $e){return ['allow'=>false,'reason'=>'REVIEW_REQUIRED','flag'=>true];}
    if($valid['binding']!==$b) return ['allow'=>false,'reason'=>'REVIEW_CHANGED','flag'=>true];
    return ['allow'=>true,'reason'=>'REVIEW_CONFIRMED','flag'=>true];
}
