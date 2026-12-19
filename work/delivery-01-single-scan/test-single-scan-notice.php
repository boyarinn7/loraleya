<?php
require_once __DIR__.'/single-scan-notice.php';
$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
$t=1800000000;$a=str_repeat('a',64);$b=str_repeat('b',64);
$s=lls1_empty_state();$p=['mode'=>'NORMAL','notice'=>'OK'];
$r=lls1_notice_plan($s,$p,null,$t,$a);ck(!$r['due'],'normal');
$p['notice']='REFRESH_DUE';$d=lls1_notice_plan($s,$p,null,$t,$a);ck($d['due']===['REFRESH_DUE'],'day five');
$done=lls1_notice_finish_record($d['record'],$d['record']['epoch'],'REFRESH_DUE',$a,'SIMULATED');
ck(!lls1_notice_plan($s,$p,$done,$t+1,$b)['due'],'daily throttle');
ck(lls1_notice_plan($s,$p,$done,$t+86400,$b)['due']===['REFRESH_DUE'],'daily repeat');
$p=['mode'=>'UNSAFE','notice'=>'UNVERIFIED'];$s['attempt']['failures']=3;
$q=lls1_notice_plan($s,$p,$done,$t+2,$b);ck($q['due']===['UNVERIFIED','FAILURE_LIMIT'],'unsafe third failure escalation');
ck(!lls1_notice_plan($s,$p,$q['record'],$t+90000,$a)['due'],'no takeover of pending delivery');
$sent=0;$send=function($code)use(&$sent){++$sent;return 'SIMULATED';};
$v=lls1_notice_deliver($q,fn($r)=>false,$send,fn(...$args)=>true);
ck($sent===0&&$v['reservation']==='DENIED','failed reserve no send');
$v=lls1_notice_deliver($q,fn($r)=>true,fn($code)=>throw new RuntimeException('mock channel fails'),fn(...$args)=>true);
ck($v['results']===['UNVERIFIED'=>'FAILED','FAILURE_LIMIT'=>'FAILED'],'failure recorded');
$v=lls1_notice_deliver($q,fn($r)=>true,$send,fn(...$args)=>false);
ck($v['results']['UNVERIFIED']==='FINISH_UNKNOWN','stale finish cannot claim success');
ck(lls1_notice_finish_record($q['record'],$q['record']['epoch'],'UNVERIFIED',$a,'SENT')===null,'owner binding');
$s['published']=['generation'=>$a,'verified_at'=>$t+3,'notice_epoch'=>$b];$s['attempt']['failures']=1;
$p=['mode'=>'DEGRADED','notice'=>'PVZ_REVIEW_REQUIRED'];
$new=lls1_notice_plan($s,$p,$q['record'],$t+4,$a);
ck($new['due']===['PVZ_REVIEW_REQUIRED']&&$new['record']['epoch']!==$q['record']['epoch'],'new incident after success even without OK tick');
ck(lls1_notice_finish_record($new['record'],$q['record']['epoch'],'UNVERIFIED',$b,'SENT')===null,'late finish rejected');
ck(lls1_notice_status()['mail']==='OUT_OF_SCOPE','outside staging no mail');
echo "$n NOTICE MODEL PASS\n";
