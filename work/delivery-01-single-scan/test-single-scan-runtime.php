<?php
require_once __DIR__.'/single-scan-wordpress.php';
$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
$t=str_repeat('a',64);$e=['digest'=>str_repeat('b',64),'source_digest'=>str_repeat('c',64)];
$d=['same'=>false,'added'=>1,'removed'=>0];
$id=lls1_wp_preview_id($t,$d,$e,['B','A'],'A');
ck($id===lls1_wp_preview_id($t,$d,$e,['A','B'],'A'),'order independent tariff preview');
ck($id!==lls1_wp_preview_id($t,array_replace($d,['removed'=>1]),$e,['A','B'],'A'),'delta binding');
ck($id!==lls1_wp_preview_id($t,$d,$e,['A','B'],'B'),'contract binding');
ck($id!==lls1_wp_preview_id(str_repeat('d',64),$d,$e,['A','B'],'A'),'cycle binding');
ck($id!==lls1_wp_preview_id($t,$d,$e,['A','B','C'],'A'),'tariff set binding');
ck(!lls1_wp_scope(),'cannot activate outside WordPress');
ck(lls1_net_retry_after_seconds('25',100)===25,'retry-after seconds reused');
ck(lls1_net_retry_after_seconds('Thu, 01 Jan 1970 00:02:00 GMT',100)===20,'retry-after date reused');
$s=lls1_empty_state();$s['published']=['integrity'=>true,'generation'=>$t,'digest'=>$e['digest'],'count'=>1,'verified_at'=>100,'source'=>$t];
ck(lls1_wp_policy_for_source($s,101,$t)['mode']==='NORMAL','matching account');
ck(lls1_wp_policy_for_source($s,101,$e['digest'])['mode']==='UNSAFE','different account denied');
$s['attempt']=['phase'=>'LOADING','failures'=>0,'started'=>101];
ck(lls1_wp_policy_for_source($s,2000,$t)['mode']==='DEGRADED','expired loading degrades');
echo "$n RUNTIME MODEL PASS\n";
