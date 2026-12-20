<?php
/** Disposable CI service only. Never run on site/host data. */
if (getenv('A1_SQL_PASSWORD')!=='fixture-only') throw new RuntimeException('fixture environment required');
$old=__DIR__.'/../../delivery-01-sync-manual';
if (!is_file($old.'/sync-cycle.php')) $old=__DIR__.'/../reference';
require $old.'/sync-cycle.php';
require __DIR__.'/lora-delivery-v1-abandon.php';
define('ARRAY_A','ARRAY_A');
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$db=new mysqli('127.0.0.1','root','fixture-only','lla1_fixture',3306);
$db->set_charset('utf8mb4');
if ($db->query('SELECT DATABASE()')->fetch_row()[0]!=='lla1_fixture') throw new RuntimeException('fixture DB only');
$db->query("CREATE TABLE wpstg0_options (option_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,option_name VARCHAR(191) NOT NULL UNIQUE,option_value LONGTEXT NOT NULL) ENGINE=InnoDB");
$n=0;
function ck($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);++$n;}
function denied($fn,$code){try{$fn();}catch(DomainException $e){ck($e->getMessage()===$code,$code);return;}throw new RuntimeException('unexpected allow');}
function llsd_mutex_name(){return 'llsd:a1_disposable_fixture';}
function lock_sql($sql){global $db;$p=$db->prepare($sql);$name=llsd_mutex_name();$p->bind_param('s',$name);$p->execute();$v=$p->get_result()->fetch_row()[0];$p->close();return (string)$v==='1';}
function llsd_mutex_held(){return lock_sql('SELECT IS_USED_LOCK(?)=CONNECTION_ID()');}
function llsd_state(){global $db;$raw=$db->query("SELECT option_value FROM wpstg0_options WHERE option_name='ll_delivery_sync_state_v1'")->fetch_row()[0];return ['raw'=>$raw,'state'=>json_decode($raw,true)];}
class FixtureWpdb{
    public $last_error='';
    public $dropLock=false;
    public $writes=0;
    public function __construct(public mysqli $db){}
    public function get_results($sql,$format){return $this->db->query($sql)->fetch_all(MYSQLI_ASSOC);}
    public function prepare($sql,...$args){
        // Precisely the wpdb prepare %s contract needed by this fixture.
        return preg_replace_callback('/%s/',function()use(&$args){return "'".$this->db->real_escape_string(array_shift($args))."'";},$sql);
    }
    public function query($sql){
        if($this->dropLock) lock_sql('SELECT RELEASE_LOCK(?)');
        $this->db->query($sql);++$this->writes;return $this->db->affected_rows;
    }
}
$s=['schema'=>1,'revision'=>str_repeat('a',64),'cycle'=>str_repeat('b',64),'phase'=>'UPDATING','stage'=>'PAGES','inflight'=>null,
    'last_verified_full_sync'=>12345,'last_http_failure'=>['status'=>429],'note'=>"special ' and \\ bytes"];
$raw=json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
$reset=function()use($db,$raw){$p=$db->prepare("INSERT INTO wpstg0_options(option_name,option_value) VALUES('ll_delivery_sync_state_v1',?) ON DUPLICATE KEY UPDATE option_value=?");$p->bind_param('ss',$raw,$raw);$p->execute();$p->close();};
try{
    $reset();$db->query("INSERT INTO wpstg0_options(option_name,option_value) VALUES('unrelated','unchanged')");
    ck(lock_sql('SELECT GET_LOCK(?,0)'),'lock acquired');
    $p=llsd_state();$w=new FixtureWpdb($db);$rev=str_repeat('c',64);
    lla1_commit_locked($w,$p,hash('sha256',$p['raw']),$rev);
    $expected=$s;$expected['phase']='FAILED';$expected['stage']='STOPPED';$expected['error']='OPERATOR_ABANDONED';$expected['revision']=$rev;
    ck(llsd_state()['state']===$expected&&$w->writes===1,'exact durable transition');
    ck($db->query("SELECT option_value FROM wpstg0_options WHERE option_name='unrelated'")->fetch_row()[0]==='unchanged','unrelated row untouched');
    $reset();$p=llsd_state();$w=new FixtureWpdb($db);
    $db->query("UPDATE wpstg0_options SET option_value=CONCAT(option_value,' ') WHERE option_name='ll_delivery_sync_state_v1'");
    $changed=llsd_state()['raw'];
    denied(fn()=>lla1_commit_locked($w,$p,hash('sha256',$p['raw']),$rev),'V1_CAS_NOT_CONFIRMED');
    ck(llsd_state()['raw']===$changed&&$w->writes===1,'stale bytes unchanged');
    $reset();$p=llsd_state();$w=new FixtureWpdb($db);$w->dropLock=true;
    denied(fn()=>lla1_commit_locked($w,$p,hash('sha256',$p['raw']),$rev),'V1_CAS_NOT_CONFIRMED');
    ck(llsd_state()['raw']===$p['raw']&&$w->writes===1&&!llsd_mutex_held(),'lost lock predicate refuses the actual UPDATE');
    echo "$n A1 MYSQL ASSERTIONS PASS\n";
}finally{
    lock_sql('SELECT RELEASE_LOCK(?)');
    $db->query('DROP TABLE wpstg0_options');
    $db->close();
}
