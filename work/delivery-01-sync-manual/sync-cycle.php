<?php
/** SB-D04 draft: state transitions for a serialized manual update. No hooks. */
require_once __DIR__.'/sync-manifest.php';

function llsd_token($v) {return is_string($v)&&preg_match('/\A[0-9a-f]{64}\z/D',$v)===1;}
function llsd_cycle_new($old,$who,$now,$id) {
    if (!is_int($who)||$who<1||!is_int($now)||$now<1||!llsd_token($id)) llsd_fail('START_FIELDS');
    if ($old!==null && (!is_array($old)||($old['schema']??null)!==1
        ||!in_array($old['phase']??null,['UNVERIFIED','VERIFIED','FAILED'],true)
        ||!array_key_exists('inflight',$old)||$old['inflight']!==null)) llsd_fail('CYCLE_BUSY_OR_UNKNOWN');
    return ['schema'=>1,'phase'=>'UPDATING','stage'=>'PAGES','cycle'=>$id,'operator'=>$who,
        'started'=>$now,'inflight'=>null,'next'=>0,
        'last_verified_full_sync'=>$old['last_verified_full_sync']??null,'generation'=>$old['generation']??null,
        'error'=>null];
}
function llsd_cycle_owner($s,$id,$who) {
    return is_array($s)&&($s['schema']??null)===1&&($s['phase']??null)==='UPDATING'
        &&llsd_token($id)&&($s['cycle']??null)===$id&&is_int($who)&&($s['operator']??null)===$who;
}
function llsd_cycle_claim($s,$id,$who,$page,$request) {
    if (!llsd_cycle_owner($s,$id,$who)||($s['stage']??null)!=='PAGES'
        ||!is_int($page)||$page<0||$page!==$s['next']||$s['inflight']!==null||!llsd_token($request)) llsd_fail('PAGE_NOT_RESERVED');
    $s['inflight']=$request;return $s;
}
function llsd_cycle_is_claim($s,$id,$who,$request) {
    return llsd_cycle_owner($s,$id,$who)&&llsd_token($request)&&($s['inflight']??null)===$request;
}
/* Call only after the native page handler and its writes have stopped. The
 * manifest is produced by observing that page, not supplied by the browser. */
function llsd_cycle_page_done($s,$id,$who,$request,$manifest) {
    if (!llsd_cycle_is_claim($s,$id,$who,$request)||($s['stage']??null)!=='PAGES'
        ||!is_array($manifest)||($manifest['schema']??null)!==1||($manifest['started']??null)!==$s['started']
        ||($manifest['next']??null)!==$s['next']+1) llsd_fail('PAGE_CLAIM_LOST');
    if (($manifest['last']??null)===true&&!llsd_manifest_ready($manifest)) llsd_fail('PAGE_END_NOT_PROVEN');
    $s['inflight']=null;$s['next']=$manifest['next'];
    if ($manifest['last']) $s['stage']='VERIFY';
    return $s;
}
/* Only the owning, already stopped request may call this transition. A
 * missing response/process is NOT a reason to clear its durable reservation. */
function llsd_cycle_page_failed($s,$id,$who,$request,$code) {
    if (!llsd_cycle_is_claim($s,$id,$who,$request)||!is_string($code)||!preg_match('/\A[A-Z0-9_]{1,60}\z/D',$code)) llsd_fail('FAIL_CLAIM_LOST');
    $s['phase']='FAILED';$s['stage']='STOPPED';$s['error']=$code;$s['inflight']=null;
    return $s;
}
// VERIFIED transition is deliberately isolated in sync-double-scan.php and
// requires the approved double-scan and final DB comparison.

// Recovery never resumes an interrupted mutation or certifies existing rows.
// The proof flag is provided only by the separately authorized host procedure;
// it is NOT inferred from elapsed time or a free MySQL mutex.
function llsd_cycle_abandon($s,$cycle,$request,$quiescent){
    if($quiescent!==true||!is_array($s)||($s['schema']??null)!==1||($s['phase']??null)!=='UPDATING'
        ||!llsd_token($cycle)||($s['cycle']??null)!==$cycle||!array_key_exists('inflight',$s)
        ||$s['inflight']!==$request||($request!==null&&!llsd_token($request)))llsd_fail('RECOVERY_NOT_AUTHORIZED');
    $s['phase']='FAILED';$s['stage']='STOPPED';$s['error']='OPERATOR_ABANDONED';$s['inflight']=null;
    return $s;
}

// Separate rollback invalidation, only with host quiescence and exact revision.
function llsd_rollback_invalidate($s,$revision,$quiescent){
    if($quiescent!==true||!is_array($s)||($s['schema']??null)!==1||!llsd_token($revision)||($s['revision']??null)!==$revision
        ||!array_key_exists('inflight',$s)||$s['inflight']!==null)llsd_fail('RECOVERY_NOT_AUTHORIZED');
    $s['phase']='FAILED';$s['stage']='STOPPED';$s['error']='ROLLBACK_INVALIDATED';return $s;
}
