<?php
require_once __DIR__.'/single-scan-notice.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$db=new mysqli('127.0.0.1','root',getenv('LLS1_SQL_PASSWORD'),'lls1_fixture',3306);
$db->query('DROP TABLE IF EXISTS lls1test_options');
$db->query("CREATE TABLE lls1test_options (option_id BIGINT AUTO_INCREMENT PRIMARY KEY,option_name VARCHAR(191) NOT NULL UNIQUE,option_value LONGTEXT NOT NULL,autoload VARCHAR(20) NOT NULL) ENGINE=InnoDB");
$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
$t=time();$a=str_repeat('a',64);$b=str_repeat('b',64);$s=lls1_empty_state();$s['attempt']=['phase'=>'FAILED','failures'=>3];
function putState($db,$s){$v=json_encode($s,JSON_THROW_ON_ERROR);$db->execute_query("INSERT INTO lls1test_options (option_name,option_value,autoload) VALUES (?,?,'no') ON DUPLICATE KEY UPDATE option_value=?",[Lls1AtomicPublisher::STATE_KEY,$v,$v]);}
putState($db,$s);$x=new Lls1NoticeStore($db,'lls1test_');$p=fn($s,$now)=>lls1_policy($s,$now);
$r=$x->reserve($t,$a,$p);ck($r['due']===['UNVERIFIED','FAILURE_LIMIT'],'first reserved');
$other=new mysqli('127.0.0.1','root',getenv('LLS1_SQL_PASSWORD'),'lls1_fixture',3306);$y=new Lls1NoticeStore($other,'lls1test_');
ck(!$y->reserve($t+1,$b,$p)['due'],'second connection cannot duplicate');
ck(!$y->finish($r['record']['epoch'],'UNVERIFIED',$b,'SENT'),'wrong owner refused');
ck($x->finish($r['record']['epoch'],'UNVERIFIED',$a,'FAILED'),'failed channel persisted');
ck(!$y->reserve($t+2,$b,$p)['due'],'failed channel throttled');
$s['published']=['integrity'=>true,'generation'=>$a,'digest'=>$b,'count'=>1,'verified_at'=>$t+3,'notice_epoch'=>$b];
$s['attempt']=['phase'=>'FAILED','failures'=>1];putState($db,$s);
ck(!$x->finish($r['record']['epoch'],'FAILURE_LIMIT',$a,'SENT'),'old incident finish refused');
$next=$y->reserve($t+4,$b,$p);ck($next['due']===['PVZ_REVIEW_REQUIRED'],'new incident immediate');
ck($y->finish($next['record']['epoch'],'PVZ_REVIEW_REQUIRED',$b,'SIMULATED'),'simulated delivery persisted');
ck(!$x->reserve($t+5,$a,$p)['due'],'new incident no duplicates');
echo "$n NOTICE SQL PASS\n";
