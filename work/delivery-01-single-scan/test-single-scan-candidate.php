<?php
require_once __DIR__.'/single-scan-candidate.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$db=new mysqli('127.0.0.1','root',getenv('LLS1_SQL_PASSWORD'),'lls1_fixture',3306);
$db->set_charset('utf8mb4');
$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
function reject($f,$code){try{$f();}catch(Throwable $e){ck($e->getMessage()===$code,$code.' got '.$e->getMessage());return;}throw new RuntimeException('expected '.$code);}
foreach(['options','llsd_candidate','fivepost_pickup_points','fivepost_tarifs'] as $t)$db->query("DROP TABLE IF EXISTS lls1test_$t");
$db->query("CREATE TABLE lls1test_options (option_id BIGINT AUTO_INCREMENT PRIMARY KEY,option_name VARCHAR(191) NOT NULL UNIQUE,option_value LONGTEXT NOT NULL,autoload VARCHAR(20) NOT NULL) ENGINE=InnoDB");
$def=['point_id BIGINT AUTO_INCREMENT PRIMARY KEY'];
foreach(lls1_vendor_columns() as $c){
    $type=match($c){
        'id'=>'CHAR(36) NOT NULL UNIQUE','latitude','longitude'=>'FLOAT NOT NULL',
        'date_sync'=>'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        'is_active','gabs_hash','max_weight','max_cell_width','max_cell_height','max_cell_length','cash_allowed','card_allowed','loyalty_allowed','delivery_sl','return_allowed'=>'INT NOT NULL',
        default=>'TEXT NOT NULL'};
    $def[]="$c $type";
}
$db->query('CREATE TABLE lls1test_fivepost_pickup_points ('.implode(',',$def).') ENGINE=InnoDB');
$db->query('CREATE TABLE lls1test_llsd_candidate LIKE lls1test_fivepost_pickup_points');
$db->query("CREATE TABLE lls1test_fivepost_tarifs (tarif_id BIGINT AUTO_INCREMENT PRIMARY KEY,tname VARCHAR(191) NOT NULL UNIQUE) ENGINE=InnoDB");
$db->query("INSERT INTO lls1test_fivepost_tarifs (tname) VALUES ('WP_Auto_Tarif')");
$lock='lls1-candidate';$db->execute_query('SELECT GET_LOCK(?,0)',[$lock]);
$c=new Lls1CandidateStore($db,'lls1test_',$lock,2);
$p=new Lls1AtomicPublisher($db,'lls1test_',$lock,lls1_vendor_columns());
$t=time()-100;$tok=str_repeat('a',64);$src=str_repeat('b',64);$req=str_repeat('c',64);$gen=str_repeat('d',64);
function point($i,$rated=true){return ['id'=>sprintf('12345678-0000-0000-0000-%012d',$i),'rate'=>$rated?[['zone'=>'3','rateType'=>'HUB Moscow','rateCurrency'=>'RUB','rateValue'=>10]]:[],'extStatus'=>'ACTIVE'];}
function page($n,$points){return ['number'=>$n,'totalPages'=>2,'totalElements'=>3,'numberOfElements'=>count($points),'first'=>$n===0,'last'=>$n===1,'content'=>$points];}
function countRows($db,$t){return (int)$db->query("SELECT COUNT(*) FROM lls1test_$t")->fetch_row()[0];}
function saved($db){return json_decode($db->execute_query('SELECT option_value FROM lls1test_options WHERE option_name=?',[Lls1AtomicPublisher::STATE_KEY])->fetch_row()[0],true);}
$c->begin($tok,$src,1,$t);
ck($c->claim($tok,$src,1,$req,$t)['page']===0,'claim page zero');
reject(fn()=>$c->claim($tok,$src,1,$req,$t),'CANDIDATE_BUSY_OR_SEALED');
reject(fn()=>$c->begin($tok,$src,1,$t),'ATTEMPT_STATE');
$c->store($tok,$src,1,$req,page(0,[point(1),point(2,false)]),$t+1);
ck(countRows($db,'llsd_candidate')===1&&countRows($db,'fivepost_pickup_points')===0,'only staged rated points');
ck($c->claim($tok,$src,1,$req,$t+2)['wait']===4,'server paced');
$c->claim($tok,$src,1,$req,$t+6);
reject(fn()=>$c->store($tok,$src,1,$req,page(1,[point(1)]),$t+7),'POINT_DUPLICATE');
ck(saved($db)['attempt']['inflight']===$req&&countRows($db,'llsd_candidate')===1,'failed page no advance');
$s=$c->fail($tok,$src,1,$req,$t+7,429,20);
ck($s['attempt']['not_before']===$t+27&&$s['attempt']['next']===1,'bounded retry');
$c->claim($tok,$src,1,$req,$t+27);
$r=$c->store($tok,$src,1,$req,page(1,[point(3)]),$t+28);
ck($r['sealed']&&countRows($db,'llsd_candidate')===2,'sealed complete');
$seal=$c->sealed($tok,$src,1,$t+29);
$r=$p->publish($seal['manifest'],$seal['raw'],$tok,$gen,$t+29,'lls1_vendor_projection',fn()=>true);
ck($r['state']['published']['source']===$src&&countRows($db,'fivepost_pickup_points')===2,'one scan published');
$c->begin($tok,$src,1,$t+30);
$c->claim($tok,$src,1,$req,$t+30);
$s=$c->fail($tok,$src,1,$req,$t+31);
ck($s['attempt']['failures']===1&&$s['published']===$r['state']['published']&&countRows($db,'fivepost_pickup_points')===2,'failed refresh preserves proof');
// QA P1: exhausted 429 and abandon cannot reset provider wait.
$c->begin($tok,$src,1,$t+32);$c->claim($tok,$src,1,$req,$t+32);
$s=$c->fail($tok,$src,1,$req,$t+33,429,4000);
ck($s['attempt']['phase']==='FAILED'&&$s['cooldown_until']===$t+4033,'retry floor survives exhausted cycle');
reject(fn()=>$c->begin($tok,$src,1,$t+4032),'CANDIDATE_PROVIDER_WAIT');
$c->begin($tok,$src,1,$t+4033);$c->claim($tok,$src,1,$req,$t+4033);
reject(fn()=>$c->abandon($tok,1),'WORKER_DRAIN_REQUIRED');
reject(fn()=>$c->recover($tok,$req,false,0,$t+6000),'RECOVERY_NOT_AUTHORIZED');
reject(fn()=>$c->recover($tok,str_repeat('e',64),true,0,$t+6000),'RECOVERY_CLAIM_MISMATCH');
ck(saved($db)['attempt']['inflight']===$req,'failed recovery preserves claim');
$s=$c->recover($tok,$req,true,$t+8000,$t+6000);
ck($s['attempt']['phase']==='FAILED'&&$s['cooldown_until']===$t+8000,'verified external drain and wait');
reject(fn()=>$c->begin($tok,$src,1,$t+7999),'CANDIDATE_PROVIDER_WAIT');
reject(fn()=>$c->begin($tok,$src,1,$t+8000),'FAILURE_REVIEW_REQUIRED');
$c->begin($tok,$src,1,$t+8000,true);$s=$c->abandon($tok,1);
ck($s['attempt']['phase']==='FAILED'&&$s['cooldown_until']===$t+8000,'between requests abort safe');
ck(Lls1CandidateStore::retryFloor($t,PHP_INT_MAX)===PHP_INT_MAX,'overflow never shortens wait');
echo "$n CANDIDATE PASS\n";
