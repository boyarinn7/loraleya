<?php
/** Durable one-shot shipment reservation. No transport, DDL or WP writes on
 * include. Uses existing unique options key in an isolated InnoDB database.
 * A reservation survives the loss of the PHP process/HTTP response.
 * No release/retry operation in this scope, even on a reported refusal.
 */
require_once __DIR__.'/single-scan-shipment-expected.php';
interface Lls1A4Ledger {
    public function reserve(int $id,string $sender,string $bodyDigest,string $owner,int $now): array;
    public function finish(int $id,string $owner,$http,$created,$identifiersVerified,int $now): array;
}
final class Lls1ShipmentReservation implements Lls1A4Ledger {
    private mysqli $db;
    private string $options;
    public function __construct(mysqli $db,string $prefix) {
        if(!in_array($prefix,['wpstg0_','lls1test_'],true))llsd_fail('SHIP_RESERVE_SCOPE');
        $this->db=$db;$this->options=$prefix.'options';
    }
    private function q(string $sql,array $args=[]) {
        $r=$this->db->execute_query($sql,$args);
        if($r===false)llsd_fail('SHIP_RESERVE_SQL');return $r;
    }
    private function ready(): void {
        $r=$this->q('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$this->options])->fetch_all(MYSQLI_ASSOC);
        if(count($r)!==1||strtoupper((string)$r[0]['ENGINE'])!=='INNODB')llsd_fail('SHIP_RESERVE_ENGINE');
        $r=$this->q("SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? GROUP BY INDEX_NAME HAVING MAX(NON_UNIQUE)=0 AND COUNT(*)=1 AND MAX(COLUMN_NAME)='option_name' AND MAX(SUB_PART) IS NULL",[$this->options]);
        if(!$r->num_rows)llsd_fail('SHIP_RESERVE_UNIQUE');
        $r=$this->q('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE EVENT_OBJECT_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?',[$this->options])->fetch_row();
        if((int)$r[0]!==0)llsd_fail('SHIP_RESERVE_TRIGGER');
    }
    private function tx(callable $fn) {
        $this->ready();
        $this->q('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        if(!$this->db->begin_transaction())llsd_fail('SHIP_RESERVE_BEGIN');
        $commit=false;
        try{
            $r=$fn();$commit=true;
            if(!$this->db->commit())llsd_fail('SHIP_RESERVE_COMMIT');
            return $r;
        }catch(Throwable $e){
            try{$ok=$this->db->rollback();}catch(Throwable $ignored){$ok=false;}
            if($commit||!$ok)throw new RuntimeException('SHIP_RESERVATION_UNKNOWN',0,$e);
            if($e instanceof mysqli_sql_exception&&in_array($e->getCode(),[1062,1205,1213],true))llsd_fail('SHIP_ALREADY_RESERVED_OR_BUSY');
            throw $e;
        }
    }
    private function key(int $id): string {
        if($id<1)llsd_fail('SHIP_RESERVE_ID');
        return 'lls1_ship_order_'.$id;
    }
    private function senderKey(string $sender): string {
        if(!preg_match('/\A[0-9]{14,80}\z/D',$sender))llsd_fail('SHIP_RESERVE_SENDER');
        // Reserve stable sender number globally in this shop, even across a
        // change of WC internal ID. Do not retain recipients or body.
        return 'lls1_ship_sender_'.hash('sha256',$sender);
    }
    private function raw(string $key): ?string {
        $r=$this->q("SELECT option_value,autoload FROM `{$this->options}` WHERE option_name=? FOR UPDATE",[$key])->fetch_all(MYSQLI_ASSOC);
        if(!$r)return null;
        if(count($r)!==1||!in_array($r[0]['autoload'],['no','off'],true))llsd_fail('SHIP_RESERVE_STATE');
        return $r[0]['option_value'];
    }
    private function insert(string $key,string $raw): void {
        $this->q("INSERT INTO `{$this->options}` (option_name,option_value,autoload) VALUES (?,?,'no')",[$key,$raw]);
        if($this->db->affected_rows!==1||$this->raw($key)!==$raw)llsd_fail('SHIP_RESERVE_WRITE');
    }
    public function reserve(int $id,string $sender,string $bodyDigest,string $owner,int $now): array {
        if(!lls1_hash($bodyDigest)||!lls1_hash($owner)||$now<=0)llsd_fail('SHIP_RESERVE_INPUT');
        $key=$this->key($id);$sk=$this->senderKey($sender);
        return $this->tx(function()use($id,$sender,$bodyDigest,$owner,$now,$key,$sk){
            // Always lock in same order. UNIQUE inserts are the final arbiter
            // if another process starts between the two SELECTs.
            if($this->raw($key)!==null||$this->raw($sk)!==null)llsd_fail('SHIP_ALREADY_RESERVED_OR_BUSY');
            $r=['schema'=>1,'order_id'=>$id,'sender'=>$sender,'digest'=>$bodyDigest,'owner'=>$owner,'at'=>$now,'state'=>'RESERVED'];
            $raw=json_encode($r,JSON_THROW_ON_ERROR);
            $this->insert($key,$raw);
            $this->insert($sk,json_encode(['order_id'=>$id,'owner'=>$owner],JSON_THROW_ON_ERROR));
            return $r;
        });
    }
    /** Never classify a reservation as unsent due to age. A stale RESERVED
     * is operationally UNKNOWN and needs external reconciliation.
     */
    public function read(int $id): ?array {
        return $this->tx(function()use($id){
            $raw=$this->raw($this->key($id));if($raw===null)return null;
            $r=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if(($r['order_id']??null)!==$id||!in_array($r['state']??null,['RESERVED','UNKNOWN','REFUSED','CREATED'],true))llsd_fail('SHIP_RESERVE_STATE');
            return $r;
        });
    }
    /** Caller passes the normalized response plus separately verified,
     * saved remote identifiers. Only exact matching owner may finish.
     * An explicit refusal still requires a separate authorized resolution,
     * not a second reservation. Lost final commit response is UNKNOWN.
     */
    public function finish(int $id,string $owner,$http,$created,$identifiersVerified,int $now): array {
        if(!lls1_hash($owner)||$now<=0)llsd_fail('SHIP_RESERVE_INPUT');
        $key=$this->key($id);
        return $this->tx(function()use($key,$id,$owner,$http,$created,$identifiersVerified,$now){
            $raw=$this->raw($key);if(!is_string($raw))llsd_fail('SHIP_RESERVE_MISSING');
            $r=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if(($r['state']??null)!=='RESERVED'||($r['order_id']??null)!==$id||($r['owner']??null)!==$owner
                ||!is_int($r['at']??null)||$now<$r['at'])llsd_fail('SHIP_RESERVE_OWNER');
            $sender=$this->raw($this->senderKey($r['sender']));
            if(!is_string($sender)||json_decode($sender,true,32,JSON_THROW_ON_ERROR)!==['order_id'=>$id,'owner'=>$owner])llsd_fail('SHIP_RESERVE_STATE');
            $r['state']=lls1_ship_result($http,$created,$identifiersVerified);$r['finished_at']=$now;
            $next=json_encode($r,JSON_THROW_ON_ERROR);
            $this->q("UPDATE `{$this->options}` SET option_value=? WHERE option_name=? AND BINARY option_value=BINARY ?",[$next,$key,$raw]);
            if($this->db->affected_rows!==1||$this->raw($key)!==$next)llsd_fail('SHIP_RESERVE_CAS');
            return $r;
        });
    }
}
