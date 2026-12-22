<?php
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(64);
class FixtureLedger implements Lls1A4Ledger {
    public array $records=[];
    function reserve(int $id,string $sender,string $bodyDigest,string $owner,int $now): array {
        if(isset($this->records[$id]))llsd_fail('SHIP_ALREADY_RESERVED_OR_BUSY');
        return $this->records[$id]=['sender'=>$sender,'owner'=>$owner,'state'=>'RESERVED'];
    }
    function finish(int $id,string $owner,$http,$created,$identifiersVerified,int $now): array {
        if($this->records[$id]['owner']!==$owner)throw new RuntimeException();
        $this->records[$id]['state']=lls1_ship_result($http,$created,$identifiersVerified);
        return $this->records[$id];
    }
}
