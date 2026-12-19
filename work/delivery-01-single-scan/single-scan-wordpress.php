<?php
/** Staging-only manual runtime. Explicit registration by future deployment
 * loader required; never place alone in mu-plugins. No activation or real
 * API call on include. Existing live guards must remain until full QA.
 */
require_once __DIR__.'/single-scan-candidate.php';
require_once __DIR__.'/single-scan-readonly.php';

function lls1_wp_scope(): bool {
    return defined('ABSPATH')&&isset($GLOBALS['wpdb'])
        &&rtrim(home_url('/'),'/')==='https://loraleya.ru/test'
        &&rtrim(site_url('/'),'/')==='https://loraleya.ru/test'
        &&substr(rtrim(str_replace('\\','/',ABSPATH),'/'),-5)==='/test'
        &&$GLOBALS['wpdb']->base_prefix==='wpstg0_'&&$GLOBALS['wpdb']->options==='wpstg0_options';
}
function lls1_wp_lock_name(): string {
    return 'llsd:'.substr(hash('sha256',DB_NAME.'|wpstg0_'),0,48);
}
function lls1_wp_publication_lock(): string {
    return 'lls1pub:'.substr(hash('sha256',DB_NAME.'|wpstg0_'),0,48);
}
function lls1_wp_db(): mysqli {
    global $wpdb;
    if(!lls1_wp_scope()||!is_callable([$wpdb,'parse_db_host'])||str_starts_with(DB_HOST,'p:'))llsd_fail('RUNTIME_DB_SCOPE');
    $parts=$wpdb->parse_db_host(DB_HOST);
    if(!is_array($parts)||count($parts)!==4)llsd_fail('RUNTIME_DB_HOST');
    [$host,$port,$socket,$ipv6]=$parts;
    if(!is_string($host)||$host===''||str_starts_with($host,'p:')||$ipv6
        ||(defined('MYSQL_CLIENT_FLAGS')&&MYSQL_CLIENT_FLAGS!==0))llsd_fail('RUNTIME_DB_HOST');
    // Keep connection dedicated, nonpersistent, with no wpdb reconnect path.
    $db=mysqli_init();
    if(!$db||!$db->options(MYSQLI_OPT_CONNECT_TIMEOUT,5)
        ||!$db->real_connect($host,DB_USER,DB_PASSWORD,DB_NAME,$port?:null,$socket?:null))llsd_fail('RUNTIME_DB_CONNECT');
    if(!in_array($wpdb->charset,['utf8','utf8mb4'],true)||!$db->set_charset($wpdb->charset)
        ||!$db->query("SET SESSION time_zone='+00:00'")
        ||!$db->query("SET SESSION sql_mode=CONCAT_WS(',',NULLIF(@@SESSION.sql_mode,''),'STRICT_ALL_TABLES')")
        ||!$db->query("SET SESSION innodb_lock_wait_timeout=5"))llsd_fail('RUNTIME_DB_SESSION');
    return $db;
}
function lls1_wp_get_lock(mysqli $db,string $name): void {
    $r=$db->execute_query('SELECT GET_LOCK(?,0)',[$name]);
    if(!$r||(string)$r->fetch_row()[0]!=='1')llsd_fail('DIRECTORY_BUSY');
}
function lls1_wp_release(mysqli $db,string $name): void {
    try{$db->execute_query('SELECT RELEASE_LOCK(?)',[$name]);}catch(Throwable $e){}
}
function lls1_wp_old_stopped(mysqli $db): void {
    // No automatic migration or trust in old v1 state. An unresolved legacy
    // request is a deployment condition, not permission to clear its claim.
    $r=$db->execute_query("SELECT option_value FROM wpstg0_options WHERE option_name='ll_delivery_sync_state_v1'");
    if(!$r)llsd_fail('LEGACY_STATE_READ');
    $row=$r->fetch_row();if(!$row)return;
    $s=json_decode($row[0],true,32,JSON_THROW_ON_ERROR);
    if(!is_array($s)||($s['phase']??null)==='UPDATING'||($s['inflight']??null)!==null)llsd_fail('LEGACY_CYCLE_NOT_STOPPED');
}
function lls1_wp_deny_native() {wp_send_json_error(['code'=>'USE_CONTROLLED_REFRESH'],403);}
function lls1_wp_disable_native_cron() {
    if(class_exists('WordPress\\Fivepost\\Fivepost_WP')){
        $v=\WordPress\Fivepost\Fivepost_WP::getInstance();
        remove_action('five_post_every_minute_event',[$v,'actionEveryMinuteEvent'],10);
    }
}
function lls1_wp_cron_safe(): bool {
    global $wp_filter;
    $hook='five_post_every_minute_event';
    if(has_action($hook)===false)return true;
    if(!(($wp_filter[$hook]??null) instanceof WP_Hook))return false;
    $guard=WPMU_PLUGIN_DIR.'/loraleya-5post-test-guard.php';$count=0;
    foreach($wp_filter[$hook]->callbacks as $priority=>$items)foreach($items as $item){
        $fn=$item['function']??null;if(++$count>1||$priority!==PHP_INT_MIN||!($fn instanceof Closure))return false;
        $r=new ReflectionFunction($fn);
        if(!$r->isStatic()||realpath((string)$r->getFileName())!==realpath($guard)||$r->getStaticVariables()!==['hook'=>$hook])return false;
    }
    return true;
}
function lls1_wp_settings(): array {
    if(!lls1_wp_scope()||defined('LLSD_ROLLBACK_HOLD')||function_exists('llsd_state')
        ||!defined('WPMU_PLUGIN_DIR')||!function_exists('lora5_guard_allowed')
        ||!class_exists('WordPress\\Fivepost\\Fivepost_WP')
        ||has_action('wp_ajax_five_post_force_renew_points','lls1_wp_deny_native')!==PHP_INT_MIN
        ||!lls1_wp_cron_safe()||date_default_timezone_get()!=='UTC')llsd_fail('RUNTIME_CONTRACT');
    $guard=WPMU_PLUGIN_DIR.'/loraleya-5post-test-guard.php';
    if(!is_file($guard)||!hash_equals('b15a3c04bbb216dbf6b76717d0ad6636e9aa0e5b9ed08fbe124c8ede9df288f0',(string)hash_file('sha256',$guard)))llsd_fail('TEST_GUARD_UNVERIFIED');
    $v=\WordPress\Fivepost\Fivepost_WP::getInstance();
    if(has_action('wp_ajax_five_post_force_renew_points',[$v,'actionWpAjaxForseRenewPoints'])!==10)llsd_fail('VENDOR_HOOK');
    $s=lls1_net_settings();
    if($s['mode']!=='API')llsd_fail('STAGING_GUARD_MODE');
    $shipping=new Fivepost_Shipping_Method();$tariff=$shipping->get_option('tarif_type');
    if((!is_int($tariff)&&!is_string($tariff))||!preg_match('/\A[1-9][0-9]{0,9}\z/D',(string)$tariff))llsd_fail('CONTRACT_TARIFF');
    $s['tariff_id']=(int)$tariff;
    return $s;
}
function lls1_wp_tariff(mysqli $db,int $id): string {
    $r=$db->execute_query('SELECT tname FROM wpstg0_fivepost_tarifs WHERE tarif_id=?',[$id]);
    $rows=$r?$r->fetch_all(MYSQLI_ASSOC):[];
    if(count($rows)!==1||!is_string($rows[0]['tname'])||$rows[0]['tname']==='')llsd_fail('CONTRACT_TARIFF');
    return $rows[0]['tname'];
}
function lls1_wp_preview_id(string $token,array $delta,array $e,array $tariffs,string $required): string {
    if(!lls1_hash($token)||!lls1_hash($e['digest']??null)||!lls1_hash($e['source_digest']??null))llsd_fail('PREVIEW_BINDING');
    sort($tariffs,SORT_STRING);
    return llsd_fingerprint(['token'=>$token,'delta'=>$delta,'evidence'=>$e,'tariffs'=>$tariffs,'required'=>$required]);
}
function lls1_wp_policy_for_source($s,int $now,string $source): array {
    $p=lls1_policy($s,$now);
    if(!lls1_hash($source)||!is_string($s['published']['source']??null)||!hash_equals($source,$s['published']['source']))return lls1_policy(null,$now);
    return $p;
}
function lls1_wp_handle(string $action,array $post,int $owner): array {
    if($owner<=0)llsd_fail('ACCESS_DENIED');
    $settings=lls1_wp_settings();$db=lls1_wp_db();$lock=lls1_wp_lock_name();
    try{
        lls1_wp_get_lock($db,$lock);lls1_wp_old_stopped($db);
        $store=new Lls1CandidateStore($db,'wpstg0_',$lock);
        $source=$settings['binding'];$now=time();
        if($action==='setup'){
            // Explicit setup only, no live-table DDL; not part of a transaction.
            if(!$db->query('CREATE TABLE IF NOT EXISTS wpstg0_llsd_candidate LIKE wpstg0_fivepost_pickup_points'))llsd_fail('CANDIDATE_SETUP');
            (new Lls1AtomicPublisher($db,'wpstg0_',$lock,lls1_vendor_columns()))->assertReady();
            return ['setup'=>true];
        }
        if($action==='status'){
            $s=$store->status();$a=$s['attempt'];$own=($a['owner']??null)===$owner;
            return ['policy'=>lls1_wp_policy_for_source($s,$now,$source),'phase'=>$a['phase'],'failures'=>$a['failures'],
                'token'=>$own?($a['candidate_token']??null):null,'inflight'=>($a['inflight']??null)!==null,
                'cooldown_until'=>$s['cooldown_until']??0,'next'=>$a['next']??null,'sealed'=>($a['sealed']??false)===true,'expired'=>isset($a['started'])&&$now-$a['started']>=1800,'verified_at'=>$s['published']['verified_at']??null];
        }
        if($action==='begin'){
            $token=bin2hex(random_bytes(32));$store->begin($token,$source,$owner,$now,($post['reviewed_failures']??null)==='yes');
            return ['token'=>$token];
        }
        $token=$post['token']??null;
        if(!lls1_hash($token))llsd_fail('CANDIDATE_CYCLE');
        if($action==='abandon'){
            $s=$store->abandon($token,$owner);return ['phase'=>$s['attempt']['phase'],'failures'=>$s['attempt']['failures']];
        }
        if($action==='step'){
            $request=bin2hex(random_bytes(32));$claim=$store->claim($token,$source,$owner,$request,$now);
            if(isset($claim['wait']))return $claim;
            $trace=[];
            try{
                $page=lls1_net_page($settings,$claim['page'],$claim['deadline'],$trace);
                $fresh=lls1_wp_settings();if(!hash_equals($source,$fresh['binding']))llsd_fail('SOURCE_CHANGED');
                return $store->store($token,$source,$owner,$request,$page,time());
            }catch(Throwable $e){
                if($e->getMessage()==='CANDIDATE_OUTCOME_UNKNOWN')throw $e;
                // Only retry a confirmed HTTP failure; schema/storage/validation
                // failure is a failed cycle, not an automatic new download.
                $f=$trace['last_http_failure']??null;
                $status=is_int($f['status']??null)?$f['status']:null;
                $retry=is_int($f['retry_after_seconds']??null)?$f['retry_after_seconds']:null;
                $s=$store->fail($token,$source,$owner,$request,time(),$status,$retry);
                $a=$s['attempt'];return ['failed'=>$a['phase']==='FAILED','wait'=>$a['phase']==='LOADING'?max(1,$a['not_before']-time()):0,
                    'code'=>lls1_net_code($e),'failures'=>$a['failures']];
            }
        }
        if($action==='publish'){
            $seal=$store->sealed($token,$source,$owner,$now);$m=$seal['manifest'];$p=$seal['state']['published'];
            $digest=llsd_fingerprint($m['expected']);
            $gen=is_array($p)&&($p['integrity']??null)===true&&($p['digest']??null)===$digest&&lls1_hash($p['generation']??null)?$p['generation']:bin2hex(random_bytes(32));
            $required=lls1_wp_tariff($db,$settings['tariff_id']);
            $approval=$post['approval']??null;$preview=null;
            $pubLock=lls1_wp_publication_lock();lls1_wp_get_lock($db,$pubLock);
            try{
                $pub=new Lls1AtomicPublisher($db,'wpstg0_',$lock,lls1_vendor_columns());
                $out=$pub->publish($m,$seal['raw'],$token,$gen,time(),'lls1_vendor_projection',
                    function($delta,$e,$names)use($token,$required,$approval,&$preview,$settings,$db){
                        $fresh=lls1_wp_settings();
                        if($fresh['binding']!==$settings['binding']||$fresh['tariff_id']!==$settings['tariff_id']
                            ||lls1_wp_tariff($db,$fresh['tariff_id'])!==$required)llsd_fail('SOURCE_CHANGED');
                        if($delta['same'])return true;
                        $id=lls1_wp_preview_id($token,$delta,$e,$names,$required);
                        $preview=['delta'=>$delta,'approval'=>$id,'tariffs'=>$names,'required'=>$required];
                        return lls1_hash($approval)&&hash_equals($id,$approval);
                    },$required);
                return ['published'=>true,'delta'=>$out['delta'],'verified_at'=>$out['state']['published']['verified_at']];
            }catch(DomainException $e){
                if($e->getMessage()==='PUBLISH_ANOMALY_REVIEW'&&$preview!==null)return ['review'=>$preview];
                $store->rejectPublication($token,$source,$owner,time(),$e->getMessage()==='PUBLISH_OLD_PROOF_MISMATCH');
                throw $e;
            }catch(Throwable $e){
                if($e->getMessage()!=='PUBLICATION_OUTCOME_UNKNOWN')$store->rejectPublication($token,$source,$owner,time(),false);
                throw $e;
            }finally{lls1_wp_release($db,$pubLock);}
        }
        llsd_fail('RUNTIME_ACTION');
    }finally{lls1_wp_release($db,$lock);$db->close();}
}
function lls1_wp_ajax(string $action) {
    if(!lls1_wp_scope()||($_SERVER['REQUEST_METHOD']??'')!=='POST'||!current_user_can('manage_woocommerce')
        ||!check_ajax_referer('lls1_manual_sync','nonce',false))wp_send_json_error(['code'=>'ACCESS_DENIED'],403);
    try{$data=lls1_wp_handle($action,wp_unslash($_POST),get_current_user_id());}
    catch(Throwable $e){
        $code=in_array($e->getMessage(),['CANDIDATE_OUTCOME_UNKNOWN','PUBLICATION_OUTCOME_UNKNOWN'],true)?$e->getMessage():lls1_net_code($e);
        wp_send_json_error(['code'=>$code],409);return;
    }
    wp_send_json_success($data);
}
function lls1_wp_recovery_register(): void {
    if(!defined('WP_CLI')||!WP_CLI)return;
    WP_CLI::add_command('lls1 recovery-status',static function(){
        try{
            $db=lls1_wp_db();$lock=lls1_wp_lock_name();
            try{
                lls1_wp_get_lock($db,$lock);$s=(new Lls1CandidateStore($db,'wpstg0_',$lock))->status();$a=$s['attempt'];
                $out=['phase'=>$a['phase'],'token'=>$a['candidate_token']??null,'inflight'=>$a['inflight']??null,'cooldown_until'=>$s['cooldown_until']??0];
            }finally{lls1_wp_release($db,$lock);$db->close();}
            WP_CLI::line(wp_json_encode($out));
        }catch(Throwable $e){WP_CLI::error(lls1_net_code($e));}
    });
    WP_CLI::add_command('lls1 recover',static function($args,$assoc){
        try{
            // The operator must first arrange host-side worker drain and
            // establish provider Retry-After outcome. No HTTP recovery route.
            $wait=$assoc['provider-not-before']??null;
            if(count($args)!==2||($assoc['workers-drained']??null)!=='CONFIRMED'
                ||($assoc['provider-wait-verified']??null)!=='CONFIRMED'||!is_string($wait)
                ||!preg_match('/\A[0-9]{1,18}\z/D',$wait))llsd_fail('RECOVERY_NOT_AUTHORIZED');
            $db=lls1_wp_db();$lock=lls1_wp_lock_name();
            try{
                lls1_wp_get_lock($db,$lock);
                (new Lls1CandidateStore($db,'wpstg0_',$lock))->recover($args[0],$args[1],true,(int)$wait,time());
            }finally{lls1_wp_release($db,$lock);$db->close();}
            WP_CLI::success('FAILED; prior proof and provider wait preserved.');
        }catch(Throwable $e){WP_CLI::error(lls1_net_code($e));}
    });
}
function lls1_wp_register(): void {
    if(!lls1_wp_scope())return;
    add_action('plugins_loaded','lls1_wp_disable_native_cron',PHP_INT_MAX);
    add_filter('pre_schedule_event',static fn($pre,$event)=>($event->hook??null)==='five_post_every_minute_event'?false:$pre,PHP_INT_MAX,2);
    add_action('wp_ajax_five_post_force_renew_points','lls1_wp_deny_native',PHP_INT_MIN);
    foreach(['setup','status','begin','step','publish','abandon'] as $action)add_action('wp_ajax_lls1_'.$action,static fn()=>lls1_wp_ajax($action));
    require_once __DIR__.'/single-scan-admin.php';
    add_action('admin_menu','lls1_admin_menu');
    add_action('admin_notices','lls1_admin_notice');
    require_once __DIR__.'/single-scan-checkout.php';
    require_once __DIR__.'/single-scan-order-flags.php';
    lls1_checkout_register();lls1_order_flags_register();
    require_once __DIR__.'/single-scan-dispatch.php';
    lls1_order_confirmation_register();
    require_once __DIR__.'/single-scan-notice.php';
    lls1_notice_register();
    lls1_wp_recovery_register();
}
