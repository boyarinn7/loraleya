<?php
require_once __DIR__.'/single-scan-notice.php';
$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
$t=1800000000;
$s=lls1_empty_state();$p=['mode'=>'NORMAL','notice'=>'OK'];
ck(lls1_notice_due($s,$p,null,$t)===null,'normal');
$p['notice']='REFRESH_DUE';$d=lls1_notice_due($s,$p,null,$t);
ck($d['code']==='REFRESH_DUE','five-day reminder');
ck(lls1_notice_due($s,$p,$d['record'],$t+1)===null,'throttle');
ck(lls1_notice_due($s,$p,$d['record'],$t+86400)!==null,'next day');
$p=['mode'=>'DEGRADED','notice'=>'PVZ_REVIEW_REQUIRED'];$s['attempt']['failures']=1;
$f=lls1_notice_due($s,$p,$d['record'],$t+1);
ck($f['code']==='PVZ_REVIEW_REQUIRED','first failure immediate');
$s['attempt']['failures']=3;$q=lls1_notice_due($s,$p,$f['record'],$t+2);
ck($q['code']==='FAILURE_LIMIT','third failed cycle escalates');
ck(lls1_notice_due($s,$p,$q['record'],$t+3)===null,'no repeated escalation');
$p=['mode'=>'UNSAFE','notice'=>'UNVERIFIED'];ck(lls1_notice_due($s,$p,$q['record'],$t+3)['code']==='UNVERIFIED','unsafe');
ck(lls1_notice_probe($t)['pass'],'synthetic sender path');
ck(lls1_notice_status()['mail']==='OUT_OF_SCOPE','no live mail outside staging');
echo "$n NOTICE MODEL PASS\n";
