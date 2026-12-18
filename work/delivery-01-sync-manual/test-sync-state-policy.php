<?php
require __DIR__.'/sync-state-policy.php';

$now = 2000000000;
$generation = str_repeat('a',64);
$good = ['schema'=>1,'phase'=>'VERIFIED','last_verified_full_sync'=>$now,'generation'=>$generation];
$n = 0;
function check($ok,$label) {
    global $n;
    if (!$ok) { fwrite(STDERR,"FAIL $label\n"); exit(1); }
    ++$n; echo "PASS $label\n";
}
function status_is($s,$now,$allow,$notice) {
    $p=llsd_policy($s,$now);
    return $p['allow']===$allow && $p['notice']===$notice && ($allow || $p['generation']===null);
}
check(status_is(null,$now,false,'UNVERIFIED'),'absent state blocks');
check(status_is([],$now,false,'UNVERIFIED'),'unknown schema blocks');
check(status_is(array_replace($good,['schema'=>'1']),$now,false,'UNVERIFIED'),'wrong schema type blocks');
check(status_is(array_replace($good,['phase'=>'UNVERIFIED']),$now,false,'UNVERIFIED'),'unproven starting directory blocks');
check(status_is(array_replace($good,['phase'=>'UPDATING']),$now,false,'UPDATING'),'refresh blocks even with recent verified date');
check(status_is(array_replace($good,['phase'=>'FAILED']),$now,false,'FAILED'),'failed refresh blocks despite recent date');
check(status_is(array_replace($good,['generation'=>'']),$now,false,'UNVERIFIED'),'missing generation blocks');
check(status_is(array_replace($good,['last_verified_full_sync'=>0]),$now,false,'UNVERIFIED'),'zero date blocks');
check(status_is(array_replace($good,['last_verified_full_sync'=>(string)$now]),$now,false,'UNVERIFIED'),'noncanonical date blocks');
check(status_is(array_replace($good,['last_verified_full_sync'=>$now+1]),$now,false,'UNVERIFIED'),'future date blocks');
check(status_is($good,$now,true,'OK'),'verified current state allowed');
check(status_is($good,$now+5*86400-1,true,'OK'),'one second before five days');
check(status_is($good,$now+5*86400,true,'REFRESH_DUE'),'warning begins at five days');
check(status_is($good,$now+7*86400-1,true,'REFRESH_DUE'),'one second before seven days');
check(status_is($good,$now+7*86400,false,'EXPIRED'),'block at seven days');
check(llsd_matches_generation($good,$now,$generation),'current generation accepted');
check(!llsd_matches_generation($good,$now,str_repeat('b',64)),'old generation rejected');
check(!llsd_matches_generation($good,$now+7*86400,$generation),'no old quote accepted after expiry');
check(!llsd_matches_generation(array_replace($good,['phase'=>'UPDATING']),$now,$generation),'no old quote accepted during refresh');
echo "TOTAL $n PASS\n";
