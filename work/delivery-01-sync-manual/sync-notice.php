<?php
require_once __DIR__.'/sync-state-policy.php';
function llsd_notice_due($state,$notice,$now){
    $p=llsd_policy($state,$now);if($p['notice']==='OK')return null;
    if(!is_int($now)||$now<=0)return null;
    $last=$notice['last_attempt']??null;
    if($last!==null&&(!is_int($last)||$last>$now||$now-$last<86400))return null;
    return ['schema'=>1,'last_attempt'=>$now,'notice'=>$p['notice'],'sent'=>false];
}

// Uses the same policy and dispatch path as scheduled delivery. Synthetic
// state and a recording sender; no database, recipient or network access.
function llsd_notice_dispatch($state,$prior,$now,$reserve,$sender,$finish){
    $status=llsd_policy($state,$now)['notice'];$due=llsd_notice_due($state,$prior,$now);
    if($due===null)return ['status'=>$status,'mail'=>'NOT_DUE'];
    $reserve($due);
    $sent=false;try{$sent=$sender($due['notice'])===true;}finally{$due['sent']=$sent;$finish($due);}
    return ['status'=>$status,'mail'=>$sent?'SENT':'FAILED'];
}
function llsd_notice_probe($now){
    $state=['schema'=>1,'phase'=>'VERIFIED','last_verified_full_sync'=>$now-5*86400,'generation'=>str_repeat('a',64)];
    $prior=null;$captured=[];
    $reserve=static function($d)use(&$prior){$prior=$d;};
    $sender=static function($code)use(&$captured){$captured[]=$code;return true;};
    $finish=$reserve;
    $first=llsd_notice_dispatch($state,$prior,$now,$reserve,$sender,$finish);
    $repeat=llsd_notice_dispatch($state,$prior,$now+1,$reserve,$sender,$finish);
    $expired=llsd_notice_dispatch($state,$prior,$now+2*86400,$reserve,$sender,$finish);
    return ['timestamp_utc'=>$now,'mode'=>'SYNTHETIC_NO_EMAIL','five_days'=>$first,'repeat'=>$repeat,'seven_days'=>$expired,'captured'=>$captured,
        'pass'=>$first['mail']==='SENT'&&$repeat['mail']==='NOT_DUE'&&$expired['mail']==='SENT'&&$captured===['REFRESH_DUE','EXPIRED']];
}
