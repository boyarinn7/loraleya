<?php
require_once __DIR__.'/single-scan-core.php';
$n=0;
function ck($v,$name) {global $n;if (!$v) throw new RuntimeException($name);$n++;}
function rejects($fn,$code) {try {$fn();} catch (DomainException $e) {ck($e->getMessage()===$code,$code);return;}throw new RuntimeException('expected '.$code);}
$t=1800000000;$g=str_repeat('a',64);$g2=str_repeat('b',64);
$id='12345678-0000-0000-0000-000000000001';$id2='12345678-0000-0000-0000-000000000002';
$a=['id'=>$id,'region'=>'Moscow','rate'=>1];$b=['id'=>$id2,'region'=>'Tver','rate'=>2];
$m=llsd_manifest_new(2,$t);
$page=['number'=>0,'totalPages'=>1,'totalElements'=>2,'numberOfElements'=>2,'first'=>true,'last'=>true,
    'content'=>[['id'=>$id,'rate'=>[1]],['id'=>$id2,'rate'=>[2]]]];
$m=llsd_manifest_page($m,0,$page,fn($p)=>$p['id']===$id?$a:$b);
$e=lls1_evidence($m,[$a,$b]);
ck($e['count']===2&&$e['pages']===1,'full evidence');
ck($e===lls1_evidence($m,[$b,$a]),'order independent');
rejects(fn()=>lls1_evidence($m,[$a]),'DB_COUNT_MISMATCH');
rejects(fn()=>lls1_evidence($m,[$a,$a]),'DB_EXTRA_OR_DUPLICATE');
rejects(fn()=>lls1_evidence($m,[$a,array_replace($b,['rate'=>3])]),'DB_FIELDS_MISMATCH');
rejects(fn()=>lls1_evidence(llsd_manifest_new(2,$t),[$a]),'CYCLE_INCOMPLETE');
ck(lls1_delta([$a,$b],[$b,$a])['same'],'unchanged');
$d=lls1_delta([$a,$b],[array_replace($a,['rate'=>3])]);
ck($d['removed']===1&&$d['changed']===1&&!$d['same'],'delta');
$s=lls1_empty_state();ck(lls1_policy($s,$t)['mode']==='UNSAFE','initial blocked');
$s=lls1_begin($s);ck(lls1_policy($s,$t)['mode']==='UNSAFE','initial loading blocked');
$s=lls1_success($s,$e,$g,$t);
ck(lls1_policy($s,$t)['mode']==='NORMAL','verified');
ck(lls1_policy($s,$t+5*86400)['notice']==='REFRESH_DUE','5 days');
ck(lls1_policy($s,$t+7*86400)['mode']==='DEGRADED','7 days allowed with flag');
$loading=lls1_begin($s);
ck(lls1_policy($loading,$t+10)['allow'],'old proof during read');
$failed=lls1_failed($loading);
ck($failed['published']===$s['published'],'failure preserves proof');
ck(lls1_policy($failed,$t+10)['flag'],'failure flags orders immediately');
ck(lls1_policy(lls1_begin($failed),$t+11)['mode']==='DEGRADED','retry keeps degraded');
$failed2=lls1_failed(lls1_begin($failed));
ck($failed2['attempt']['failures']===2,'second failure');
$again=lls1_success(lls1_begin($failed2),$e,$g,$t+12);
ck($again['attempt']['failures']===0&&$again['published']['verified_at']===$t+12,'success resets count');
ck(lls1_policy($again,$t+12)['mode']==='NORMAL','normal restored');
rejects(fn()=>lls1_success(lls1_begin($again),$e,$g2,$t+13),'PUBLICATION_GENERATION');
$changed=$e;$changed['digest']=str_repeat('c',64);
rejects(fn()=>lls1_success(lls1_begin($again),$changed,$g,$t+13),'PUBLICATION_GENERATION');
ck(lls1_success(lls1_begin($again),$changed,$g2,$t+13)['published']['generation']===$g2,'changed generation');
ck(!lls1_policy(lls1_unsafe($again),$t+13)['allow'],'local damage blocks');
ck(!lls1_policy($again,$t-1)['allow'],'future proof blocks');
rejects(fn()=>lls1_begin($loading),'ATTEMPT_STATE');
rejects(fn()=>lls1_failed($s),'ATTEMPT_STATE');
echo "$n PASS\n";
