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

// Force a real MySQL storage error on the second row, in the same transaction.
// Match both live/candidate schema so publisher's schema check remains valid.
foreach(['fivepost_pickup_points','llsd_candidate'] as $table)
    $db->query("ALTER TABLE lls1test_$table MODIFY COLUMN name VARCHAR(1) NOT NULL");
$db->query("SET SESSION sql_mode='STRICT_ALL_TABLES'");
$log=tempnam(sys_get_temp_dir(),'lls1-a3-');
if($log===false)throw new RuntimeException('fixture log');
$previous=ini_set('error_log',$log);ini_set('log_errors','1');
if($previous===false)throw new RuntimeException('fixture log setting');
try{
    $private='fixture-private-value-DO-NOT-LOG';
    $bad=point(2);$bad['name']=$private;
    $ok=point(1);$ok['name']='A';
    foreach([MYSQLI_REPORT_OFF,MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT] as $i=>$mode){
        mysqli_report($mode);$now=$t+$i*10;
        $c->begin($tok,$src,1,$now);$c->claim($tok,$src,1,$req,$now);
        $before=saved($db);
        $manifest=$db->execute_query('SELECT option_value FROM lls1test_options WHERE option_name=?',[Lls1CandidateStore::MANIFEST_KEY])->fetch_row()[0];
        $caught=null;
        try{$c->store($tok,$src,1,$req,page(0,[$ok,$bad]),$now+1);}catch(Throwable $e){$caught=$e;}
        ck($i===0?($caught instanceof Throwable&&$caught->getMessage()==='CANDIDATE_SQL'):($caught instanceof mysqli_sql_exception&&$caught->getCode()===1406),'original failure behavior');
        ck(countRows($db,'llsd_candidate')===0&&countRows($db,'fivepost_pickup_points')===0,'atomic rollback');
        ck(saved($db)===$before,'state unchanged');
        ck($db->execute_query('SELECT option_value FROM lls1test_options WHERE option_name=?',[Lls1CandidateStore::MANIFEST_KEY])->fetch_row()[0]===$manifest,'manifest unchanged');
        $s=$c->fail($tok,$src,1,$req,$now+1);
        ck($s['attempt']['phase']==='FAILED','failed cycle');
    }
    $logged=file_get_contents($log);
    ck(substr_count($logged,'op=candidate_insert errno=1406 sqlstate=22001 column=name page_index=0 row_ordinal=2')===2,'both SQL report modes logged');
    ck(!str_contains($logged,$private)&&!str_contains($logged,$tok)&&!str_contains($logged,'INSERT INTO'),'sensitive details omitted');
}finally{
    mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);ini_set('error_log',$previous);unlink($log);
}
echo "$n A3 SQL DIAGNOSTICS PASS\n";
