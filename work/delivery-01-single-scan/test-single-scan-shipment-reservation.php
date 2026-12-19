<?php
require_once __DIR__.'/single-scan-shipment-reservation.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$db=new mysqli('127.0.0.1','root',getenv('LLS1_SQL_PASSWORD'),'lls1_fixture',3306);
$db->query('DROP TABLE IF EXISTS lls1test_options');
$db->query("CREATE TABLE lls1test_options (option_id BIGINT AUTO_INCREMENT PRIMARY KEY,option_name VARCHAR(191) NOT NULL UNIQUE,option_value LONGTEXT NOT NULL,autoload VARCHAR(20) NOT NULL) ENGINE=InnoDB");
$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
function reject($f,$code){try{$f();}catch(Throwable $e){ck($e->getMessage()===$code,$code.' got '.$e->getMessage());return;}throw new RuntimeException('expected '.$code);}
$t=time();$a=str_repeat('a',64);$b=str_repeat('b',64);$digest=str_repeat('c',64);
$s='12340000009021';$r=new Lls1ShipmentReservation($db,'lls1test_');
ck($r->read(4201)===null,'no reservation yet');
$x=$r->reserve(4201,$s,$digest,$a,$t);ck($x['state']==='RESERVED','one shot');
$other=new mysqli('127.0.0.1','root',getenv('LLS1_SQL_PASSWORD'),'lls1_fixture',3306);
$q=new Lls1ShipmentReservation($other,'lls1test_');
reject(fn()=>$q->reserve(4201,$s,$digest,$b,$t),'SHIP_ALREADY_RESERVED_OR_BUSY');
reject(fn()=>$q->reserve(4202,$s,$digest,$b,$t),'SHIP_ALREADY_RESERVED_OR_BUSY');
reject(fn()=>$q->reserve(4201,'12340000009022',$digest,$b,$t),'SHIP_ALREADY_RESERVED_OR_BUSY');
ck($q->read(4201)===$x&&$q->read(4202)===null,'durable across connections no partial write');
reject(fn()=>$q->finish(4201,$b,200,true,true,$t),'SHIP_RESERVE_OWNER');
$db->close();
ck($q->read(4201)['state']==='RESERVED','lost process does not reopen');
ck($q->finish(4201,$a,502,null,false,$t+1)['state']==='UNKNOWN','lost response');
reject(fn()=>$q->reserve(4201,$s,$digest,$b,$t+86400),'SHIP_ALREADY_RESERVED_OR_BUSY');
reject(fn()=>$q->finish(4201,$a,200,true,true,$t+2),'SHIP_RESERVE_OWNER');
$q->reserve(4202,'12340000009022',$digest,$a,$t);
ck($q->finish(4202,$a,200,true,false,$t+1)['state']==='UNKNOWN','missing saved IDs');
$q->reserve(4203,'12340000009023',$digest,$a,$t);
ck($q->finish(4203,$a,202,true,true,$t+1)['state']==='CREATED','verified response model');
$q->reserve(4204,'12340000009024',$digest,$a,$t);
ck($q->finish(4204,$a,200,false,false,$t+1)['state']==='REFUSED','explicit refusal');
reject(fn()=>$q->reserve(4204,'12340000009024',$digest,$b,$t+1),'SHIP_ALREADY_RESERVED_OR_BUSY');
$other->query("ALTER TABLE lls1test_options DROP INDEX option_name");
reject(fn()=>$q->reserve(4205,'12340000009025',$digest,$b,$t),'SHIP_RESERVE_UNIQUE');
echo "$n SHIPMENT RESERVATION SQL PASS\n";
