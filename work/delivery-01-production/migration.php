<?php
defined('LLP_BOUND')&&PHP_SAPI==='cli'||exit(64);
function llp_city_sql(string $name,array $c): ?string {
    if(!in_array($name,[LLP_PREFIX.'fivepost_pickup_points',LLP_PREFIX.'llsd_candidate'],true)
        ||$c['DATA_TYPE']!=='varchar'||$c['ENGINE']!=='InnoDB'||(int)$c['CHARACTER_MAXIMUM_LENGTH']<1)
        llsd_fail('CITY_UNSUPPORTED');
    if((int)$c['CHARACTER_MAXIMUM_LENGTH']>=255)return null;
    $cs=$c['CHARACTER_SET_NAME'];$coll=$c['COLLATION_NAME'];
    if($c['EXTRA']!==''||$c['COLUMN_COMMENT']!==''||$c['COLUMN_KEY']!==''||$c['IS_NULLABLE']!=='YES'
        ||!in_array($c['COLUMN_DEFAULT'],[null,'NULL'],true)||!preg_match('/\A[a-z0-9_]+\z/iD',$cs)
        ||!preg_match('/\A[a-z0-9_]+\z/iD',$coll)||!str_starts_with($coll,$cs.'_'))llsd_fail('CITY_REVIEW');
    return "ALTER TABLE `$name` MODIFY COLUMN `address_city` VARCHAR(255) CHARACTER SET $cs COLLATE $coll NULL DEFAULT NULL";
}
function llp_plan(mysqli $db): array {
    $live=LLP_PREFIX.'fivepost_pickup_points';$candidate=LLP_PREFIX.'llsd_candidate';
    $ddl=[];$info=[];
    foreach([$candidate,$live] as $t){
        $r=$db->execute_query("SELECT t.ENGINE,c.DATA_TYPE,c.CHARACTER_MAXIMUM_LENGTH,c.CHARACTER_SET_NAME,c.COLLATION_NAME,c.IS_NULLABLE,c.COLUMN_DEFAULT,c.EXTRA,c.COLUMN_COMMENT,c.COLUMN_KEY FROM information_schema.TABLES t LEFT JOIN information_schema.COLUMNS c ON c.TABLE_SCHEMA=t.TABLE_SCHEMA AND c.TABLE_NAME=t.TABLE_NAME AND c.COLUMN_NAME='address_city' WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=?",[$t])->fetch_all(MYSQLI_ASSOC);
        if(!$r&&$t===$candidate){$info[$t]='ABSENT';continue;}
        if(count($r)!==1)llsd_fail('CITY_SCHEMA_MISSING');
        $info[$t]=$r[0]['CHARACTER_MAXIMUM_LENGTH'];
        $sql=llp_city_sql($t,$r[0]);
        if($sql){
            $idx=$db->execute_query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME='address_city'",[$t]);
            if((int)$idx->fetch_row()[0]!==0)llsd_fail('CITY_INDEX_REVIEW');
            $ddl[]=$sql;
        }
    }
    if($info[$candidate]==='ABSENT')$ddl[]="CREATE TABLE `$candidate` LIKE `$live`";
    elseif(max(255,(int)$info[$candidate])!==max(255,(int)$info[$live]))llsd_fail('CITY_TARGET_MISMATCH');
    return ['current'=>$info,'ddl'=>$ddl];
}
function llp_schema(mysqli $db,bool $apply): array {
    $lock=lls1_wp_lock_name();$pub=lls1_wp_publication_lock();
    lls1_wp_get_lock($db,$lock);lls1_wp_get_lock($db,$pub);
    try{
        lls1_wp_old_stopped($db);
        $row=$db->query("SELECT option_value FROM ".LLP_PREFIX."options WHERE option_name='ll_delivery_sync_state_v2'")->fetch_row();
        if($row){
            $state=json_decode($row[0],true,32,JSON_THROW_ON_ERROR);
            if(($state['attempt']['phase']??null)!=='IDLE'||($state['attempt']['inflight']??null)!==null)llsd_fail('CYCLE_BUSY');
        }
        // Check the production engine supports the exact locking syntax used for live proof.
        if(!$db->query("SELECT point_id FROM ".LLP_PREFIX."fivepost_pickup_points WHERE 1=0 FOR SHARE"))llsd_fail('LOCK_SYNTAX');
        $plan=llp_plan($db);
        if(!$apply)return $plan;
        if(llp_enabled('directory')||llp_enabled('sales')||llp_enabled('dispatch')||llp_enabled('mail'))llsd_fail('MIGRATION_SCOPE');
        if(!$db->query('SET SESSION lock_wait_timeout=5'))llsd_fail('DDL_TIMEOUT');
        foreach($plan['ddl'] as $sql)if(!$db->query($sql))llsd_fail('DDL_STOP');
        $after=llp_plan($db);
        if($after['ddl'])llsd_fail('DDL_READBACK');
        (new Lls1AtomicPublisher($db,LLP_PREFIX,$lock,lls1_vendor_columns()))->assertReady();
        return ['schema'=>'VERIFIED','columns'=>$after['current']];
    }finally{lls1_wp_release($db,$pub);lls1_wp_release($db,$lock);}
}
