<?php
/** Transactional publication kernel, staging/isolated SQL fixture only.
 * No WordPress registration, network requests or automatic schema changes.
 * Caller owns a dedicated nonpersistent mysqli connection and the common
 * writer mutex, and has sealed the complete candidate under that mutex.
 */
require_once __DIR__.'/single-scan-vendor.php';

final class Lls1AtomicPublisher {
    private mysqli $db;
    private string $live;
    private string $candidate;
    private string $options;
    private string $tariffs;
    private string $lock;
    private array $columns;
    const STATE_KEY='ll_delivery_sync_state_v2';

    public function __construct(mysqli $db,string $prefix,string $lock,array $columns) {
        if (!in_array($prefix,['wpstg0_','lls1test_'],true)
            ||!preg_match('/\A[A-Za-z0-9_:.-]{1,64}\z/D',$lock)) llsd_fail('PUBLISH_SCOPE');
        if (!$columns||!llsd_list($columns)||count(array_unique($columns))!==count($columns)
            ||!in_array('id',$columns,true)||!in_array('is_active',$columns,true)
            ||!in_array('date_sync',$columns,true)||in_array('point_id',$columns,true)) llsd_fail('PUBLISH_COLUMNS');
        foreach($columns as $c) if(!is_string($c)||!preg_match('/\A[a-z][a-z0-9_]*\z/D',$c)) llsd_fail('PUBLISH_COLUMNS');
        $this->db=$db;$this->live=$prefix.'fivepost_pickup_points';
        $this->candidate=$prefix.'llsd_candidate';$this->options=$prefix.'options';
        $this->lock=$lock;$this->columns=$columns;$this->tariffs=$prefix.'fivepost_tarifs';
        if(!in_array('rates',$columns,true)) llsd_fail('PUBLISH_COLUMNS');
    }
    private function q(string $sql,array $args=[]) {
        $r=$this->db->execute_query($sql,$args);
        if($r===false) llsd_fail('PUBLISH_SQL');
        return $r;
    }
    private function rows(string $sql,array $args=[]): array {
        $r=$this->q($sql,$args);
        if(!($r instanceof mysqli_result)) llsd_fail('PUBLISH_SQL_RESULT');
        try{return $r->fetch_all(MYSQLI_ASSOC);}finally{$r->free();}
    }
    private function scalar(string $sql,array $args=[]) {
        $r=$this->rows($sql,$args);
        if(count($r)!==1||count($r[0])!==1) llsd_fail('PUBLISH_SQL_RESULT');
        return reset($r[0]);
    }
    private function owned(): void {
        if((string)$this->scalar('SELECT IS_USED_LOCK(?) = CONNECTION_ID()',[$this->lock])!=='1') llsd_fail('PUBLISH_MUTEX');
    }
    private function schema(): void {
        $names=[$this->live,$this->candidate,$this->options,$this->tariffs];
        $r=$this->rows('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (?,?,?,?)',$names);
        if(count($r)!==4) llsd_fail('PUBLISH_ENGINE');
        foreach($r as $x) if(strtoupper((string)$x['ENGINE'])!=='INNODB') llsd_fail('PUBLISH_ENGINE');
        if((int)$this->scalar('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE EVENT_OBJECT_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN (?,?,?,?)',$names)!==0) llsd_fail('PUBLISH_TRIGGER');
        // Compare all declared fields and types; no implicit defaults or generated fields.
        $s=[];
        foreach([$this->live,$this->candidate] as $t) {
            $r=$this->rows('SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$t]);
            $cols=array_column($r,'COLUMN_NAME');$expected=array_merge(['point_id'],$this->columns);
            sort($cols);sort($expected);if($cols!==$expected) llsd_fail('PUBLISH_COLUMNS');
            foreach($r as $x) {
                if($x['COLUMN_NAME']==='point_id') {
                    if($x['EXTRA']!=='auto_increment') llsd_fail('PUBLISH_COLUMNS');
                } elseif($x['EXTRA']!==''&& !($x['COLUMN_NAME']==='date_sync'&&$x['EXTRA']==='DEFAULT_GENERATED'&&preg_match('/\Acurrent_timestamp(?:\(\))?\z/iD',(string)$x['COLUMN_DEFAULT']))) llsd_fail('PUBLISH_COLUMNS');
            }
            $s[]=$r;
        }
        if($s[0]!==$s[1]) llsd_fail('PUBLISH_SCHEMA_MISMATCH');
        foreach([[$this->live,'id'],[$this->candidate,'id'],[$this->live,'point_id'],[$this->candidate,'point_id'],[$this->options,'option_name'],[$this->tariffs,'tname'],[$this->tariffs,'tarif_id']] as [$t,$key]) {
            $r=$this->rows('SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? GROUP BY INDEX_NAME HAVING MAX(NON_UNIQUE)=0 AND COUNT(*)=1 AND MAX(COLUMN_NAME)=? AND MAX(SUB_PART) IS NULL',[$t,$key]);
            if(!$r) llsd_fail('PUBLISH_UNIQUE_KEY');
        }
        // Do not admit cascade or foreign-key interactions with unreviewed tables.
        if((int)$this->scalar('SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE (TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (?,?,?,?) AND REFERENCED_TABLE_NAME IS NOT NULL) OR (REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IN (?,?,?,?))',array_merge($names,$names))!==0) llsd_fail('PUBLISH_FOREIGN_KEY');
    }
    public function assertOwned(): void {$this->owned();}
    public function assertReady(): void {$this->owned();$this->schema();}
    private function state(string $expected): array {
        $r=$this->rows("SELECT option_value,autoload FROM `{$this->options}` WHERE option_name=? FOR UPDATE",[self::STATE_KEY]);
        if(count($r)!==1||!is_string($r[0]['option_value'])||!hash_equals($expected,$r[0]['option_value'])
            ||!in_array($r[0]['autoload'],['no','off'],true)) llsd_fail('PUBLISH_STALE_STATE');
        $s=json_decode($expected,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($s)||($s['schema']??null)!==2||($s['attempt']['phase']??null)!=='LOADING') llsd_fail('PUBLISH_STALE_STATE');
        return $s;
    }
    private function projections(string $table,callable $project,?array $window=null,string $rowLock='FOR UPDATE'): Generator {
        if(!in_array($rowLock,['FOR UPDATE','FOR SHARE'],true))llsd_fail('PUBLISH_ROW_LOCK');
        $fields=implode(',',array_map(fn($c)=>in_array($c,['latitude','longitude'],true)?"`$c`+0e0 AS `$c`":"`$c`",$this->columns));
        // Keyset paging bounds PHP memory. The application mutex excludes all writers.
        $last='';$count=0;
        while(true) {
            $batch=$this->rows("SELECT $fields FROM `$table` WHERE is_active=1 AND id>? ORDER BY id LIMIT 500 $rowLock",[$last]);
            if(!$batch) break;
            foreach($batch as $r) {
                $id=llsd_uuid($r['id']??null);
                if($r['id']!==$id||$id<=$last||++$count>250000) llsd_fail('PUBLISH_ROW_ORDER');
                $last=$id;
                $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)$r['date_sync'],new DateTimeZone('UTC'));
                if(!$date||$date->format('Y-m-d H:i:s')!==$r['date_sync']||$date->getTimestamp()<=0
                    ||($window!==null&&($date->getTimestamp()<$window[0]||$date->getTimestamp()>$window[1]))) llsd_fail('PUBLISH_ROW_DATE');
                $p=$project($r);
                if(!is_array($p)||($p['id']??null)!==$id) llsd_fail('PUBLISH_PROJECTION');
                yield $p;
            }
        }
    }
    /** Exact proof of current active projection and tariff registry.
     * Caller starts a REPEATABLE READ transaction, holds the publication
     * mutex and retains this connection through checkout/order save.
     * Full primary-key scan locks existing rows and insertion gaps, including
     * inactive/invalid rows; never use a count or cached proof alone.
     */
    public function lockLiveProof(array $p,callable $project): void {
        $this->assertReady();
        if(($p['integrity']??null)!==true||!lls1_hash($p['digest']??null)
            ||!lls1_hash($p['tariff_digest']??null)||!is_int($p['count']??null)||$p['count']<1
            ||!is_int($p['verified_at']??null)||$p['verified_at']<=0)llsd_fail('LIVE_PROOF_REQUIRED');
        $active=0;$last=0;
        while(true){
            $rows=$this->rows("SELECT point_id,is_active FROM `{$this->live}` FORCE INDEX(PRIMARY) WHERE point_id>? ORDER BY point_id LIMIT 500 FOR SHARE",[$last]);
            if(!$rows)break;
            foreach($rows as $r){
                $id=(int)$r['point_id'];
                if($id<=$last||!in_array((string)$r['is_active'],['0','1'],true))llsd_fail('LIVE_ROW_INVALID');
                $last=$id;if((string)$r['is_active']==='1')++$active;
            }
        }
        // Reject unexpected nonpositive point_id as well, including invalid
        // active flags that might otherwise be excluded from a projection.
        if($this->rows("SELECT point_id FROM `{$this->live}` FORCE INDEX(PRIMARY) WHERE point_id<=0 FOR SHARE"))llsd_fail('LIVE_ROW_INVALID');
        $idx=lls1_index($this->projections($this->live,$project,[1,$p['verified_at']],'FOR SHARE'));
        if($active!==$p['count']||count($idx)!==$active||!hash_equals($p['digest'],llsd_fingerprint($idx))
            ||!hash_equals($p['tariff_digest'],$this->tariffProof('FOR SHARE')))llsd_fail('LIVE_PROOF_MISMATCH');
        $this->owned();
    }
    private function tariffProof(string $rowLock='FOR UPDATE'): string {
        if(!in_array($rowLock,['FOR UPDATE','FOR SHARE'],true))llsd_fail('PUBLISH_ROW_LOCK');
        $rows=$this->rows("SELECT tarif_id,tname FROM `{$this->tariffs}` ORDER BY tarif_id $rowLock");
        $out=[];
        foreach($rows as $r){
            $id=(string)$r['tarif_id'];$name=$r['tname'];
            if(!preg_match('/\A[1-9][0-9]*\z/D',$id)||!is_string($name)||$name===''||isset($out[$name]))llsd_fail('PUBLISH_TARIFF_TABLE');
            $out[$name]=$id;
        }
        if(!isset($out['WP_Auto_Tarif']))llsd_fail('PUBLISH_TARIFF_AUTO_MISSING');
        return llsd_fingerprint($out);
    }
    private function differentColumns(): string {
        $cols=array_filter($this->columns,fn($c)=>$c!=='date_sync');
        return 'NOT ('.implode(' AND ',array_map(fn($c)=>"(BINARY l.`$c` <=> BINARY c.`$c`)",$cols)).')';
    }
    private function apply(): void {
        $live="`{$this->live}`";$candidate="`{$this->candidate}`";
        $diff=$this->differentColumns();
        $set=implode(',',array_map(fn($c)=>"l.`$c`=c.`$c`",array_filter($this->columns,fn($c)=>$c!=='id')));
        $cols=implode(',',array_map(fn($c)=>"`$c`",$this->columns));
        $from=implode(',',array_map(fn($c)=>"c.`$c`",$this->columns));
        // Keep historic point_id and inactive rows; no DDL or TRUNCATE.
        $this->q("UPDATE $live l LEFT JOIN $candidate c ON c.id=l.id SET l.is_active=0 WHERE l.is_active=1 AND c.id IS NULL");
        $this->q("UPDATE $live l JOIN $candidate c ON c.id=l.id SET $set WHERE $diff");
        $this->q("INSERT INTO $live ($cols) SELECT $from FROM $candidate c LEFT JOIN $live l ON l.id=c.id WHERE l.id IS NULL");
    }

    private function tariffNames(): array {
        $names=[];$last='';
        while(true){
            $rows=$this->rows("SELECT id,rates FROM `{$this->candidate}` WHERE id>? ORDER BY id LIMIT 500 FOR UPDATE",[$last]);
            if(!$rows)break;
            foreach($rows as $r){
                $last=llsd_uuid($r['id']);
                foreach(lls1_vendor_tariff_names(json_decode($r['rates'],true,64,JSON_THROW_ON_ERROR)) as $name)$names[$name]=true;
                if(count($names)>1024)llsd_fail('PUBLISH_TARIFF_COUNT');
            }
        }
        if(!$names)llsd_fail('PUBLISH_TARIFF_EMPTY');
        return array_keys($names);
    }
    private function applyTariffs(array $names): void {
        // Do not delete/rename existing plans or change settings/tarif_id.
        // Read exact bytes; a case-insensitive alias is not silently accepted.
        $before=$this->rows("SELECT tarif_id,tname FROM `{$this->tariffs}` ORDER BY tarif_id FOR UPDATE");
        $existing=[];
        foreach($before as $r){
            $n=$r['tname'];if(!is_string($n)||$n===''||isset($existing[$n]))llsd_fail('PUBLISH_TARIFF_TABLE');
            $existing[$n]=(string)$r['tarif_id'];
        }
        if(!isset($existing['WP_Auto_Tarif']))llsd_fail('PUBLISH_TARIFF_AUTO_MISSING');
        foreach($names as $n)if(!isset($existing[$n])){
            $this->q("INSERT INTO `{$this->tariffs}` (tname) VALUES (?)",[$n]);
            if($this->db->affected_rows!==1)llsd_fail('PUBLISH_TARIFF_WRITE');
        }
        $after=$this->rows("SELECT tarif_id,tname FROM `{$this->tariffs}` ORDER BY tarif_id FOR UPDATE");
        $actual=[];foreach($after as $r)$actual[$r['tname']]=(string)$r['tarif_id'];
        foreach($existing as $n=>$id)if(($actual[$n]??null)!==$id)llsd_fail('PUBLISH_TARIFF_ID');
        foreach($names as $n)if(!isset($actual[$n]))llsd_fail('PUBLISH_TARIFF_MISSING');
    }
    private function assertEffectiveColumns(): void {
        $diff=$this->differentColumns();
        $n=$this->scalar("SELECT COUNT(*) FROM `{$this->live}` l JOIN `{$this->candidate}` c ON l.id=c.id WHERE $diff");
        if((int)$n!==0) llsd_fail('PUBLISH_UNPROJECTED_DIFF');
    }
    /**
     * $project maps every effective field for installed vendor version.
     * $approve receives aggregate changes and candidate evidence; no default
     * approval. Runtime must bind it to a reviewed anomaly policy.
     * $token ties the sealed candidate to the durable owned attempt.
     */
    public function publish(array $manifest,string $expectedRaw,string $token,string $generation,int $now,callable $project,callable $approve,?string $requiredTariff=null): array {
        if(!lls1_hash($token)||!lls1_hash($generation)||!llsd_manifest_ready($manifest)
            ||$now<$manifest['started']||$now-$manifest['started']>1800) llsd_fail('PUBLISH_INPUT');
        $this->owned();$this->schema();
        // SET TRANSACTION fails if already in a transaction. No wpdb retry layer.
        $this->q('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        if(!$this->db->begin_transaction()) llsd_fail('PUBLISH_BEGIN');
        $commitStarted=false;
        try{
            $s=$this->state($expectedRaw);
            if(($s['attempt']['inflight']??null)!==null||($s['attempt']['candidate_token']??null)!==$token
                ||($s['attempt']['manifest_digest']??null)!==llsd_fingerprint($manifest)) llsd_fail('PUBLISH_CANDIDATE_BINDING');
            $this->owned();
            if((int)$this->scalar("SELECT COUNT(*) FROM `{$this->candidate}` WHERE is_active IS NULL OR is_active<>1")!==0) llsd_fail('PUBLISH_CANDIDATE_ROWS');
            if((int)$this->scalar("SELECT COUNT(*) FROM `{$this->live}` WHERE is_active IS NULL OR is_active NOT IN (0,1)")!==0) llsd_fail('PUBLISH_LIVE_ROWS');
            $e=lls1_evidence($manifest,$this->projections($this->candidate,$project,[$manifest['started'],$now]));
            $old=lls1_index($this->projections($this->live,$project));
            $published=$s['published']??null;
            if(is_array($published)&&($published['integrity']??null)===true
                &&(($published['digest']??null)!==llsd_fingerprint($old)||($published['count']??null)!==count($old)
                    ||($published['tariff_digest']??null)!==$this->tariffProof())) llsd_fail('PUBLISH_OLD_PROOF_MISMATCH');
            $new=$manifest['expected'];$changed=0;
            foreach($new as $id=>$hash) if(isset($old[$id])&&!hash_equals($old[$id],$hash)) $changed++;
            $delta=['added'=>count(array_diff_key($new,$old)),'removed'=>count(array_diff_key($old,$new)),'changed'=>$changed,
                'old_count'=>count($old),'new_count'=>count($new),'same'=>llsd_fingerprint($old)===$e['digest']];
            $names=$this->tariffNames();sort($names,SORT_STRING);
            if($requiredTariff!==null&&($requiredTariff===''||($requiredTariff!=='WP_Auto_Tarif'&&!in_array($requiredTariff,$names,true))))llsd_fail('PUBLISH_CONTRACT_TARIFF_MISSING');
            if($approve($delta,$e,$names)!==true) llsd_fail('PUBLISH_ANOMALY_REVIEW');
            $this->applyTariffs($names);
            if(!$delta['same']) $this->apply();
            $this->assertEffectiveColumns();
            if(lls1_evidence($manifest,$this->projections($this->live,$project))!==$e) llsd_fail('PUBLISH_VERIFY');
            $this->owned();
            $next=lls1_success($s,$e,$generation,$now);
            $next['published']['tariff_digest']=$this->tariffProof();
            $next['published']['notice_epoch']=$token;
            $raw=json_encode($next,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $this->q("UPDATE `{$this->options}` SET option_value=? WHERE option_name=? AND BINARY option_value=BINARY ?",[$raw,self::STATE_KEY,$expectedRaw]);
            if($this->db->affected_rows!==1||$this->scalar("SELECT option_value FROM `{$this->options}` WHERE option_name=?",[self::STATE_KEY])!==$raw) llsd_fail('PUBLISH_STATE_CAS');
            $this->owned();$commitStarted=true;
            if(!$this->db->commit()) llsd_fail('PUBLISH_COMMIT');
            return ['state'=>$next,'delta'=>$delta,'evidence'=>$e];
        }catch(Throwable $e){
            // A lost COMMIT response may mean success: never blindly retry.
            try{$rolledBack=$this->db->rollback();}catch(Throwable $ignored){$rolledBack=false;}
            if($commitStarted||!$rolledBack) throw new RuntimeException('PUBLICATION_OUTCOME_UNKNOWN',0,$e);
            throw $e;
        }
    }
}
