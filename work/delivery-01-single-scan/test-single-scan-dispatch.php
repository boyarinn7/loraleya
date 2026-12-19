<?php
require_once __DIR__.'/single-scan-dispatch.php';
$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
function reject($f){try{$f();}catch(DomainException $e){ck(true,$e->getMessage());return;}throw new RuntimeException('expected reject');}
$t=strtotime('2026-12-19T10:00:00+03:00');$g=str_repeat('a',64);
$s=['order_id'=>101,'uuid'=>'12345678-0000-0000-0000-000000000001','zone'=>'3','total'=>'5000','items'=>['a'=>1]];
$f=['order_id'=>'101','package_weight'=>'01.500','package_length'=>'40','package_width'=>'30','package_height'=>'20','ptype'=>'1','wh'=>'2'];
$r=['generation'=>$g,'mode'=>'DEGRADED','source'=>$g,'verified_at'=>$t-5,'review_cutoff'=>0,'failures'=>1];
$b=lls1_dispatch_binding($s,$f,$r);
ck(lls1_dispatch_form($f)['package_weight']==='1.5','decimal canonical');
ck($b===lls1_dispatch_binding($s,array_replace($f,['package_weight'=>'1.5']),$r),'equivalent numeric value');
foreach(['0','-1','1e3','1,5','1.0001',[]] as $x)reject(fn()=>lls1_dispatch_form(array_replace($f,['package_weight'=>$x])));
reject(fn()=>lls1_dispatch_binding($s,array_replace($f,['order_id'=>102]),$r));
$c=lls1_review_confirmation($b,7,$t,'provider_support',['available'=>true,'limits'=>true,'tariff'=>true],true);
ck(lls1_review_gate('DEGRADED',true,$b,$c,$t+1,true)['allow'],'confirmed actual conditions');
foreach(['package_weight'=>'2','package_length'=>'41','package_width'=>'31','package_height'=>'21','ptype'=>'2','wh'=>'3'] as $k=>$v)
 ck(!lls1_review_gate('DEGRADED',true,lls1_dispatch_binding($s,array_replace($f,[$k=>$v]),$r),$c,$t+1,true)['allow'],'changed '.$k);
foreach(['total'=>'5100','items'=>['a'=>2],'zone'=>'4','uuid'=>'12345678-0000-0000-0000-000000000002'] as $k=>$v)
 ck(!lls1_review_gate('DEGRADED',true,lls1_dispatch_binding(array_replace($s,[$k=>$v]),$f,$r),$c,$t+1,true)['allow'],'changed order '.$k);
ck(!lls1_review_gate('DEGRADED',true,lls1_dispatch_binding($s,$f,array_replace($r,['failures'=>2])),$c,$t+1,true)['allow'],'new failure invalidates');
ck(!lls1_review_gate('NORMAL',true,lls1_dispatch_binding($s,$f,array_replace($r,['mode'=>'NORMAL','review_cutoff'=>$t+1])),$c,$t+1,true)['allow'],'new recovery invalidates');
ck(lls1_dispatch_is_order_route('https://api-omni.x5.ru/api/v3/orders'),'actual route');
ck(lls1_dispatch_is_order_route('https://api-preprod-omni.x5.ru/api/v1/createOrder'),'legacy route');
ck(!lls1_dispatch_is_order_route('https://api-omni.x5.ru/api/v1/pickuppoints/query'),'read remains allowed');
ck(!lls1_dispatch_is_order_route('https://example.com/api/v3/orders'),'unrelated URL');
ck(!lls1_wp_scope(),'not live');
echo "$n DISPATCH MODEL PASS\n";
