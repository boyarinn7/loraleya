<?php
require __DIR__.'/sync-double-scan.php';require __DIR__.'/sync-state-policy.php';
$n=0;function check($ok,$label){global $n;if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(1);}++$n;echo "PASS $label\n";}
function rejects($fn,$code,$label){try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$label);return;}check(false,$label);}
function point($i,$rate=true){return ['id'=>sprintf('00000000-0000-0000-0000-%012d',$i),'region'=>'R','status'=>'ACTIVE','maxWeight'=>100,'rate'=>$rate?[['zone'=>3,'value'=>123.45]]:[]];}
function project($p){return $p;}
function scan($points){$m=llsd_manifest_new(2,100);foreach(array_chunk($points,2) as $i=>$chunk){$p=['number'=>$i,'totalPages'=>(int)ceil(count($points)/2),'totalElements'=>count($points),'numberOfElements'=>count($chunk),'first'=>$i===0,'last'=>$i===(int)ceil(count($points)/2)-1,'content'=>$chunk];$m=llsd_manifest_page($m,$i,$p,'project');}return $m;}
$points=[point(1),point(2,false),point(3)];$a=scan($points);$b=scan(array_reverse($points));
$rows=[['projection'=>point(1),'date_sync_utc'=>101],['projection'=>point(3),'date_sync_utc'=>102]];
check(llsd_double_evidence($a,$b,$rows,105)['criterion']==='SB_DOUBLE_SCAN_2026_12_18','same sets despite page order');
foreach(['region'=>'OTHER','status'=>'INACTIVE','maxWeight'=>50,'rate'=>[]] as $k=>$v){$other=$points;$other[0][$k]=$v;rejects(fn()=>llsd_double_evidence($a,scan($other),$rows,105),'DOUBLE_MISMATCH','different '.$k);}
$other=$points;$other[0]['rate'][0]['value']=0;rejects(fn()=>llsd_double_evidence($a,scan($other),$rows,105),'DOUBLE_MISMATCH','tariff differs');
$other=$points;$other[1]=point(4,false);rejects(fn()=>llsd_double_evidence($a,scan($other),$rows,105),'DOUBLE_MISMATCH','UUID differs even without tariff');
rejects(fn()=>llsd_double_evidence($a,llsd_manifest_new(2,100),$rows,105),'DOUBLE_INCOMPLETE','incomplete B');
rejects(fn()=>llsd_double_evidence($a,$b,[$rows[0]],105),'DB_MISSING','DB missing after matching scans');
$cycle=str_repeat('a',64);$req=str_repeat('b',64);$gen=str_repeat('c',64);
$s=llsd_cycle_new(null,6,100,$cycle);$s['stage']='VERIFY';$s=llsd_cycle_verify_claim($s,$cycle,6,$req);
check(!llsd_policy($s,105)['allow'],'checkout remains blocked during verification');
rejects(fn()=>llsd_cycle_verify_claim($s,$cycle,6,$gen),'VERIFY_NOT_RESERVED','second verify denied');
rejects(fn()=>llsd_cycle_publish($s,$cycle,6,$gen,$gen,$a,$b,$rows,105),'VERIFY_CLAIM_LOST_OR_EXPIRED','wrong verification owner denied');
rejects(fn()=>llsd_cycle_publish($s,$cycle,6,$req,$gen,$a,$b,$rows,1901),'VERIFY_CLAIM_LOST_OR_EXPIRED','cycle deadline enforced');
$done=llsd_cycle_publish($s,$cycle,6,$req,$gen,$a,$b,$rows,105);
check(llsd_policy($done,105)['allow']&&$done['generation']===$gen&&$done['last_verified_full_sync']===105,'only successful double comparison publishes generation');
check($s['last_verified_full_sync']===null,'original prior state immutable');
echo "TOTAL $n PASS\n";
