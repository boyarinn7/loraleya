<?php
// Test the specific independence delta; no real checkout or external effects.
define('ABSPATH','/var/www/test/');$GLOBALS['wpdb']=(object)['base_prefix'=>'wpstg0_'];
function home_url($p){return 'https://loraleya.ru/test/';}function site_url($p){return home_url($p);}
function add_action($name,$callback,$priority,$argc){}
function ll_delivery_r2_verify_checkout($data,$order){return true;}
require __DIR__.'/integration/lora-delivery-order-guard.php';
$n=0;function check($ok,$label){global $n;if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(1);}++$n;echo "PASS $label\n";}
check(!llodg_verify([]),'missing sync module fails independently');
if(true){function llsd_order_generation_ok($data){return $GLOBALS['sync_ok'];}}
$GLOBALS['sync_ok']=false;check(!llodg_verify([]),'unverified generation denied');
$GLOBALS['sync_ok']=1;check(!llodg_verify([]),'nonboolean generation result denied');
$GLOBALS['sync_ok']=true;check(llodg_verify([]),'strict sync and locality proofs required');
define('LLSD_ROLLBACK_HOLD',true);
check(!llodg_verify([]),'rollback hold overrides successful claims');
echo "TOTAL $n PASS\n";
