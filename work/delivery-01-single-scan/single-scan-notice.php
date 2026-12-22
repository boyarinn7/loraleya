<?php
/** Independent notification boundary. Only synthetic channel on staging.
 * No scheduler for directory updates and no mail on include or CLI tick.
 */
require_once __DIR__.'/single-scan-wordpress.php';
const LLS1_NOTICE_KEY='ll_delivery_sync_notice_v2';
const LLS1_NOTICE_FAILURE_LIMIT=3;
function lls1_notice_codes($s,array $policy): array {
    $fail=$s['attempt']['failures']??0;$out=[];
    if(($policy['mode']??null)==='UNSAFE')$out[]='UNVERIFIED';
    elseif(($policy['mode']??null)==='DEGRADED')$out[]='PVZ_REVIEW_REQUIRED';
    elseif(($policy['notice']??null)==='REFRESH_DUE')$out[]='REFRESH_DUE';
    if(is_int($fail)&&$fail>=LLS1_NOTICE_FAILURE_LIMIT)$out[]='FAILURE_LIMIT';
    return $out;
}
function lls1_notice_code($s,array $policy): string {
    $codes=lls1_notice_codes($s,$policy);
    if(in_array('UNVERIFIED',$codes,true))return 'UNVERIFIED';
    if(in_array('FAILURE_LIMIT',$codes,true))return 'FAILURE_LIMIT';
    return $codes[0]??'OK';
}
/** A successful publication creates a new incident epoch even when the
 * directory is unchanged and no tick observed the intervening OK state.
 */
function lls1_notice_epoch($s): string {
    $p=$s['published']??null;
    return llsd_fingerprint(['generation'=>$p['generation']??null,'verified_at'=>$p['verified_at']??null,
        'notice_epoch'=>$p['notice_epoch']??null]);
}
function lls1_notice_plan($s,array $policy,$prior,int $now,string $owner): array {
    if($now<=0||!lls1_hash($owner))llsd_fail('NOTICE_INPUT');
    $epoch=lls1_notice_epoch($s);
    $active=lls1_notice_codes($s,$policy);
    if($prior!==null&&(!is_array($prior)||($prior['schema']??null)!==3||!is_array($prior['attempts']??null)
        ||!lls1_hash($prior['epoch']??null)))llsd_fail('NOTICE_STATE');
    $old=($prior['epoch']??null)===$epoch?$prior['attempts']:[];
    $r=['schema'=>3,'epoch'=>$epoch,'attempts'=>[],'heartbeat'=>$now];
    foreach($active as $code){
        if(!isset($old[$code]))continue;
        $x=$old[$code];
        if(!is_array($x)||!is_int($x['at']??null)||$x['at']<1||$x['at']>$now||!lls1_hash($x['owner']??null)
            ||!in_array($x['result']??null,['RESERVED','FAILED','SENT','SIMULATED'],true))llsd_fail('NOTICE_STATE');
        $r['attempts'][$code]=$x;
    }
    $due=[];
    foreach($active as $code){
        $x=$r['attempts'][$code]??null;
        // Never time-take-over an unresolved external delivery. A reserved
        // attempt may have reached the channel despite a lost response.
        if($x&&($x['result']==='RESERVED'||$now-$x['at']<86400))continue;
        $r['attempts'][$code]=['at'=>$now,'owner'=>$owner,'result'=>'RESERVED'];$due[]=$code;
    }
    return ['record'=>$r,'due'=>$due,'status'=>lls1_notice_code($s,$policy)];
}
function lls1_notice_finish_record(array $r,string $epoch,string $code,string $owner,string $result): ?array {
    if(!in_array($result,['FAILED','SENT','SIMULATED'],true))llsd_fail('NOTICE_RESULT');
    if(($r['epoch']??null)!==$epoch||($r['attempts'][$code]['owner']??null)!==$owner
        ||($r['attempts'][$code]['result']??null)!=='RESERVED')return null;
    $r['attempts'][$code]['result']=$result;return $r;
}
/** Callbacks must implement atomic reserve and owner-checked finish. No send
 * if reservation failed; failed or unknown finish must not trigger retry.
 */
