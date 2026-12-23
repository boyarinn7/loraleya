<?php
/** Private PHP CLI only. Never serve via web. */
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(64);
$job=$argv[1]??'';
if(!in_array($job,['plan','migrate-after-backup','status','probe','confirm','tick','payment','proof'],true)||$argc!==2)exit(64);
$dir=__DIR__;
$config=json_decode((string)@file_get_contents($dir.'/profile.json'),true);
$root=$config['root']??'';
if(!is_string($root)||!$root||realpath($root)!==$root||basename($root)!=='loraleya.ru'
    ||dirname($root,2).'/lora-5post-production'!==$dir||is_file($dir.'/HOLD')
    ||realpath($root.'/wp-load.php')!==$root.'/wp-load.php'
    ||!is_file($root.'/wp-content/mu-plugins/00-lora-5post-production.php'))exit(65);
umask(0077);ini_set('display_errors','0');
define('DISABLE_WP_CRON',true);define('DOING_CRON',true);define('WP_USE_THEMES',false);
$_SERVER['HTTP_HOST']='loraleya.ru';$_SERVER['HTTPS']='on';$_SERVER['REQUEST_METHOD']='GET';$_SERVER['REQUEST_URI']='/';
$GLOBALS['wp_filter']['pre_wp_mail'][PHP_INT_MAX][]=['function'=>static function($pre,$a){
    $allow=$GLOBALS['llp_mail_once']??null;unset($GLOBALS['llp_mail_once']);
    if(!$allow||$pre!==null||[$a['to'],$a['subject'],$a['message']]!==$allow||!empty($a['headers'])||!empty($a['attachments']))return false;
    return null;
},'accepted_args'=>2];
ob_start(static fn($v)=>'',4096);
$llpStage='BOOTSTRAP';
register_shutdown_function(static function()use(&$llpStage){
    if($llpStage!=='DONE'){fwrite(STDERR,"STOP ".$llpStage.PHP_EOL);exit(1);}
});
function llp_mail_once($to,$subject,$body){
    if(!llp_enabled('mail')||!hash_equals(llp_config()['mailbox_sha256']??'',hash('sha256',$to)))return false;
    $GLOBALS['llp_mail_once']=[$to,$subject,$body];
    try{return wp_mail($to,$subject,$body);}finally{unset($GLOBALS['llp_mail_once']);}
}
function llp_stamp(): ?int {
    $db=lls1_wp_db();
    try{
        $rows=$db->query("SELECT option_value FROM ".LLP_PREFIX."options WHERE option_name='ll_delivery_sync_notice_v2' LIMIT 2")->fetch_all(MYSQLI_NUM);
        if(!$rows)return null;
        $r=json_decode($rows[0][0],true,32,JSON_THROW_ON_ERROR);
        if(count($rows)!==1||($r['schema']??null)!==3||!is_int($r['heartbeat']??null)||$r['heartbeat']<=0)llsd_fail('HEARTBEAT');
        return $r['heartbeat'];
    }finally{$db->close();}
}
try{
    // Keep CLI job arguments outside the global WordPress bootstrap scope.
    define('LLP_JOB',$job);
    require $root.'/wp-load.php';
    $llpStage='SCOPE';
    if(!defined('LLP_READY')||!llp_scope()||!DISABLE_WP_CRON||!DOING_CRON||!llra_active())throw new RuntimeException();
    $binding=lls1_wp_settings()['binding'];
    $llpStage='CONTRACT';
    if(!defined('YOOKASSA_VERSION')||YOOKASSA_VERSION!=='2.17.3'||!extension_loaded('curl')
        ||get_option('woocommerce_weight_unit')!=='kg'||get_option('woocommerce_dimension_unit')!=='cm'
        ||get_woocommerce_currency()!=='RUB'||!get_option('yookassa_shop_id')
        ||(WC()->payment_gateways()->payment_gateways()['yookassa_epl']->enabled??null)!=='yes')llsd_fail('PROFILE');
    $to=get_option('admin_email');
    if(!is_string($to)||!filter_var($to,FILTER_VALIDATE_EMAIL)||hash('sha256',$to)!==(llp_config()['mailbox_sha256']??null))llsd_fail('MAILBOX');
    $proof=__DIR__.'/probe.json';$verified=__DIR__.'/mail-confirmed';
    $llpStage=LLP_JOB;
    if(in_array(LLP_JOB,['plan','migrate-after-backup'],true)){
        require __DIR__.'/release/migration.php';
        $db=lls1_wp_db();
        try{$result=llp_schema($db,LLP_JOB==='migrate-after-backup');}finally{$db->close();}
    }elseif(LLP_JOB==='status'){
        $ctx=lls1_admin_policy();
        $result=['mode'=>$ctx['mode'],'generation'=>$ctx['generation'],'heartbeat'=>llp_stamp(),'dispatch'=>llp_enabled('dispatch')];
    }elseif(LLP_JOB==='proof'){
        $live=lls1_checkout_context();
        if(!$live)llsd_fail('LIVE_UNVERIFIED');
        $result=['live'=>'VERIFIED','generation'=>$live['generation'],'mode'=>$live['mode']];
    }elseif(LLP_JOB==='payment'){
        $id=llp_config()['pilot_order']??null;
        if(!is_int($id)||$id<1||llp_enabled('dispatch')||!llp_enabled('sales'))llsd_fail('PILOT_SCOPE');
        $snap=lls1_order_snapshot(llp_order($id));
        $receipt=lls1_yk_wp_receipt($snap);
        if(!hash_equals(llsd_fingerprint($snap),llsd_fingerprint(lls1_order_snapshot(llp_order($id)))))llsd_fail('ORDER_CHANGED');
        $result=['payment'=>$receipt['state'],'currency'=>$receipt['currency'],'amount_minor'=>$receipt['amount_minor'],'refunds'=>'NONE','dispatch'=>false];
    }elseif(LLP_JOB==='probe'){
        if(!llp_enabled('mail')||file_exists($verified))llsd_fail('PROBE_SCOPE');
        $code=bin2hex(random_bytes(6));
        $payload=json_encode(['hash'=>hash('sha256',$code),'box'=>hash('sha256',$to),'at'=>time()],JSON_THROW_ON_ERROR);
        $fp=fopen($proof,'x');
        if(!$fp||fwrite($fp,$payload)!==strlen($payload)||!fclose($fp))llsd_fail('PROBE_BUSY');
        if(!llp_mail_once($to,'Лора Лея — проверка уведомлений 5Post','Код проверки получения письма — '.$code))llsd_fail('PROBE_UNKNOWN');
        $result=['mail'=>'ACCEPTED_AWAITING_INBOX'];
    }elseif(LLP_JOB==='confirm'){
        $p=json_decode(file_get_contents($proof),true,8,JSON_THROW_ON_ERROR);
        if(!llp_enabled('mail')||$p['box']!==hash('sha256',$to)||time()<$p['at']||time()-$p['at']>3600
            ||!hash_equals($p['hash'],hash('sha256',trim((string)fgets(STDIN,32)))))llsd_fail('PROBE_FAILED');
        if(file_put_contents($verified,$p['box'],LOCK_EX)!==64)llsd_fail('PROBE_WRITE');
        $result=['mail'=>'INBOX_CONFIRMED'];
    }else{
        if(!llp_enabled('mail')||@file_get_contents($verified)!==hash('sha256',$to))llsd_fail('MAIL_NOT_CONFIRMED');
        $before=llp_stamp();$start=time();
        if($before!==null&&$before>=$start)llsd_fail('STALE');
        $db=lls1_wp_db();
        try{
            $r=lls1_notice_run(new Lls1NoticeStore($db,LLP_PREFIX),$start,
                fn($s,$now)=>lls1_wp_policy_for_source($s,$now,$binding),
                fn($code)=>lls1_notice_email($code,$to,'llp_mail_once'));
        }finally{$db->close();}
        $after=llp_stamp();
        if($r['reservation']!=='COMMITTED'||array_diff($r['results'],['SENT'])||$after!==$start||$after<=($before??0))llsd_fail('TICK_UNVERIFIED');
        $result=['heartbeat_verified'=>true,'previous'=>$before,'heartbeat'=>$after,'status'=>$r['status'],'mailer'=>$r['results']];
    }
    $line=json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
    if(fwrite(STDOUT,$line)!==strlen($line))exit(1);
    $llpStage='DONE';
}catch(Throwable $e){exit(1);}
exit(0);
