<?php
require_once __DIR__.'/single-scan-order-flags.php';
$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
$g=str_repeat('a',64);$t=1800000001;
$p=['allow'=>true,'mode'=>'NORMAL','generation'=>$g];
$c=lls1_checkout_model($p,$t);
ck($c['deadline']>$t&&$c['deadline']-$t<=1800,'short quote lifetime');
ck(lls1_checkout_model($p,$t+1)===$c,'stable revalidation');
ck(lls1_checkout_model($p,$c['deadline'])!==$c,'expired bucket');
ck(lls1_checkout_model(array_replace($p,['mode'=>'DEGRADED']),$t)['generation']===$g,'degraded allowed');
ck(lls1_checkout_model(array_replace($p,['allow'=>false]),$t)===null,'unsafe denied');
ck(lls1_checkout_model(array_replace($p,['generation'=>str_repeat('b',64)]),$t)!==$c,'changed generation');
ck(lls1_order_flag_model('DEGRADED',false,true,$t,0),'unsent red');
ck(lls1_order_flag_model('NORMAL',false,true,$t,$t),'past degraded orders remain red');
ck(!lls1_order_flag_model('NORMAL',false,true,$t+1,$t),'new normal orders');
ck(lls1_order_flag_model('NORMAL',true,true,$t+1,$t),'sticky flag');
ck(!lls1_order_flag_model('DEGRADED',true,false,$t,0),'sent not flagged');
ck(lls1_order_flag_model('UNSAFE',false,true,$t,0),'unsafe warning');
ck(lls1_order_flag_model('NORMAL',false,true,null,0),'unknown date warning');
$e=['digest'=>$g,'source_digest'=>$g,'count'=>1,'source_count'=>1,'pages'=>1];
$s=lls1_success(lls1_begin(lls1_empty_state()),$e,$g,$t);
ck($s['review_cutoff']===$t,'initial recovery conservative');
$s=lls1_success(lls1_begin(lls1_failed(lls1_begin($s))),$e,$g,$t+100);
ck($s['review_cutoff']===$t+100,'recovery cutoff preserved');
$s=lls1_success(lls1_begin($s),$e,$g,$t+200);
ck($s['review_cutoff']===$t+100,'normal update does not clear flag');
ck(lls1_checkout_context()===null,'not active outside staging');
echo "$n CHECKOUT MODEL PASS\n";
