<?php
/** SB-approved double scan criterion. Does not itself fetch or write data. */
require_once __DIR__.'/sync-cycle.php';

function llsd_double_evidence($a,$b,$rows,$ended) {
    if (!llsd_manifest_ready($a)||!llsd_manifest_ready($b)||$a['started']!==$b['started']||$a['page_size']!==$b['page_size']) llsd_fail('DOUBLE_INCOMPLETE');
    if ($a['total_elements']!==$b['total_elements']||$a['total_pages']!==$b['total_pages']
        ||!hash_equals(llsd_fingerprint($a['seen']),llsd_fingerprint($b['seen']))
        ||!hash_equals(llsd_fingerprint($a['expected']),llsd_fingerprint($b['expected']))) llsd_fail('DOUBLE_MISMATCH');
    $e=llsd_manifest_db_evidence($a,$rows,$ended);
    $e['criterion']='SB_DOUBLE_SCAN_2026_12_18';
    return $e;
}
function llsd_cycle_verify_claim($s,$id,$who,$request) {
    if (!llsd_cycle_owner($s,$id,$who)||($s['stage']??null)!=='VERIFY'||$s['inflight']!==null||!llsd_token($request)) llsd_fail('VERIFY_NOT_RESERVED');
    $s['inflight']=$request;return $s;
}
// A stopped read-only B request may be retried, at most twice per page.
// No A retry, no timeout takeover, no certification, no manifest mutation.
function llsd_verify_retry_delay($s,$now){
    $when=$s['b_retry_not_before']??0;
    if(!is_int($when)||!is_int($now))llsd_fail('VERIFY_RETRY_STATE');
    return max(0,$when-$now);
}
// Enforced on the server across both passes, including resumed browser sessions.
function llsd_page_wait($s,$now){
    $when=$s['page_not_before']??0;
    if(!is_int($when)||$when<0||!is_int($now))llsd_fail('PAGE_PACING_STATE');
    return max(0,$when-$now);
}
function llsd_verify_retry($s,$id,$who,$request,$code,$now,$retry_after=null){
    if(!llsd_cycle_is_claim($s,$id,$who,$request)||($s['stage']??null)!=='VERIFY'
        ||!in_array($code,['READONLY_HTTP_429','READONLY_HTTP_500','READONLY_HTTP_502','READONLY_HTTP_503','READONLY_HTTP_504'],true))return null;
    $attempt=$s['b_retry_count']??0;
    if(!is_int($attempt)||$attempt<0||$attempt>=2||!is_int($now)||$now<$s['started'])return null;
    if($retry_after!==null&&(!is_int($retry_after)||$retry_after<0))return null;
    $delay=max($attempt===0?15:45,$retry_after??0);
    if($delay >= $s['started']+1800-$now)return null;
    $s['b_retry_count']=$attempt+1;$s['b_retry_not_before']=$now+$delay;
    $s['inflight']=null;$s['error']=$code;
    return $s;
}
/* Must be called under the committed verification reservation, after reading
 * both independently stored manifests and the complete active DB projection.
 * No caller-supplied success flag. Persist returned state with exact-byte CAS. */
function llsd_cycle_publish($s,$id,$who,$request,$generation,$a,$b,$rows,$now) {
    if (!llsd_cycle_is_claim($s,$id,$who,$request)||($s['stage']??null)!=='VERIFY'||!llsd_token($generation)
        ||$generation===($s['generation']??null)||!is_int($now)||$now<$s['started']||$now-$s['started']>1800
        ||($a['started']??null)!==$s['started']) llsd_fail('VERIFY_CLAIM_LOST_OR_EXPIRED');
    $e=llsd_double_evidence($a,$b,$rows,$now);
    $s['phase']='VERIFIED';$s['stage']='DONE';$s['inflight']=null;$s['last_verified_full_sync']=$now;
    $s['generation']=$generation;$s['evidence']=$e;$s['error']=null;
    return $s;
}
