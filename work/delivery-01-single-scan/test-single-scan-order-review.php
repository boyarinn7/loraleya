<?php
require_once __DIR__.'/single-scan-order-review.php';
$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
function reject($f){try{$f();}catch(DomainException $e){ck($e->getMessage()==='REVIEW_CONFIRMATION','confirmation rejected');return;}throw new RuntimeException('expected reject');}
$t=strtotime('2026-12-19T10:00:00+03:00');
$b=['order_id'=>101,'uuid'=>'12345678-0000-0000-0000-000000000001','zone'=>'3','conditions'=>str_repeat('a',64),'review_revision'=>str_repeat('b',64)];
$checks=['available'=>true,'limits'=>true,'tariff'=>true];
ck(lls1_review_flag('DEGRADED',false,true),'existing unsent flagged');
ck(!lls1_review_flag('DEGRADED',false,false),'already sent unaffected');
ck(lls1_review_flag('NORMAL',true,true),'global success does not erase flag');
ck(lls1_review_gate('NORMAL',false,$b,null,$t,true)['allow'],'normal order');
ck(!lls1_review_gate('DEGRADED',false,$b,null,$t,true)['allow'],'flag cannot be omitted');
ck(!lls1_review_gate('NORMAL',true,$b,null,$t,true)['allow'],'sticky order blocked');
reject(fn()=>lls1_review_confirmation($b,1,$t,'partner_cabinet',$checks,false));
reject(fn()=>lls1_review_confirmation($b,1,$t,'partner_cabinet',array_replace($checks,['tariff'=>false]),true));
reject(fn()=>lls1_review_confirmation($b,1,$t,'official_map',$checks,true));
$c=lls1_review_confirmation($b,9,$t,'provider_support',$checks,true);
ck(lls1_review_gate('DEGRADED',true,$b,$c,$t+60,true)['allow'],'manager confirmed');
ck(lls1_review_gate('NORMAL',true,$b,$c,$t+60,true)['allow'],'individual resolution');
foreach(['uuid'=>'12345678-0000-0000-0000-000000000002','zone'=>'4','conditions'=>str_repeat('c',64),'review_revision'=>str_repeat('d',64),'order_id'=>102] as $k=>$v)
    ck(!lls1_review_gate('DEGRADED',true,array_replace($b,[$k=>$v]),$c,$t+60,true)['allow'],'changed '.$k);
ck(!lls1_review_gate('DEGRADED',true,$b,$c,$t+86400,true)['allow'],'next day renewal');
ck(!lls1_review_gate('DEGRADED',true,$b,$c,$t-1,true)['allow'],'future confirmation');
ck(!lls1_review_gate('DEGRADED',true,$b,$c,$t+60,false)['allow'],'existing guards cannot be bypassed');
ck(!lls1_review_gate('UNSAFE',true,$b,$c,$t+60,true)['allow'],'unsafe not bypassed');
echo "$n REVIEW PASS\n";
