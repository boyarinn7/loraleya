<?php
// Local model tests only. No WordPress boot, database, orders, network or payment.
define('ABSPATH','/var/www/test/');
$GLOBALS['wpdb']=(object)['base_prefix'=>'wpstg0_'];
function home_url($p){return 'https://loraleya.ru/test/';}
function site_url($p){return home_url($p);}
function add_action($name,$callback,$priority,$argc){$GLOBALS['hooks'][$name]=[$callback,$priority,$argc];}
class StubSession {public $methods=[];function get($key,$default){return $this->methods;}}
function WC(){return $GLOBALS['wc'];}
$GLOBALS['wc']=(object)['session'=>new StubSession()];
class WC_Order {public $methods=[];public $meta='';function get_items($type){return array_map(fn($m)=>new StubItem($m),$this->methods);}function get_meta($key){return $this->meta;}}
class StubItem {private $m;function __construct($m){$this->m=$m;}function get_method_id(){return $this->m;}}
class StubErrors {public $errors=[];function add($code,$msg,$data){$this->errors[]=$code;}}
require __DIR__.'/lora-delivery-order-guard.php';
$n=0;function check($label,$ok){global $n;if(!$ok)throw new Exception('FAIL '.$label);echo "PASS $label\n";$n++;}
function validate($session,$submitted){WC()->session->methods=$session;$e=new StubErrors();llodg_validate(['shipping_method'=>$submitted],$e);return count($e->errors)>0;}
function blocked($session,$submitted,$actual,$meta=''){WC()->session->methods=$session;$o=new WC_Order();$o->methods=$actual;$o->meta=$meta;try{llodg_before_save($o,['shipping_method'=>$submitted]);return false;}catch(RuntimeException $e){return true;}}
$f='fivepost_shipping_method:pickup';$m='ll_cdek';
check('independent hooks',count($GLOBALS['hooks'])===4);
check('missing verifier denies',validate([$f],[$f]));
check('omitted client field denies',validate([$f],[]));
check('client method mismatch denies',validate([$f],[$m]));
check('submitted fivepost denies',validate([$m],[$f]));
check('manual route preserved',!validate([$m],[$m]));
$manual='ll_cdek:manager';check('normal actual manual carrier accepted',!validate([$manual],[$manual]));
$_POST['fivepost_point_id']='old-point';check('stale manual point rejected during validation',validate([$manual],[$manual]));unset($_POST['fivepost_point_id']);
$_POST['fivepost_point_zone']='3';check('stale manual zone rejected before save',blocked([$manual],[$manual],['ll_cdek']));unset($_POST['fivepost_point_zone']);
check('native NoPoint marker is permitted',!blocked([$manual],[$manual],['ll_cdek'],'NoPoint'));
check('manual order with stale stored metadata denied',blocked([$manual],[$manual],['ll_cdek'],'point-id'));

WC()->session->methods=[$f];
try { llodg_block_unimplemented_store_api(new WC_Order()); $blocked=false; } catch(RuntimeException $e) { $blocked=true; }
check('unsupported store API fivepost blocked',$blocked);
WC()->session->methods=[$m];
llodg_block_unimplemented_store_api(new WC_Order());
check('manual store API preserved',true);
check('actual order line denies',blocked([],[],['fivepost_shipping_method']));
check('order metadata denies',blocked([],[],[],'fivepost'));
check('manual order not blocked',!blocked([$m],[$m],[$m]));
check('mixed packages deny without verifier',blocked([$m,$f],[$m,$f],[$m,$f]));
check('exact method boundary',!llodg_is_fivepost('fivepost_shipping_method_fake'));
// Define the adapter callback only now, to test the missing dependency above.
if(true){function ll_delivery_r2_verify_checkout($data,$order){if($GLOBALS['mode']==='throw')throw new Exception('simulated failure');return $GLOBALS['mode'];}}
$GLOBALS['mode']='throw';check('verifier exception denies',validate([$f],[$f]));
$GLOBALS['mode']=1;check('truthy nonboolean denies',validate([$f],[$f]));
$GLOBALS['mode']=false;check('verifier rejection denies',blocked([$f],[$f],[$f]));
$GLOBALS['mode']=true;check('strict approval passes guard only',!validate([$f],[$f]));
echo "TOTAL $n PASS\n";
