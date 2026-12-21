<?php
/** Durable candidate-page staging. No HTTP, hooks or DDL. Each operation is
 * short and transactional; never hold a transaction across a network call.
 * The controller must exclude the legacy writer and use the same named lock.
 */
require_once __DIR__.'/single-scan-publish.php';
final class Lls1CandidateStore {
    const MANIFEST_KEY='ll_delivery_sync_manifest_v2';
    private mysqli $db;
    private string $options;
    private string $candidate;
    private Lls1AtomicPublisher $publisher;
    private int $size;
    public function __construct(mysqli $db,string $prefix,string $lock,int $size=1000) {
        if($size<1||$size>1000||($prefix!=='lls1test_'&&$size!==1000))llsd_fail('CANDIDATE_SIZE');
        $this->publisher=new Lls1AtomicPublisher($db,$prefix,$lock,lls1_vendor_columns());
        $this->db=$db;$this->options=$prefix.'options';$this->candidate=$prefix.'llsd_candidate';$this->size=$size;
    }
    /** Diagnostics only: never log SQL, bound values, raw messages, IDs or credentials. */
    private function sqlFailure(string $operation,int $errno,string $state,string $message,?int $page,?int $row): void {
        try {
            $state=preg_match('/\A[0-9A-Z]{5}\z/D',$state)?$state:'UNKNOWN';
            $column='unknown';
            if(in_array($errno,[1048,1264,1366,1406],true)
                &&preg_match("/column '([a-z][a-z0-9_]*)'/i",$message,$m)
                &&in_array($m[1],array_merge(lls1_vendor_columns(),['option_name','option_value','autoload','point_id']),true))
                $column=$m[1];
            error_log(sprintf('Lora A3 SQL failure op=%s errno=%d sqlstate=%s column=%s page_index=%s row_ordinal=%s',
                $operation,$errno,$state,$column,$page===null?'unknown':(string)$page,$row===null?'unknown':(string)$row));
        }catch(Throwable $ignored){}
    }
    private function q($sql,$args=[],string $operation='other',?int $page=null,?int $row=null) {
        try{$r=$this->db->execute_query($sql,$args);}
        catch(mysqli_sql_exception $e){
            $this->sqlFailure($operation,(int)$e->getCode(),$e->getSqlState(),$e->getMessage(),$page,$row);
            throw $e;
        }
        if($r===false){
            $this->sqlFailure($operation,$this->db->errno,$this->db->sqlstate,$this->db->error,$page,$row);
            llsd_fail('CANDIDATE_SQL');
        }
        return $r;
    }
    private function option($key) {
        $r=$this->q("SELECT option_value,autoload FROM `{$this->options}` WHERE option_name=? FOR UPDATE",[$key],$key===self::MANIFEST_KEY?'manifest_read':'state_read')->fetch_all(MYSQLI_ASSOC);
        if(!$r)return null;
        if(count($r)!==1||!in_array($r[0]['autoload'],['no','off'],true))llsd_fail('CANDIDATE_OPTION');
        return $r[0]['option_value'];
    }
    private function put($key,$prior,$value,?int $page=null) {
        $op=$key===self::MANIFEST_KEY?'manifest':'state';
        $raw=json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if(strlen($raw)>48*1024*1024)llsd_fail('CANDIDATE_STATE_SIZE');
        if($prior===null)$this->q("INSERT INTO `{$this->options}` (option_name,option_value,autoload) VALUES (?,?,'no')",[$key,$raw],$op.'_insert',$page);
        elseif($prior!==$raw)$this->q("UPDATE `{$this->options}` SET option_value=? WHERE option_name=? AND BINARY option_value=BINARY ?",[$raw,$key,$prior],$op.'_update',$page);
        if($this->option($key)!==$raw)llsd_fail('CANDIDATE_CAS');
        return $raw;
    }
    private function transaction(callable $fn) {
        $this->publisher->assertReady();
        $this->q('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ',[],'transaction_isolation');
        if(!$this->db->begin_transaction())llsd_fail('CANDIDATE_BEGIN');
        $commit=false;
        try{
            $result=$fn();
            $this->publisher->assertOwned();
            $commit=true;if(!$this->db->commit())llsd_fail('CANDIDATE_COMMIT');
            return $result;
        }catch(Throwable $e){
            try{$ok=$this->db->rollback();}catch(Throwable $ignored){$ok=false;}
            if($commit||!$ok)throw new RuntimeException('CANDIDATE_OUTCOME_UNKNOWN',0,$e);
            throw $e;
        }
    }
    private function read(): array {
        $raw=$this->option(Lls1AtomicPublisher::STATE_KEY);
        $s=$raw===null?lls1_empty_state():json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($s)||($s['schema']??null)!==2||!is_array($s['attempt']??null))llsd_fail('CANDIDATE_STATE');
        return [$raw,$s];
    }
    private function cycle($s,$token,$source,$owner,$now,$checkTime=true): array {
        $a=$s['attempt'];
        if(($a['phase']??null)!=='LOADING'||!lls1_hash($token)||($a['candidate_token']??null)!==$token
            ||!lls1_hash($source)||($a['source']??null)!==$source||!is_int($owner)||$owner<=0||($a['owner']??null)!==$owner
            ||!is_int($now)||!is_int($a['started']??null)||$now<$a['started']
            ||($checkTime&&$now-$a['started']>=1800))llsd_fail('CANDIDATE_CYCLE');
        return $a;
    }
    private function manifest($a): array {
        $raw=$this->option(self::MANIFEST_KEY);
        if(!is_string($raw))llsd_fail('CANDIDATE_MANIFEST');
        $m=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
        if(!is_array($m)||($m['started']??null)!==$a['started']||($m['next']??null)!==$a['next']
            ||($a['manifest_digest']??null)!==llsd_fingerprint($m))llsd_fail('CANDIDATE_MANIFEST');
        return [$raw,$m];
    }
    /** Global retry floor survives source changes, abandon and FAILED.
     * It is not a provider quota estimate. Saturate rather than shorten
     * an oversized valid Retry-After.
     */
    public static function retryFloor(int $now,int $delay): int {
        if($now<=0||$delay<0)llsd_fail('CANDIDATE_RETRY_TIME');
        return $delay>PHP_INT_MAX-$now?PHP_INT_MAX:$now+$delay;
    }
    private function cooldown(array $s): int {
        $v=$s['cooldown_until']??0;
        if(!is_int($v)||$v<0)llsd_fail('CANDIDATE_RETRY_TIME');
        return $v;
    }
    public function begin(string $token,string $source,int $owner,int $now,bool $reviewedFailures=false): array {
        if(!lls1_hash($token)||!lls1_hash($source)||$owner<=0||$now<=0)llsd_fail('CANDIDATE_INPUT');
        return $this->transaction(function()use($token,$source,$owner,$now,$reviewedFailures){
            [$raw,$s]=$this->read();$s=lls1_begin($s);
            if($now<$this->cooldown($s))llsd_fail('CANDIDATE_PROVIDER_WAIT');
            if(($s['attempt']['failures']??0)>=3&&!$reviewedFailures)llsd_fail('FAILURE_REVIEW_REQUIRED');
            if(!is_int($s['attempt']['failures']??null)||$s['attempt']['failures']<0)llsd_fail('CANDIDATE_STATE');
            // No writes to the live directory. A previous incomplete candidate
            // can be discarded only when state is not LOADING.
            $this->q("DELETE FROM `{$this->candidate}`",[],'candidate_clear');
            $m=llsd_manifest_new($this->size,$now);
            $s['attempt']=array_merge($s['attempt'],['candidate_token'=>$token,'source'=>$source,'owner'=>$owner,'started'=>$now,
                'next'=>0,'sealed'=>false,'manifest_digest'=>llsd_fingerprint($m),'inflight'=>null,'not_before'=>$now,'retries'=>0]);
            $this->put(self::MANIFEST_KEY,$this->option(self::MANIFEST_KEY),$m);
            $this->put(Lls1AtomicPublisher::STATE_KEY,$raw,$s);return $s;
        });
    }
    public function claim(string $token,string $source,int $owner,string $request,int $now): array {
        if(!lls1_hash($request))llsd_fail('CANDIDATE_REQUEST');
        return $this->transaction(function()use($token,$source,$owner,$request,$now){
            [$raw,$s]=$this->read();$a=$this->cycle($s,$token,$source,$owner,$now);[, $m]=$this->manifest($a);
            if(!array_key_exists('inflight',$a)||$a['inflight']!==null||$m['last'])llsd_fail('CANDIDATE_BUSY_OR_SEALED');
            $floor=max($a['not_before'],$this->cooldown($s));
            if($now<$floor)return ['wait'=>$floor-$now];
            $s['attempt']['inflight']=$request;
            $this->put(Lls1AtomicPublisher::STATE_KEY,$raw,$s);
            return ['page'=>$a['next'],'request'=>$request,'deadline'=>$a['started']+1800];
        });
    }
    public function store(string $token,string $source,int $owner,string $request,array $page,int $now): array {
        return $this->transaction(function()use($token,$source,$owner,$request,$page,$now){
            [$raw,$s]=$this->read();$a=$this->cycle($s,$token,$source,$owner,$now);
            if(!lls1_hash($request)||($a['inflight']??null)!==$request)llsd_fail('CANDIDATE_REQUEST');
            [$mr,$m]=$this->manifest($a);
            $next=llsd_manifest_page($m,$a['next'],$page,'lls1_vendor_source');
            $cols=lls1_vendor_columns();$fields=implode(',',array_map(fn($c)=>"`$c`",$cols));
            $params=implode(',',array_fill(0,count($cols),'?'));
            $sql="INSERT INTO `{$this->candidate}` ($fields) VALUES ($params)";
            $ordinal=0;
            foreach($page['content'] as $point){
                ++$ordinal;
                if(($point['rate']??null)===null||$point['rate']===[])continue;
                $row=lls1_vendor_row($point,$now);$this->q($sql,array_values($row),'candidate_insert',$a['next'],$ordinal);
                if($this->db->affected_rows!==1)llsd_fail('CANDIDATE_WRITE');
            }
            $s['attempt']['manifest_digest']=llsd_fingerprint($next);$s['attempt']['next']=$next['next'];$s['attempt']['sealed']=llsd_manifest_ready($next);
            $s['attempt']['inflight']=null;$s['attempt']['not_before']=$now+5;$s['attempt']['retries']=0;
            $this->put(self::MANIFEST_KEY,$mr,$next,$a['next']);
            $this->put(Lls1AtomicPublisher::STATE_KEY,$raw,$s,$a['next']);
            return ['next'=>$next['next'],'total'=>$next['total_pages'],'sealed'=>llsd_manifest_ready($next)];
        });
    }
    /** Only after the owning HTTP request has actually returned. No timeout takeover. */
    public function fail(string $token,string $source,int $owner,string $request,int $now,?int $httpStatus=null,?int $retryAfter=null): array {
        return $this->transaction(function()use($token,$source,$owner,$request,$now,$httpStatus,$retryAfter){
            [$raw,$s]=$this->read();$a=$this->cycle($s,$token,$source,$owner,$now,false);
            if(!lls1_hash($request)||($a['inflight']??null)!==$request)llsd_fail('CANDIDATE_REQUEST');
            $retry=$a['retries'];$wait=max($retry===0?15:45,$retryAfter??0);
            $floor=self::retryFloor($now,$wait);
            if($httpStatus===429||($httpStatus!==null&&$retryAfter!==null))
                $s['cooldown_until']=max($this->cooldown($s),$floor);
            if(in_array($httpStatus,[429,500,502,503,504],true)&&$retry<2&&$floor<$a['started']+1800){
                $s['attempt']['inflight']=null;$s['attempt']['retries']=$retry+1;$s['attempt']['not_before']=$floor;
            }else $s=lls1_failed($s);
            $this->put(Lls1AtomicPublisher::STATE_KEY,$raw,$s);return $s;
        });
    }
    /** Browser abort is allowed only BETWEEN requests. A missing MySQL
     * lock does not prove that the prior PHP process has stopped. */
    public function abandon(string $token,int $owner): array {
        return $this->transaction(function()use($token,$owner){
            [$raw,$s]=$this->read();$a=$s['attempt'];
            if(($a['phase']??null)!=='LOADING'||!lls1_hash($token)||($a['candidate_token']??null)!==$token
                ||$owner<=0||($a['owner']??null)!==$owner)llsd_fail('CANDIDATE_CYCLE');
            if(!array_key_exists('inflight',$a)||$a['inflight']!==null)llsd_fail('WORKER_DRAIN_REQUIRED');
            $s=lls1_failed($s);$this->put(Lls1AtomicPublisher::STATE_KEY,$raw,$s);return $s;
        });
    }
    /** CLI-only caller must establish host-side quiescence independently;
     * exact persisted request is mandatory. A timeout is not evidence.
     * Provider wait must be resolved from observed response or support;
     * unknown wait is a HOLD, not an arbitrary number of seconds.
     */
    public function recover(string $token,string $request,bool $workersDrained,int $providerNotBefore,int $now): array {
        if(!$workersDrained||!lls1_hash($token)||!lls1_hash($request)||$now<=0||$providerNotBefore<0)llsd_fail('RECOVERY_NOT_AUTHORIZED');
        return $this->transaction(function()use($token,$request,$providerNotBefore,$now){
            [$raw,$s]=$this->read();$a=$s['attempt'];
            if(($a['phase']??null)!=='LOADING'||($a['candidate_token']??null)!==$token||($a['inflight']??null)!==$request)llsd_fail('RECOVERY_CLAIM_MISMATCH');
            $s['cooldown_until']=max($this->cooldown($s),$providerNotBefore);
            $s=lls1_failed($s);$this->put(Lls1AtomicPublisher::STATE_KEY,$raw,$s);return $s;
        });
    }
    /** Publication refused before commit; candidate is no longer usable.
     * Unknown commit outcomes are deliberately handled outside this method. */
    public function rejectPublication(string $token,string $source,int $owner,int $now,bool $oldMismatch): array {
        return $this->transaction(function()use($token,$source,$owner,$now,$oldMismatch){
            [$raw,$s]=$this->read();$a=$this->cycle($s,$token,$source,$owner,$now,false);[, $m]=$this->manifest($a);
            if(($a['inflight']??null)!==null||!llsd_manifest_ready($m))llsd_fail('CANDIDATE_NOT_SEALED');
            $s=lls1_failed($s);if($oldMismatch)$s=lls1_unsafe($s);
            $this->put(Lls1AtomicPublisher::STATE_KEY,$raw,$s);return $s;
        });
    }
    public function status(): array {
        return $this->transaction(function(){[, $s]=$this->read();return $s;});
    }
    public function sealed(string $token,string $source,int $owner,int $now): array {
        return $this->transaction(function()use($token,$source,$owner,$now){
            [$raw,$s]=$this->read();$a=$this->cycle($s,$token,$source,$owner,$now);[, $m]=$this->manifest($a);
            if(!array_key_exists('inflight',$a)||$a['inflight']!==null||!llsd_manifest_ready($m))llsd_fail('CANDIDATE_NOT_SEALED');
            return ['raw'=>$raw,'manifest'=>$m,'state'=>$s];
        });
    }
}
