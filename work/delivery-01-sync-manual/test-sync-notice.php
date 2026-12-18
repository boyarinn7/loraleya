<?php
require __DIR__.'/sync-notice.php';
$n=0;function check($ok,$label){global $n;if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(1);}++$n;echo "PASS $label\n";}
$now=1000000;$s=['schema'=>1,'phase'=>'VERIFIED','last_verified_full_sync'=>$now,'generation'=>str_repeat('a',64)];
check(llsd_notice_due($s,null,$now)===null,'no early notice');
$d=llsd_notice_due($s,null,$now+5*86400);check($d['notice']==='REFRESH_DUE'&&!$d['sent'],'notice due at five days');
check(llsd_notice_due($s,$d,$now+5*86400+1)===null,'mail failure cannot flood retries');
check(llsd_notice_due($s,$d,$now+6*86400)['notice']==='REFRESH_DUE','repeat after one day');
check(llsd_notice_due($s,$d,$now+7*86400)['notice']==='EXPIRED','expired warning');
check(llsd_notice_due(array_replace($s,['phase'=>'FAILED']),null,$now)['notice']==='FAILED','failure notice independent of age');
$probe=llsd_notice_probe($now);
check($probe['pass']&&$probe['mode']==='SYNTHETIC_NO_EMAIL','probe records warning and expiry without email');
check($probe['repeat']['mail']==='NOT_DUE','probe verifies repeat suppression');
echo "TOTAL $n PASS\n";
