<?php
// Isolated database only. Exercise the generated context, reserve hook and
// actual MySQL lock on two connections. No WordPress or merchant data.
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(64);
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
function pairConnection(){
    $socket=getenv('REVIEW_LOCAL_SOCKET');
    if($socket)return new mysqli('localhost',get_current_user(),'',null,0,$socket);
    if(getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('GITHUB_ACTIONS')!=='true')exit(64);
    return new mysqli('localhost','root','root');
}
function must($v,$msg){if(!$v)throw new RuntimeException($msg);}
function add_action($name,$fn,...$args){$GLOBALS['hooks'][$name]=$fn;}
function llra_request(){parse_str($_POST['post_data'],$v);return $v;}
function llp_enabled($key){return $GLOBALS['mode']!=='off';}
function llra_active(){return true;}
function lls1_wp_scope(){return true;}
function lls1_wp_publication_lock(){return $GLOBALS['lock'];}
function lls1_wp_db(){return $GLOBALS['conn']=pairConnection();}
function llsd_fail($code){throw new DomainException($code);}
function lls1_wp_get_lock($db,$name){
    if((int)$db->execute_query('SELECT GET_LOCK(?,0)',[$name])->fetch_row()[0]!==1)llsd_fail('DIRECTORY_BUSY');
}
function lls1_wp_release($db,$lock){$db->execute_query('SELECT RELEASE_LOCK(?)',[$lock]);}
function lls1_wp_settings(){return ['binding'=>'fixture'];}
function lls1_wp_old_stopped($db){}
function lls1_wp_policy_for_source($s,$now,$source){return ['allow'=>true,'mode'=>'NORMAL','generation'=>str_repeat('f',64)];}
function lls1_hash($v){return strlen($v)===64;}
function llsd_fingerprint($v){return 'fixture';}
function lls1_vendor_columns(){return [];}
class Lls1AtomicPublisher{
    function lockLiveProof($p,$fn){
        ++$GLOBALS['proofs'];
        if($GLOBALS['mode']==='integrity')llsd_fail('LIVE_PROOF_MISMATCH');
    }
}
class BusyReply extends Exception{}
function wp_send_json($v){
    must($v['llra_retry']==='latest-4'&&(array)$v['fragments']===[]&&!isset($v['result']),'empty retry response');
    throw new BusyReply();
}
const LLP_PREFIX='synthetic_';
$wpdb=new class{public $last_error='';function get_var($sql){return '{"published":{"sample":1}}';}};
[$self,$dir,$mode]=$argv;
$proofs=0;$lock=$argv[3]??('rc3-test-'.bin2hex(random_bytes(6)));
$src=file_get_contents($dir.'/single-scan-checkout.php');
eval(substr($src,strpos($src,'function lls1_checkout_model(')));
$peer=pairConnection();
$_GET=['wc-ajax'=>'update_order_review'];
$method=$mode==='manual'?'ll_cdek:manager':'fivepost_shipping_method:pickup';
$form=['llra_retry_capable'=>'1','llra_review_epoch'=>'latest-4','shipping_method'=>[$method]];
$_POST=['post_data'=>http_build_query($form),'shipping_method'=>[$mode==='changed'?'ll_yandex:manager':$method]];
if($mode==='burst'){
    lls1_wp_get_lock($peer,$lock);
    $start=hrtime(true);
    foreach([0,660,2300,3730] as $at){
        usleep(max(0,$at*1000-(int)((hrtime(true)-$start)/1000)));
        $t=hrtime(true);
        passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($dir).' contender '.escapeshellarg($lock),$rc);
        must($rc===0&&hrtime(true)-$t<2000000000,'slow or lost overlapping review');
    }
    usleep(max(0,5836000-(int)((hrtime(true)-$start)/1000)));
    lls1_wp_release($peer,$lock);
    $mode='success';
    echo "PASS simulated 5836ms hold and 4 independent requests, retry after release\n";
}
if($mode==='omitted')unset($_POST['shipping_method']);
if($mode==='checkout')$_GET['wc-ajax']='checkout';
if(in_array($mode,['busy','early','manual','off','omitted','changed','checkout'],true))lls1_wp_get_lock($peer,$lock);
if($mode==='early')must(lls1_checkout_context()===null,'early busy');
$busy=false;
try{($hooks['woocommerce_checkout_update_order_review'])();}catch(BusyReply $e){$busy=true;}
must($busy===in_array($mode,['busy','early','omitted','contender'],true),'wrong retry branch '.$mode);
must($proofs===0,'reserve ran duplicate proof');
if($mode==='contender'){
    must(lls1_checkout_context()===null&&$proofs===0,'contender authorized');
}elseif(in_array($mode,['busy','early','omitted','checkout','off'],true)){
    must(lls1_checkout_context()===null&&$proofs===0,'busy authorized');
    must((int)$peer->execute_query('SELECT IS_USED_LOCK(?)=CONNECTION_ID()',[$lock])->fetch_row()[0]===1,'owner changed');
}elseif(in_array($mode,['manual','changed'],true)){
    must(!isset($conn),'carrier switch intercepted');
}else{
    must((int)$conn->execute_query('SELECT IS_USED_LOCK(?)=CONNECTION_ID()',[$lock])->fetch_row()[0]===1,'reservation');
    $ok=$mode==='success';
    for($i=0;$i<3;$i++)must((lls1_checkout_context()!==null)===$ok,'unverified context');
    must($proofs===1,'proof count');
    llp_checkout_release();
    lls1_wp_get_lock($peer,$lock);
}
lls1_wp_release($peer,$lock);
echo "PASS $mode\n";
