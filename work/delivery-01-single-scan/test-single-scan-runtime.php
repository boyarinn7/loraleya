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
echo "$n RUNTIME MODEL PASS\n";