function lls1_notice_deliver(array $plan,callable $reserve,callable $sender,callable $finish): array {
    if($reserve($plan['record'])!==true)return ['status'=>$plan['status'],'results'=>[],'reservation'=>'DENIED'];
    $results=[];
    foreach($plan['due'] as $code){
        $x=$plan['record']['attempts'][$code];$result='FAILED';
        try{
            $v=$sender($code);
            if(in_array($v,['SENT','SIMULATED'],true))$result=$v;
            elseif($v!==false&&$v!=='FAILED')$result='UNKNOWN';
        }catch(Throwable $e){$result='UNKNOWN';}
        // A lost response must keep the original durable reservation.
        if($result==='UNKNOWN'){$results[$code]='UNKNOWN';continue;}
        $ok=$finish($plan['record']['epoch'],$code,$x['owner'],$result);
        $results[$code]=$ok===true?$result:'FINISH_UNKNOWN';
    }
    return ['status'=>$plan['status'],'results'=>$results,'reservation'=>'COMMITTED'];
}
final class Lls1NoticeStore {
    private mysqli $db;private string $options;
    public function __construct(mysqli $db,string $prefix) {
        if(!in_array($prefix,['wpstg0_','lls1test_'],true))llsd_fail('NOTICE_SCOPE');
        $this->db=$db;$this->options=$prefix.'options';
    }
    private function q($sql,$args=[]){
        $r=$this->db->execute_query($sql,$args);if($r===false)llsd_fail('NOTICE_SQL');return $r;
    }
    private function ready(){
        $r=$this->q('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$this->options])->fetch_row();
        if(!$r||strtoupper((string)$r[0])!=='INNODB')llsd_fail('NOTICE_ENGINE');
        if(!$this->q("SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? GROUP BY INDEX_NAME HAVING MAX(NON_UNIQUE)=0 AND COUNT(*)=1 AND MAX(COLUMN_NAME)='option_name' AND MAX(SUB_PART) IS NULL",[$this->options])->num_rows)llsd_fail('NOTICE_UNIQUE');
    }
    private function tx(callable $fn){
        $this->ready();$this->q('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        if(!$this->db->begin_transaction())llsd_fail('NOTICE_BEGIN');
        $commit=false;
        try{$r=$fn();$commit=true;if(!$this->db->commit())llsd_fail('NOTICE_COMMIT');return $r;}
        catch(Throwable $e){try{$ok=$this->db->rollback();}catch(Throwable $ignored){$ok=false;}
            if($commit||!$ok)throw new RuntimeException('NOTICE_OUTCOME_UNKNOWN',0,$e);throw $e;}
    }
    private function raw($key){
        $r=$this->q("SELECT option_value,autoload FROM `{$this->options}` WHERE option_name=? FOR UPDATE",[$key])->fetch_all(MYSQLI_ASSOC);
        if(!$r)return null;
        if(count($r)!==1||!in_array($r[0]['autoload'],['no','off'],true))llsd_fail('NOTICE_OPTION');
        return $r[0]['option_value'];
    }
    private function decode($raw){return $raw===null?null:json_decode($raw,true,32,JSON_THROW_ON_ERROR);}
    private function put($prior,array $record){
        $raw=json_encode($record,JSON_THROW_ON_ERROR);
        if($prior===null)$this->q("INSERT INTO `{$this->options}` (option_name,option_value,autoload) VALUES (?,?,'no')",[LLS1_NOTICE_KEY,$raw]);
        elseif($prior!==$raw)$this->q("UPDATE `{$this->options}` SET option_value=? WHERE option_name=? AND BINARY option_value=BINARY ?",[$raw,LLS1_NOTICE_KEY,$prior]);
        if($this->raw(LLS1_NOTICE_KEY)!==$raw)llsd_fail('NOTICE_CAS');
    }
    public function reserve(int $now,string $owner,callable $policy): array {
        return $this->tx(function()use($now,$owner,$policy){
            // Order is always directory state, then notice state.
            $s=$this->decode($this->raw(Lls1AtomicPublisher::STATE_KEY));
            $raw=$this->raw(LLS1_NOTICE_KEY);$prior=$this->decode($raw);
            $plan=lls1_notice_plan($s,$policy($s,$now),$prior,$now,$owner);
            $this->put($raw,$plan['record']);return $plan;
        });
    }
    public function finish(string $epoch,string $code,string $owner,string $result): bool {
        return $this->tx(function()use($epoch,$code,$owner,$result){
            $s=$this->decode($this->raw(Lls1AtomicPublisher::STATE_KEY));
            if(lls1_notice_epoch($s)!==$epoch)return false;
            $raw=$this->raw(LLS1_NOTICE_KEY);$r=$this->decode($raw);
            if(!is_array($r))return false;
            $next=lls1_notice_finish_record($r,$epoch,$code,$owner,$result);
            if($next===null)return false;$this->put($raw,$next);return true;
        });
    }
}
function lls1_notice_message(string $code): array {
    $text=match($code){
        'REFRESH_DUE'=>'Пора обновить справочник пунктов выдачи.',
        'PVZ_REVIEW_REQUIRED'=>'Проверяйте доступность ПВЗ перед отправкой заказов.',
        'FAILURE_LIMIT'=>'Три обновления подряд завершились ошибкой. Проверьте причину перед новым запуском.',
        'UNVERIFIED'=>'Целостность справочника не подтверждена. Доставка 5Post приостановлена.',
        default=>throw new DomainException('NOTICE_CODE')
    };
    return ['Лора Лея — 5Post: '.$code,$text."\nОткройте WooCommerce → Справочник 5Post."];
}
/** Delivery receipt here means mailer acceptance only. In TEST the only
 * registered adapter is the simulation below, never wp_mail. */
function lls1_notice_email(string $code,string $admin,callable $mail): string {
    if(!filter_var($admin,FILTER_VALIDATE_EMAIL))return 'FAILED';
    [$subject,$body]=lls1_notice_message($code);
    $result=$mail($admin,$subject,$body);
    return $result===true?'SENT':($result===false?'FAILED':'UNKNOWN');
}
function lls1_notice_run(Lls1NoticeStore $store,int $now,callable $policy,callable $channel): array {
    $plan=$store->reserve($now,bin2hex(random_bytes(32)),$policy);
    return lls1_notice_deliver($plan,static fn($r)=>true,$channel,
        fn($epoch,$code,$owner,$result)=>$store->finish($epoch,$code,$owner,$result));
}
function lls1_notice_tick(): array {
    $cli=PHP_SAPI==='cli'&&defined('LLS1_A4_SIMULATION')&&LLS1_A4_SIMULATION===true
        &&defined('DISABLE_WP_CRON')&&DISABLE_WP_CRON;
    if(!lls1_wp_scope()||(!$cli&&(!defined('WP_CLI')||!WP_CLI)))llsd_fail('NOTICE_SCOPE');
    $db=lls1_wp_db();
    try{
        try{$binding=lls1_wp_settings()['binding'];}catch(Throwable $e){$binding=null;}
        return lls1_notice_run(new Lls1NoticeStore($db,'wpstg0_'),time(),
            fn($s,$now)=>is_string($binding)?lls1_wp_policy_for_source($s,$now,$binding):lls1_policy(null,$now),
            static function($code){
                lls1_notice_message($code);
                return 'SIMULATED';
            });
    }finally{$db->close();}
}
function lls1_notice_status(): array {
    if(!lls1_wp_scope())return ['status'=>'UNVERIFIED','mail'=>'OUT_OF_SCOPE'];
    global $wpdb;
    try{
        $raw=$wpdb->get_var("SELECT option_value FROM wpstg0_options WHERE option_name='ll_delivery_sync_state_v2'");
        if($wpdb->last_error)llsd_fail('NOTICE_STATE_READ');
        $s=is_string($raw)?json_decode($raw,true,32,JSON_THROW_ON_ERROR):null;
        $p=lls1_admin_policy();
        $raw=$wpdb->get_var("SELECT option_value FROM wpstg0_options WHERE option_name='ll_delivery_sync_notice_v2'");
        if($wpdb->last_error)llsd_fail('NOTICE_STATE_READ');
        $r=is_string($raw)?json_decode($raw,true,32,JSON_THROW_ON_ERROR):null;
        return ['status'=>lls1_notice_code($s,$p),'mail'=>'STAGING_SUPPRESSED',
            'verified_at'=>$s['published']['verified_at']??null,'failures'=>$s['attempt']['failures']??0,
            'heartbeat'=>$r['heartbeat']??null,'channel'=>$r['attempts']??[]];
    }catch(Throwable $e){return ['status'=>'UNVERIFIED','mail'=>'STAGING_SUPPRESSED','heartbeat'=>null];}
}
function lls1_notice_register(): void {
    if(defined('WP_CLI')&&WP_CLI){
        WP_CLI::add_command('lls1 notice-status',static function(){WP_CLI::line(wp_json_encode(lls1_notice_status()));});
        WP_CLI::add_command('lls1 notice-tick',static function(){
            try{WP_CLI::line(wp_json_encode(['mode'=>'STAGING_SIMULATION','result'=>lls1_notice_tick()]));}
            catch(Throwable $e){WP_CLI::error(lls1_net_code($e));}
        });
    }
}
