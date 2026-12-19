<?php
/** Independent notification boundary. Reuses the prior reserve/send/finish
 * pattern; no real mail or scheduler on staging. No credentials in notices.
 */
require_once __DIR__.'/single-scan-wordpress.php';
const LLS1_NOTICE_KEY='ll_delivery_sync_notice_v2';
const LLS1_NOTICE_FAILURE_LIMIT=3;
function lls1_notice_code($s,array $policy): string {
    $fail=$s['attempt']['failures']??0;
    if(($policy['mode']??null)==='UNSAFE')return 'UNVERIFIED';
    if(($policy['mode']??null)==='DEGRADED'){
        return is_int($fail)&&$fail>=LLS1_NOTICE_FAILURE_LIMIT?'FAILURE_LIMIT':'PVZ_REVIEW_REQUIRED';
    }
    return ($policy['notice']??null)==='REFRESH_DUE'?'REFRESH_DUE':'OK';
}
function lls1_notice_due($s,array $policy,$prior,int $now): ?array {
    if($now<=0)return null;
    $code=lls1_notice_code($s,$policy);
    if($code==='OK')return null;
    if($prior===null)$prior=['schema'=>2,'attempts'=>[]];
    if(!is_array($prior)||($prior['schema']??null)!==2||!is_array($prior['attempts']??null))llsd_fail('NOTICE_STATE');
    $old=$prior['attempts'];
    foreach($old as $k=>$v){
        if(!in_array($k,['UNVERIFIED','REFRESH_DUE','PVZ_REVIEW_REQUIRED','FAILURE_LIMIT'],true)
            ||!is_array($v)||!is_int($v['at']??null)||$v['at']<=0||$v['at']>$now||!is_bool($v['sent']??null))llsd_fail('NOTICE_STATE');
    }
    if(isset($old[$code])&&$now-$old[$code]['at']<86400)return null;
    $prior['attempts'][$code]=['at'=>$now,'sent'=>false];
    return ['record'=>$prior,'code'=>$code];
}
function lls1_notice_dispatch($s,array $policy,$prior,int $now,callable $reserve,callable $sender,callable $finish): array {
    $status=lls1_notice_code($s,$policy);
    $d=lls1_notice_due($s,$policy,$prior,$now);
    if($d===null)return ['status'=>$status,'mail'=>'NOT_DUE'];
    $record=$d['record'];$reserve($record);$sent=false;
    try{$sent=$sender($d['code'])===true;}
    finally{$record['attempts'][$d['code']]['sent']=$sent;$finish($record);}
    return ['status'=>$status,'mail'=>$sent?'SENT':'FAILED'];
}
function lls1_notice_probe(int $now): array {
    $s=lls1_empty_state();$s['attempt']['failures']=1;
    $prior=null;$captured=[];
    $save=static function($v)use(&$prior){$prior=$v;};
    $send=static function($code)use(&$captured){$captured[]=$code;return true;};
    $fresh=['mode'=>'NORMAL','notice'=>'REFRESH_DUE'];$degraded=['mode'=>'DEGRADED','notice'=>'PVZ_REVIEW_REQUIRED'];
    $first=lls1_notice_dispatch($s,$fresh,$prior,$now,$save,$send,$save);
    $failure=lls1_notice_dispatch($s,$degraded,$prior,$now+1,$save,$send,$save);
    $repeat=lls1_notice_dispatch($s,$degraded,$prior,$now+2,$save,$send,$save);
    $s['attempt']['failures']=3;
    $limit=lls1_notice_dispatch($s,$degraded,$prior,$now+3,$save,$send,$save);
    return ['mode'=>'SYNTHETIC_NO_EMAIL','first'=>$first,'failure'=>$failure,'repeat'=>$repeat,'limit'=>$limit,
        'captured'=>$captured,'pass'=>$first['mail']==='SENT'&&$failure['mail']==='SENT'&&$repeat['mail']==='NOT_DUE'&&$limit['mail']==='SENT'
            &&$captured===['REFRESH_DUE','PVZ_REVIEW_REQUIRED','FAILURE_LIMIT']];
}
function lls1_notice_status(): array {
    if(!lls1_wp_scope())return ['status'=>'UNVERIFIED','mail'=>'OUT_OF_SCOPE'];
    global $wpdb;
    try{
        $raw=$wpdb->get_var("SELECT option_value FROM wpstg0_options WHERE option_name='ll_delivery_sync_state_v2'");
        if($wpdb->last_error)llsd_fail('NOTICE_STATE_READ');
        $s=is_string($raw)?json_decode($raw,true,32,JSON_THROW_ON_ERROR):null;
        $p=lls1_admin_policy();
        return ['status'=>lls1_notice_code($s,$p),'mail'=>'STAGING_SUPPRESSED',
            'verified_at'=>$s['published']['verified_at']??null,'failures'=>$s['attempt']['failures']??0];
    }catch(Throwable $e){return ['status'=>'UNVERIFIED','mail'=>'STAGING_SUPPRESSED'];}
}
function lls1_notice_register(): void {
    // Existing independent host scheduler must be connected and demonstrated
    // separately. Do not start WP-Cron or update cycles, and do not send mail.
    if(defined('WP_CLI')&&WP_CLI){
        WP_CLI::add_command('lls1 notice-status',static function(){WP_CLI::line(wp_json_encode(lls1_notice_status()));});
        WP_CLI::add_command('lls1 notice-probe',static function(){WP_CLI::line(wp_json_encode(lls1_notice_probe(time())));});
    }
}
