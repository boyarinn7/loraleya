<?php
// Ephemeral hosted CI runner only, synthetic rows, no site configuration.
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||defined('ABSPATH'))exit(64);
define('DB_NAME','ci_llp_'.bin2hex(random_bytes(6)));
define('LLP_PREFIX','ci_');
require $argv[1].'/private/release/delivery-01-single-scan/single-scan-wordpress.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$db=new mysqli('localhost','root','root');
$db->query('CREATE DATABASE '.DB_NAME.' CHARACTER SET utf8mb4');
$db->select_db(DB_NAME);
$db->set_charset('utf8mb4');
$db->query("SET time_zone='+00:00'");
$peer=new mysqli('localhost','root','root',DB_NAME);
$db->query("CREATE TABLE ci_options(option_name varchar(191) PRIMARY KEY) ENGINE=InnoDB");
$db->query("CREATE TABLE ci_fivepost_tarifs(tarif_id INT PRIMARY KEY, tname varchar(100) UNIQUE) ENGINE=InnoDB");
$db->query("INSERT INTO ci_fivepost_tarifs VALUES(1,'WP_Auto_Tarif'),(2,'HUB Moscow')");
$cols=lls1_vendor_columns();
$defs=['point_id BIGINT AUTO_INCREMENT PRIMARY KEY'];
foreach($cols as $c)$defs[]="`$c` ".match($c){
    'id'=>'varchar(36) NOT NULL UNIQUE','latitude','longitude'=>'float','is_active'=>'tinyint',
    'rates','work_hours'=>'text','date_sync'=>'datetime',default=>'varchar(100)'};
$db->query('CREATE TABLE ci_fivepost_pickup_points('.implode(',',$defs).') ENGINE=InnoDB');
$db->query('CREATE TABLE ci_llsd_candidate LIKE ci_fivepost_pickup_points');
$now=time();
$row=['id'=>'','is_active'=>'1','address_city'=>'Москва г','address_city_type'=>'г','address_region'=>'Москва город','address_region_type'=>'город',
'locality_fias_code'=>'0c5b2444-70a0-4932-980c-b4dc0d3f02b5','work_hours'=>'[]','latitude'=>'55.75','longitude'=>'37.5',
'rates'=>'[{"zone":"1","rateType":"HUB Moscow","rateCurrency":"RUB","rateValue":101.1,"rateExtraValue":10.1,"rateValueWithVat":123.45,"rateExtraValueWithVat":12.3,"vat":22}]',
'date_sync'=>gmdate('Y-m-d H:i:s',$now)]+array_fill_keys($cols,'0');
$values=[];foreach($cols as $c)$values[]=$c==='id'?"CONCAT('11111111-2222-4333-8444-',LPAD(n,12,'0'))":"'".$db->real_escape_string($row[$c])."'";
$db->query('SET SESSION cte_max_recursion_depth=26000');
$db->query("INSERT INTO ci_fivepost_pickup_points (`".implode('`,`',$cols)."`) WITH RECURSIVE seq(n) AS (SELECT 1 UNION ALL SELECT n+1 FROM seq WHERE n<25373) SELECT ".implode(',',$values)." FROM seq");
ini_set('serialize_precision','-1');
$idx=[];
for($i=1;$i<=25373;$i++){
    $row['id']=sprintf('11111111-2222-4333-8444-%012d',$i);
    $idx[$row['id']]=llsd_fingerprint(lls1_vendor_projection($row));
}
$p=['integrity'=>true,'verified_at'=>$now,'count'=>count($idx),'digest'=>llsd_fingerprint($idx),
    'tariff_digest'=>llsd_fingerprint(['WP_Auto_Tarif'=>'1','HUB Moscow'=>'2'])];
unset($idx);
$lock=lls1_wp_publication_lock();
$pub=new Lls1AtomicPublisher($db,LLP_PREFIX,$lock,$cols);
foreach(['17','-1'] as $precision){
    ini_set('serialize_precision',$precision);
    $start=hrtime(true);
    lls1_wp_get_lock($db,$lock);
    $db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->begin_transaction();
    try{
        try{lls1_wp_get_lock($peer,$lock);throw new RuntimeException('missed conflict');}
        catch(DomainException $e){if($e->getMessage()!=='DIRECTORY_BUSY')throw $e;}
        $pub->lockLiveProof($p,'lls1_vendor_projection');
    }finally{$db->rollback();lls1_wp_release($db,$lock);}
    $elapsed=(hrtime(true)-$start)/1e6;
    lls1_wp_get_lock($peer,$lock);lls1_wp_release($peer,$lock);
    printf("PROOF CI PASS n=25373 precision=%s held_ms=%.1f peak_mb=%.1f overlap=BUSY after=OK\n",$precision,$elapsed,memory_get_peak_usage(true)/1048576);
}
// Two live MySQL connections. The first owner releases after 150 ms.
// Only the overlap is simulated. Use the actual new lock acquisition code.
function add_action(...$a){}
function add_filter(...$a){}
function wp_unslash($s){return $s;}
define('LLP_BOUND',true);
$root=$argv[1].'/private/release/delivery-01-single-scan';
require $root.'/lora-delivery-locality-adapter.php';
require $root.'/single-scan-checkout.php';
$_GET=['wc-ajax'=>'update_order_review'];
$_POST=['post_data'=>http_build_query(['shipping_method'=>['fivepost_shipping_method:pickup']])];
lls1_wp_get_lock($db,$lock);
$db->query("SELECT SLEEP(0.15), RELEASE_LOCK('$lock')",MYSQLI_ASYNC);
llp_review_lock($peer);
$db->reap_async_query();
if((int)$peer->query("SELECT IS_USED_LOCK('$lock')=CONNECTION_ID()")->fetch_row()[0]!==1)throw new RuntimeException('lock owner');
lls1_wp_release($peer,$lock);
lls1_wp_get_lock($db,$lock);
try{llp_review_lock($peer);throw new RuntimeException('timeout accepted');}
catch(DomainException $e){if($e->getMessage()!=='DIRECTORY_BUSY')throw $e;}
lls1_wp_release($db,$lock);
echo "RC3 overlap PASS short wait owns mutex, long contention rejected\n";
