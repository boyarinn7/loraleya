<?php
/** SB-D04 single-scan core, no WordPress hooks or live writes.
 * A published proof is distinct from the latest loading attempt.
 * The caller must bind proof to the actual live table and its transaction.
 */
require_once __DIR__.'/../delivery-01-sync-manual/sync-manifest.php';

function lls1_hash($v) {
    return is_string($v) && preg_match('/\A[0-9a-f]{64}\z/D',$v)===1;
}
function lls1_policy($s,$now) {
    $out=['mode'=>'UNSAFE','allow'=>false,'generation'=>null,'age'=>null,'notice'=>'UNVERIFIED','flag'=>false];
    if (!is_int($now)||$now<=0||!is_array($s)||($s['schema']??null)!==2) return $out;
    $p=$s['published']??null;$a=$s['attempt']??null;
    if (!is_array($p)||($p['integrity']??null)!==true||!lls1_hash($p['generation']??null)
        ||!lls1_hash($p['digest']??null)||!is_int($p['count']??null)||$p['count']<=0
        ||!is_int($p['verified_at']??null)||$p['verified_at']<=0||$p['verified_at']>$now
        ||!is_array($a)||!in_array($a['phase']??null,['IDLE','LOADING','FAILED'],true)
        ||!is_int($a['failures']??null)||$a['failures']<0
        ||($a['phase']==='FAILED'&&$a['failures']===0)
        ||($a['phase']==='IDLE'&&$a['failures']!==0)) return $out;
    $age=$now-$p['verified_at'];$stalled=$a['phase']==='LOADING'&&is_int($a['started']??null)&&$now-$a['started']>=1800;
    $degraded=$age>=7*86400||$a['failures']>0||$stalled;
    return ['mode'=>$degraded?'DEGRADED':'NORMAL','allow'=>true,'generation'=>$p['generation'],
        'age'=>$age,'notice'=>$degraded?'PVZ_REVIEW_REQUIRED':($age>=5*86400?'REFRESH_DUE':'OK'),
        'flag'=>$degraded];
}
function lls1_empty_state() {
    return ['schema'=>2,'published'=>null,'attempt'=>['phase'=>'IDLE','failures'=>0]];
}
/* Only a stopped, owned attempt may transition. Ownership/CAS checked externally. */
function lls1_begin($s) {
    if (($s['schema']??null)!==2||!in_array($s['attempt']['phase']??null,['IDLE','FAILED'],true)) llsd_fail('ATTEMPT_STATE');
    $s['attempt']['phase']='LOADING';return $s;
}
function lls1_failed($s) {
    if (($s['schema']??null)!==2||($s['attempt']['phase']??null)!=='LOADING'
        ||!is_int($s['attempt']['failures']??null)||$s['attempt']['failures']<0) llsd_fail('ATTEMPT_STATE');
    $s['attempt']=['phase'=>'FAILED','failures'=>min(1000000,$s['attempt']['failures']+1)];
    return $s;
}
/* Do not rely on per-row date_sync for the unchanged-set case. The new
 * independent verified_at is only assigned after complete source and DB proof.
 * Runtime still validates original row timestamps and vendor date semantics.
 */
function lls1_index($projections) {
    if (!is_iterable($projections)) llsd_fail('DB_ROW_INVALID');
    $index=[];
    foreach ($projections as $row) {
        if (!is_array($row)) llsd_fail('DB_ROW_INVALID');
        $id=llsd_uuid($row['id']??null);
        if (isset($index[$id])) llsd_fail('DB_EXTRA_OR_DUPLICATE');
        $index[$id]=llsd_fingerprint($row);
    }
    return $index;
}
function lls1_evidence($manifest,$projections) {
    if (!llsd_manifest_ready($manifest)) llsd_fail('CYCLE_INCOMPLETE');
    $index=lls1_index($projections);$expected=$manifest['expected'];
    if (count($index)!==count($expected)) llsd_fail('DB_COUNT_MISMATCH');
    foreach ($expected as $id=>$hash) {
        if (!lls1_hash($hash)||!isset($index[$id])||!hash_equals($hash,$index[$id])) llsd_fail('DB_FIELDS_MISMATCH');
    }
    return ['digest'=>llsd_fingerprint($index),'source_digest'=>llsd_fingerprint($manifest['seen']),
        'count'=>count($index),'pages'=>$manifest['total_pages'],'source_count'=>$manifest['total_elements']];
}
function lls1_delta($old,$new) {
    $a=lls1_index($old);$b=lls1_index($new);$changed=0;
    foreach ($b as $id=>$hash) if (isset($a[$id])&&!hash_equals($a[$id],$hash)) $changed++;
    return ['added'=>count(array_diff_key($b,$a)),'removed'=>count(array_diff_key($a,$b)),
        'changed'=>$changed,'old_count'=>count($a),'new_count'=>count($b),
        'same'=>llsd_fingerprint($a)===llsd_fingerprint($b)];
}
/* Generation changes only when the effective set changes. No caller may
 * publish this returned state independently of the verified directory.
 */
function lls1_success($s,$evidence,$generation,$now) {
    if (($s['schema']??null)!==2||($s['attempt']['phase']??null)!=='LOADING'
        ||!lls1_hash($evidence['digest']??null)||!lls1_hash($evidence['source_digest']??null)
        ||!is_int($evidence['count']??null)||$evidence['count']<=0
        ||!is_int($evidence['pages']??null)||$evidence['pages']<=0
        ||!is_int($evidence['source_count']??null)||$evidence['source_count']<$evidence['count']
        ||!lls1_hash($generation)||!is_int($now)||$now<=0) llsd_fail('PUBLICATION_EVIDENCE');
    $prior=$s['published']??null;
    if (is_array($prior)&&is_int($prior['verified_at']??null)&&$now<$prior['verified_at']) llsd_fail('PUBLICATION_TIME');
    if (is_array($prior)&&($prior['integrity']??null)===true&&lls1_hash($prior['generation']??null)) {
        $same=($prior['digest']??null)===$evidence['digest'];
        if (($generation===$prior['generation'])!==$same) llsd_fail('PUBLICATION_GENERATION');
    }
    $p=['integrity'=>true,'generation'=>$generation,'digest'=>$evidence['digest'],'count'=>$evidence['count'],'verified_at'=>$now];
    if(array_key_exists('source',$s['attempt'])){if(!lls1_hash($s['attempt']['source']))llsd_fail('PUBLICATION_SOURCE');$p['source']=$s['attempt']['source'];}
    // Conservative high-water mark: an order outstanding when a degraded
    // period ended still requires individual review, even after global recovery.
    $cutoff=$s['review_cutoff']??0;
    if(!is_int($cutoff)||$cutoff<0||$cutoff>$now)llsd_fail('REVIEW_CUTOFF');
    if(lls1_policy($s,$now)['mode']!=='NORMAL')$cutoff=$now;
    return ['schema'=>2,'published'=>$p,'attempt'=>['phase'=>'IDLE','failures'=>0],'review_cutoff'=>$cutoff];
}
/* Invalidation of local integrity is different from network failure. */
function lls1_unsafe($s) {
    if (($s['schema']??null)!==2) llsd_fail('STATE_SCHEMA');
    if (is_array($s['published']??null)) $s['published']['integrity']=false;
    return $s;
}
