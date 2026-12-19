<?php
require_once __DIR__.'/single-scan-publish.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$db=new mysqli('127.0.0.1','root',getenv('LLS1_SQL_PASSWORD'),'lls1_fixture',3306);
$db->set_charset('utf8mb4');
$n=0;function ck($v,$label){global $n;if(!$v)throw new RuntimeException($label);$n++;}
function reject($fn,$code){try{$fn();}catch(Throwable $e){ck($e->getMessage()===$code,$code.' got '.$e->getMessage());return;}throw new RuntimeException('expected '.$code);}
foreach(['lls1test_options','lls1test_llsd_candidate','lls1test_fivepost_pickup_points','lls1test_fivepost_tarifs'] as $t)$db->query("DROP TABLE IF EXISTS $t");
$db->query("CREATE TABLE lls1test_options (option_id BIGINT AUTO_INCREMENT PRIMARY KEY,option_name VARCHAR(191) NOT NULL UNIQUE,option_value LONGTEXT NOT NULL,autoload VARCHAR(20) NOT NULL) ENGINE=InnoDB");
$db->query("CREATE TABLE lls1test_fivepost_pickup_points (point_id BIGINT AUTO_INCREMENT PRIMARY KEY,id CHAR(36) NOT NULL UNIQUE,region VARCHAR(60) NOT NULL,rate INT NOT NULL,rates TEXT NOT NULL,is_active TINYINT NOT NULL,date_sync DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
$db->query("CREATE TABLE lls1test_llsd_candidate LIKE lls1test_fivepost_pickup_points");
$db->query("CREATE TABLE lls1test_fivepost_tarifs (tarif_id BIGINT AUTO_INCREMENT PRIMARY KEY,tname VARCHAR(191) NOT NULL UNIQUE) ENGINE=InnoDB");
$db->query("INSERT INTO lls1test_fivepost_tarifs (tname) VALUES ('WP_Auto_Tarif'),('HUB Moscow')");
$lock='lls1-fixture';
$db->execute_query('SELECT GET_LOCK(?,0)',[$lock]);
$p=new Lls1AtomicPublisher($db,'lls1test_',$lock,['id','region','rate','rates','is_active','date_sync']);
$t=time()-20;$a='12345678-0000-0000-0000-000000000001';$b='12345678-0000-0000-0000-000000000002';
$project=fn($r)=>['id'=>$r['id'],'region'=>$r['region'],'rate'=>(int)$r['rate'],'plan'=>json_decode($r['rates'],true)[0]['rateType']];
$allow=fn($d,$e)=>true;
$tok=str_repeat('a',64);$g=str_repeat('b',64);$g2=str_repeat('c',64);
function stage($db,$data,$t){
    $db->query('DELETE FROM lls1test_llsd_candidate');
    foreach($data as $r)$db->execute_query('INSERT INTO lls1test_llsd_candidate (id,region,rate,rates,is_active,date_sync) VALUES (?,?,?,?,1,?)',[$r['id'],$r['region'],$r['rate'],json_encode([['zone'=>'3','rateType'=>$r['plan'],'rateCurrency'=>'RUB','rateValue'=>$r['rate']]]),gmdate('Y-m-d H:i:s',$t)]);
}
function manifest($data,$t){
    $page=['number'=>0,'totalPages'=>1,'totalElements'=>count($data),'numberOfElements'=>count($data),'first'=>true,'last'=>true,'content'=>array_map(fn($r)=>['id'=>$r['id'],'rate'=>[$r['rate']],'r'=>$r],$data)];
    return llsd_manifest_page(llsd_manifest_new(1000,$t),0,$page,fn($p)=>$p['r']);
}
function loading($db,$s,$m,$token){
    $s=lls1_begin($s);$s['attempt']['candidate_token']=$token;$s['attempt']['manifest_digest']=llsd_fingerprint($m);
    $raw=json_encode($s,JSON_THROW_ON_ERROR);
    $db->execute_query('INSERT INTO lls1test_options (option_name,option_value,autoload) VALUES (?,?,?) ON DUPLICATE KEY UPDATE option_value=?',[Lls1AtomicPublisher::STATE_KEY,$raw,'no',$raw]);return $raw;
}
function live($db){return $db->query('SELECT * FROM lls1test_fivepost_pickup_points ORDER BY id')->fetch_all(MYSQLI_ASSOC);}
function stateRaw($db){return $db->execute_query('SELECT option_value FROM lls1test_options WHERE option_name=?',[Lls1AtomicPublisher::STATE_KEY])->fetch_row()[0];}
$x=[['id'=>$a,'region'=>'Moscow','rate'=>10,'plan'=>'HUB Moscow'],['id'=>$b,'region'=>'Tver','rate'=>20,'plan'=>'HUB Moscow']];
$m=manifest($x,$t);stage($db,$x,$t);$raw=loading($db,lls1_empty_state(),$m,$tok);
$r=$p->publish($m,$raw,$tok,$g,$t+1,$project,$allow);
ck($r['state']['published']['count']===2&&count(live($db))===2,'first publish');
ck(json_decode(stateRaw($db),true)===$r['state'],'state atomic');
$s=$r['state'];$before=live($db);$tariffsBefore=$db->query('SELECT * FROM lls1test_fivepost_tarifs ORDER BY tarif_id')->fetch_all(MYSQLI_ASSOC);
$m=manifest($x,$t+2);stage($db,$x,$t+2);$raw=loading($db,$s,$m,$tok);
$r=$p->publish($m,$raw,$tok,$g,$t+3,$project,$allow);
ck($r['delta']['same']&&live($db)===$before,'unchanged does not rewrite dates or rows');
ck($r['state']['published']['verified_at']===$t+3,'freshness separately updated');
$s=$r['state'];
$y=[['id'=>$a,'region'=>'Moscow','rate'=>11,'plan'=>'New Plan']];
$m=manifest($y,$t+4);stage($db,$y,$t+4);$raw=loading($db,$s,$m,$tok);
reject(fn()=>$p->publish($m,$raw,$tok,$g2,$t+5,$project,fn()=>false),'PUBLISH_ANOMALY_REVIEW');
ck(live($db)===$before&&stateRaw($db)===$raw,'anomaly preserves both tables');
reject(fn()=>$p->publish($m,$raw,str_repeat('d',64),$g2,$t+5,$project,$allow),'PUBLISH_CANDIDATE_BINDING');
$failAfter=static function($row)use($project,$a){static $changedSeen=0;if($row['id']===$a&&(int)$row['rate']===11&&++$changedSeen===2)throw new DomainException('INJECTED_AFTER_WRITE');return $project($row);};
reject(fn()=>$p->publish($m,$raw,$tok,$g2,$t+5,$failAfter,$allow),'INJECTED_AFTER_WRITE');
ck(live($db)===$before&&stateRaw($db)===$raw,'rollback after writes before commit');
ck($db->query('SELECT * FROM lls1test_fivepost_tarifs ORDER BY tarif_id')->fetch_all(MYSQLI_ASSOC)===$tariffsBefore,'new tariff rolled back too');
$r=$p->publish($m,$raw,$tok,$g2,$t+5,$project,$allow);$after=live($db);
ck($r['delta']['removed']===1&&$r['delta']['changed']===1,'delta');
ck((int)$after[0]['rate']===11&&(int)$after[1]['is_active']===0&&$after[0]['point_id']===$before[0]['point_id'],'native inactive semantics and stable ID');
ck($r['state']['published']['generation']===$g2,'generation changed');
$ta=$db->query('SELECT * FROM lls1test_fivepost_tarifs ORDER BY tarif_id')->fetch_all(MYSQLI_ASSOC);
ck(count($ta)===3&&array_slice($ta,0,2)===$tariffsBefore&&$ta[2]['tname']==='New Plan','new tariff appended, previous IDs retained');
reject(fn()=>$p->publish($m,$raw,$tok,$g2,$t+6,$project,$allow),'PUBLISH_STALE_STATE');
// Address QA P0: same count does not prove same data; lock actual
// live rows through checkout, not a historical status bit.
$proof=$r['state']['published'];
$db->begin_transaction();$p->lockLiveProof($proof,$project);ck(true,'current DB matches proof');
$other=new mysqli('127.0.0.1','root',getenv('LLS1_SQL_PASSWORD'),'lls1_fixture',3306);
$other->query('SET SESSION innodb_lock_wait_timeout=1');
try{$other->query("UPDATE lls1test_fivepost_pickup_points SET region='other' WHERE id='$a'");throw new RuntimeException('unexpected concurrent write');}
catch(mysqli_sql_exception $e){ck($e->getCode()===1205,'live row locked against external mutation');}
$db->rollback();
$db->query("UPDATE lls1test_fivepost_pickup_points SET region='tampered' WHERE id='$a'");
$db->begin_transaction();reject(fn()=>$p->lockLiveProof($proof,$project),'LIVE_PROOF_MISMATCH');$db->rollback();
$db->query("UPDATE lls1test_fivepost_pickup_points SET region='Moscow' WHERE id='$a'");
$db->query("UPDATE lls1test_fivepost_tarifs SET tname='tampered' WHERE tname='New Plan'");
$db->begin_transaction();reject(fn()=>$p->lockLiveProof($proof,$project),'LIVE_PROOF_MISMATCH');$db->rollback();
$db->query("UPDATE lls1test_fivepost_tarifs SET tname='New Plan' WHERE tname='tampered'");
$db->begin_transaction();$p->lockLiveProof($proof,$project);ck(true,'restored proof');$db->rollback();
$other->close();
$db->execute_query('SELECT RELEASE_LOCK(?)',[$lock]);
reject(fn()=>$p->publish($m,stateRaw($db),$tok,$g2,$t+6,$project,$allow),'PUBLISH_MUTEX');
echo "$n SQL PASS\n";
