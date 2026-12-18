<?php
require_once __DIR__.'/sync-state-policy.php';
function llsd_notice_due($state,$notice,$now){
    $p=llsd_policy($state,$now);if($p['notice']==='OK')return null;
    if(!is_int($now)||$now<=0)return null;
    $last=$notice['last_attempt']??null;
    if($last!==null&&(!is_int($last)||$last>$now||$now-$last<86400))return null;
    return ['schema'=>1,'last_attempt'=>$now,'notice'=>$p['notice'],'sent'=>false];
}
