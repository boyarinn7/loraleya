<?php
/** Staging-only manual synchronization controller. Candidate; do not install until QA authorization. */
if (!defined('ABSPATH')) return;
if (rtrim(home_url('/'),'/')!=='https://loraleya.ru/test'||rtrim(site_url('/'),'/')!=='https://loraleya.ru/test'
    ||substr(rtrim(str_replace('\\','/',ABSPATH),'/'),-5)!=='/test'||$GLOBALS['wpdb']->base_prefix!=='wpstg0_') return;
require_once __DIR__.'/sync-state-db.php';
require_once __DIR__.'/sync-double-scan.php';
require_once __DIR__.'/sync-projection.php';
require_once __DIR__.'/sync-state-policy.php';
const LLSD_NATIVE_AJAX='wp_ajax_five_post_force_renew_points';
const LLSD_NATIVE_CRON='five_post_every_minute_event';
function llsd_random(){return bin2hex(random_bytes(32));}
function llsd_state(){global $wpdb;return llsd_db_read($wpdb);}
function llsd_put($old,$next,$key=LLSD_STATE_KEY){global $wpdb;if(!llsd_db_cas($wpdb,$old,$next,llsd_random(),$key))llsd_fail('STATE_CAS_LOST');}
function llsd_mutex_name(){global $wpdb;return 'llsd:'.substr(hash('sha256',DB_NAME.'|'.$wpdb->base_prefix),0,48);}
function llsd_mutex_held(){global $wpdb;$n=llsd_mutex_name();$v=$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)=CONNECTION_ID()',$n));return !$wpdb->last_error&&(string)$v==='1';}
function llsd_mutex(){global $wpdb;static $got=false;if($got)return llsd_mutex_held();$v=$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',llsd_mutex_name()));if($wpdb->last_error||(string)$v!=='1')return false;$got=true;register_shutdown_function(static function(){global $wpdb;if(llsd_mutex_held())$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',llsd_mutex_name()));});return true;}
function llsd_require_mutex(){if(!llsd_mutex())llsd_fail('DIRECTORY_BUSY');}
function llsd_admin_release(){global $wpdb;if(llsd_mutex_held())$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',llsd_mutex_name()));}
function llsd_admin(){if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!current_user_can('manage_woocommerce')||!check_ajax_referer('llsd_manual_sync','nonce',false))wp_send_json_error(['code'=>'ACCESS_DENIED'],403);}
function llsd_code($e){return $e instanceof DomainException&&preg_match('/\A[A-Z0-9_]{1,60}\z/D',$e->getMessage())?$e->getMessage():'SYNC_INTERNAL_ERROR';}
function llsd_fail_response($e){wp_send_json_error(['code'=>llsd_code($e)],409);}
function llsd_settings(){
    if(!defined('FIVEPOST_PLUGIN_DIR')||get_file_data(FIVEPOST_PLUGIN_DIR.'fivepost.php',['version'=>'Version'])['version']!=='1.0.12')llsd_fail('VENDOR_VERSION_UNVERIFIED');
    require_once FIVEPOST_PLUGIN_DIR.'classes/shipping.class.php';
    $s=new Fivepost_Shipping_Method();$key=$s->get_option('api_key');$mode=$s->get_option('api_wtype');
    if(!$s->has_settings()||!is_string($key)||$key===''||!in_array($mode,['TEST','API'],true)||$s->get_option('service_enlog')==='yes')llsd_fail('SOURCE_SETTINGS_UNVERIFIED');
    return ['key'=>$key,'mode'=>$mode,'binding'=>hash_hmac('sha256',$mode."\0".$key,wp_salt('auth')),
        'url'=>($mode==='TEST'?'https://api-preprod-omni.x5.ru':'https://api-omni.x5.ru').'/api/v1/pickuppoints/query'];
}
// A staging protection callback is not an updater. Recognize only the
// separately reviewed test guard; never allow arbitrary callbacks or disable it.
// The fingerprint is of our existing staging safety module, not 5Post vendor code.
function llsd_known_test_blocker($callback,$priority,$guard_file,$guard_sha){
    if($priority!==PHP_INT_MIN||!($callback instanceof Closure)||!is_string($guard_file)||!is_file($guard_file))return false;
    $ref=new ReflectionFunction($callback);
    if(!$ref->isStatic()||realpath((string)$ref->getFileName())!==realpath($guard_file))return false;
    $captured=$ref->getStaticVariables();
    return $captured===['hook'=>LLSD_NATIVE_CRON]&&hash_equals($guard_sha,(string)hash_file('sha256',$guard_file));
}
function llsd_cron_callbacks_safe($callbacks,$guard_file,$guard_sha){
    if(!is_array($callbacks))return false;
    $count=0;
    foreach($callbacks as $priority=>$items){
        if(!is_array($items))return false;
        foreach($items as $item){
            if(++$count>1||!is_array($item)||!llsd_known_test_blocker($item['function']??null,$priority,$guard_file,$guard_sha))return false;
        }
    }
    return true;
}
function llsd_cron_quiescent(){
    global $wp_filter;
    if(has_action(LLSD_NATIVE_CRON)===false)return true;
    if(!defined('WPMU_PLUGIN_DIR')||!(($wp_filter[LLSD_NATIVE_CRON]??null) instanceof WP_Hook))return false;
    return llsd_cron_callbacks_safe($wp_filter[LLSD_NATIVE_CRON]->callbacks,WPMU_PLUGIN_DIR.'/loraleya-5post-test-guard.php',
        'b15a3c04bbb216dbf6b76717d0ad6636e9aa0e5b9ed08fbe124c8ede9df288f0');
}
function llsd_paths_ready(){
    if(defined('LLSD_ROLLBACK_HOLD')||!class_exists('WordPress\\Fivepost\\Fivepost_WP'))return false;
    $v=\WordPress\Fivepost\Fivepost_WP::getInstance();
    return has_action(LLSD_NATIVE_AJAX,[$v,'actionWpAjaxForseRenewPoints'])===10&&llsd_cron_quiescent();
}
add_action('plugins_loaded',static function(){if(class_exists('WordPress\\Fivepost\\Fivepost_WP')){
    $v=\WordPress\Fivepost\Fivepost_WP::getInstance();remove_action(LLSD_NATIVE_CRON,[$v,'actionEveryMinuteEvent'],10);
}},PHP_INT_MAX);
add_filter('pre_schedule_event',static function($pre,$event){return ($event->hook??null)===LLSD_NATIVE_CRON?false:$pre;},PHP_INT_MAX,2);
// All direct old admin AJAX requests are denied; only our server-local controlled dispatch can pass.
add_action(LLSD_NATIVE_AJAX,static function(){if(empty($GLOBALS['llsd_native_inside'])||!llsd_mutex_held())wp_send_json_error(['code'=>'USE_CONTROLLED_REFRESH'],403);},PHP_INT_MIN);
function llsd_preflight(){global $wpdb;if(!llsd_paths_ready()||date_default_timezone_get()!=='UTC')llsd_fail('RUNTIME_CONTRACT_UNVERIFIED');
    $table=llsd_db_table($wpdb);$indexes=$wpdb->get_results("SHOW INDEX FROM $table",ARRAY_A);if($wpdb->last_error||!is_array($indexes))llsd_fail('STATE_INDEX_UNVERIFIED');
    $found=false;foreach($indexes as $r)if(($r['Key_name']??null)==='option_name'&&(string)($r['Non_unique']??'')==='0'&&(string)($r['Seq_in_index']??'')==='1'&&($r['Column_name']??null)==='option_name'){$found=true;break;}if(!$found)llsd_fail('STATE_INDEX_UNVERIFIED');
    return llsd_settings();
}
function llsd_generation(){try{if(!llsd_paths_ready())return null;$state=llsd_state()['state'];$p=llsd_policy($state,time());if(!$p['allow'])return null;$settings=llsd_settings();return is_string($state['source']??null)&&hash_equals($state['source'],$settings['binding'])?$p['generation']:null;}catch(Throwable $e){return null;}}
function llsd_checkout_generation(){try{if(!llsd_mutex())return null;return llsd_generation();}catch(Throwable $e){return null;}}
function llsd_cycle_settings($s){$settings=llsd_preflight();if(!is_string($s['source']??null)||!hash_equals($s['source'],$settings['binding']))llsd_fail('SOURCE_CHANGED');if(time()-$s['started']>=1800)llsd_fail('CYCLE_EXPIRED');$settings['deadline']=$s['started']+1800;return $settings;}
function llsd_manifest_record($s,$which,$page){global $wpdb;$key=$which==='A'?LLSD_MANIFEST_A_KEY:LLSD_MANIFEST_B_KEY;$record=llsd_db_read($wpdb,$key);$field=$which==='A'?'digest_a':'digest_b';
    if($page===0){if(!empty($s[$field]))llsd_fail('MANIFEST_ALREADY_STARTED');$m=llsd_manifest_new(1000,$s['started']);}
    else{$v=$record['state'];$m=$v['manifest']??null;if(($v['cycle']??null)!==$s['cycle']||!is_array($m)||$m['next']!==$page||!is_string($s[$field]??null)||!hash_equals($s[$field],llsd_fingerprint($m)))llsd_fail('MANIFEST_BINDING');}
    return [$record,$key,$m,$field];
}
function llsd_manifest_complete_record($s,$which){global $wpdb;$k=$which==='A'?LLSD_MANIFEST_A_KEY:LLSD_MANIFEST_B_KEY;$v=llsd_db_read($wpdb,$k)['state'];$m=$v['manifest']??null;$d=$s[$which==='A'?'digest_a':'digest_b']??null;if(($v['cycle']??null)!==$s['cycle']||!llsd_manifest_ready($m)||!is_string($d)||!hash_equals($d,llsd_fingerprint($m)))llsd_fail('MANIFEST_BINDING');return $m;}
// Observe only fresh calls to the exact pickup query, not auth tokens or unrelated HTTP traffic.
// Restrict only the known native provider endpoints during the controlled page call.
function llsd_http_route($url,$settings){
    $auth=dirname(dirname(dirname(dirname($settings['url'])))).'/jwt-generate-claims/rs256/1';
    if($url===$settings['url'])return 'pickup';
    return explode('?',$url,2)[0]===$auth?'auth':null;
}
function llsd_http_limits($args,$url,$settings,$now){
    if(llsd_http_route($url,$settings)===null)return $args;
    $remaining=($settings['deadline']??0)-$now;if($remaining<=0)llsd_fail('CYCLE_EXPIRED');
    $timeout=$args['timeout']??20;if(!is_numeric($timeout)||!is_finite((float)$timeout)||(float)$timeout<=0)$timeout=20;
    $args['timeout']=min(20,$remaining,(float)$timeout);$args['redirection']=0;$args['blocking']=true;
    return $args;
}
// Keep only known, numeric HTTP metadata. Never retain URLs, bodies, credentials
// or arbitrary header values. Retry-After date accepts the standard HTTP GMT form.
function llsd_header_number($v){
    if(is_int($v))return $v>=0?$v:null;
    return is_string($v)&&preg_match('/\A[0-9]{1,10}\z/D',trim($v))?(int)trim($v):null;
}
function llsd_retry_after_seconds($v,$now){
    $n=llsd_header_number($v);if($n!==null)return $n;
    if(is_string($v)&&preg_match('/\A[0-9]+\z/D',trim($v)))return 1801; // Oversized numeric wait cannot fit the cycle.
    if(!is_string($v)||strlen($v)>40)return null;
    $tz=new DateTimeZone('UTC');
    $d=DateTimeImmutable::createFromFormat('!D, d M Y H:i:s \G\M\T',$v,$tz);
    if(!$d||$d->format('D, d M Y H:i:s \G\M\T')!==$v)return null;
    return max(0,$d->getTimestamp()-$now);
}
function llsd_http_failure_metadata($res,$route,$page,$now){
    if(!in_array($route,['auth','pickup'],true))return null;
    if(is_wp_error($res))return ['route'=>$route,'page_zero_based'=>$page,'received_utc'=>$now,'status'=>null,'transport_error'=>true,'headers'=>[],'retry_after_seconds'=>null];
    $status=wp_remote_retrieve_response_code($res);
    if(!is_int($status)&&!(is_string($status)&&preg_match('/\A[0-9]{3}\z/D',$status)))return null;
    $status=(int)$status;if($status<300||$status>599)return null;
    $headers=[];
    foreach(['ratelimit-limit','ratelimit-remaining','ratelimit-reset','x-ratelimit-limit','x-ratelimit-remaining','x-ratelimit-reset'] as $name){
        $n=llsd_header_number(wp_remote_retrieve_header($res,$name));if($n!==null)$headers[$name]=$n;
    }
    $retry=llsd_retry_after_seconds(wp_remote_retrieve_header($res,'retry-after'),$now);
    if($retry!==null)$headers['retry-after-seconds']=$retry;
    return ['route'=>$route,'page_zero_based'=>$page,'received_utc'=>$now,'status'=>$status,'transport_error'=>false,'headers'=>$headers,'retry_after_seconds'=>$retry];
}
function llsd_trace_apply($s,$trace){
    if(!isset($s['first_request_utc'])&&is_int($trace['first_request_utc']??null))$s['first_request_utc']=$trace['first_request_utc'];
    if(is_array($trace['last_http_failure']??null))$s['last_http_failure']=$trace['last_http_failure'];
    if(!isset($s['first_429'])&&is_array($trace['first_429']??null))$s['first_429']=$trace['first_429'];
    return $s;
}
function llsd_observed_page($settings,$page,$call,$readonly=false,&$trace=null){$trace=[];$seen=null;$count=0;$error=null;$http_failure=null;$hook=static function($res,$context,$class,$args,$url)use($settings,$page,&$seen,&$count,&$error,&$http_failure,&$trace){
    $route=llsd_http_route($url,$settings);
    if($context!=='response'||$route===null)return;
    $failure=llsd_http_failure_metadata($res,$route,$page,time());if($failure!==null){$trace['last_http_failure']=$failure;if($failure['status']===429&&!isset($trace['first_429']))$trace['first_429']=$failure;}
    if($route!=='pickup')return;++$count;
    try{if($count!==1||($args['method']??null)!=='POST'||!is_numeric($args['timeout']??null)||$args['timeout']<=0||$args['timeout']>20||($args['redirection']??null)!==0||($args['blocking']??null)!==true)llsd_fail('HTTP_PAGE_ERROR');
        $body=json_decode($args['body']??'',true,16,JSON_THROW_ON_ERROR);if(($body['pageNumber']??null)!==$page||($body['pageSize']??null)!==1000)llsd_fail('HTTP_PAGE_REQUEST');
        if(is_wp_error($res))llsd_fail('HTTP_PAGE_ERROR');
        $status=wp_remote_retrieve_response_code($res);
        if(!in_array($status,[200,'200'],true)){$http_failure=llsd_readonly_http_code($status);llsd_fail('HTTP_PAGE_ERROR');}
        $raw=wp_remote_retrieve_body($res);if(!is_string($raw)||strlen($raw)>20*1024*1024)llsd_fail('HTTP_PAGE_SIZE');
        $seen=json_decode($raw,true,64,JSON_THROW_ON_ERROR);if(!is_array($seen))llsd_fail('HTTP_PAGE_JSON');
    }catch(Throwable $e){$error=llsd_code($e);}
};$limits=static function($args,$url)use($settings,&$trace){$now=time();$args=llsd_http_limits($args,$url,$settings,$now);if(llsd_http_route($url,$settings)!==null&&!isset($trace['first_request_utc']))$trace['first_request_utc']=$now;return $args;};
add_filter('http_request_args',$limits,PHP_INT_MAX,2);add_action('http_api_debug',$hook,PHP_INT_MAX,5);
$caught=null;try{$native=$call();}catch(Throwable $e){$caught=$e;}finally{remove_action('http_api_debug',$hook,PHP_INT_MAX);remove_filter('http_request_args',$limits,PHP_INT_MAX);}
if($readonly&&$count===1&&$http_failure!==null&&$error==='HTTP_PAGE_ERROR')llsd_fail($http_failure);
if($caught!==null)throw $caught;
if($error||$count!==1||!is_array($seen))llsd_fail($error?:'HTTP_PAGE_NOT_OBSERVED');return [$seen,$native];}
class LLSD_Native_Ajax_End extends RuntimeException {}
function llsd_native_page($page){
    // Capture wp_send_json using documented WP Ajax die-handler filter. Do not parse or rewrite vendor SQL.
    $filter=static function($handler){return static function(){throw new LLSD_Native_Ajax_End();};};
    $old=$_POST;$level=ob_get_level();ob_start();$ended=false;$_POST['pgn']=(string)$page;$GLOBALS['llsd_native_inside']=true;
    add_filter('wp_die_ajax_handler',$filter,PHP_INT_MAX);
    try{do_action(LLSD_NATIVE_AJAX);}catch(LLSD_Native_Ajax_End $e){$ended=true;}
    finally{remove_filter('wp_die_ajax_handler',$filter,PHP_INT_MAX);unset($GLOBALS['llsd_native_inside']);$_POST=$old;$raw='';while(ob_get_level()>$level)$raw=ob_get_clean().$raw;}
    if(!$ended)llsd_fail('NATIVE_PAGE_NOT_COMPLETED');global $wpdb;if($wpdb->last_error)llsd_fail('NATIVE_DB_WRITE_ERROR');$r=json_decode($raw,true,16,JSON_THROW_ON_ERROR);if(!is_array($r)||($r['ans']??null)!==true)llsd_fail('NATIVE_PAGE_FAILED');return $r;
}
function llsd_readonly_http_code($code){
    if(is_int($code)||(is_string($code)&&preg_match('/\A[0-9]{3}\z/D',$code))){
        $n=(int)$code;if($n>=300&&$n<=599)return 'READONLY_HTTP_'.$n;
    }
    return 'READONLY_PAGE_FAILED';
}
function llsd_readonly_page($settings,$page){
    $sdk=new \Ipol\Fivepost\Api\Sdk(new \Ipol\Fivepost\Api\Adapter\CurlAdapter(15,false),'',null,$settings['mode']);
    $req=new \Ipol\Fivepost\Api\Entity\Request\JwtGenerate();$req->setApikey($settings['key']);$auth=$sdk->jwtGenerate($req)->getResponse();$jwt=$auth->getJwt();if(!$auth->getSuccess()||!is_string($jwt)||$jwt==='')llsd_fail('SOURCE_AUTH_FAILED');
    $sdk=new \Ipol\Fivepost\Api\Sdk(new \Ipol\Fivepost\Api\Adapter\CurlAdapter(15,false),$jwt,null,$settings['mode']);unset($jwt);
    $req=new \Ipol\Fivepost\Api\Entity\Request\PickupPoints();$req->setPageNumber($page)->setPageSize(1000);$r=$sdk->pickupPoints($req)->getResponse();if(!$r->getSuccess())llsd_fail('READONLY_PAGE_FAILED');return true;
}
function llsd_rows(){global $wpdb;$last=0;$table=$wpdb->base_prefix.'fivepost_pickup_points';if(!preg_match('/\A[A-Za-z0-9_]+\z/D',$table))llsd_fail('DIRECTORY_TABLE');do{
    $rows=$wpdb->get_results($wpdb->prepare("SELECT point_id,id,name,partner_name,type,additional,work_hours,address_zip_code,address_street,address_house,address_building,(latitude+0e0) AS latitude,(longitude+0e0) AS longitude,metro_station,last_mile_warehouse_id,last_mile_warehouse_name,timezone,phone,return_allowed,full_address,address_country,address_city,address_city_type,address_region,address_region_type,locality_fias_code,ext_status,max_cell_width,max_cell_height,max_cell_length,max_weight,delivery_sl,cash_allowed,card_allowed,loyalty_allowed,rates,is_active,date_sync FROM `$table` WHERE is_active=1 AND point_id>%d ORDER BY point_id LIMIT 500",$last),ARRAY_A);
    if($wpdb->last_error||!is_array($rows))llsd_fail('DIRECTORY_READ_ERROR');foreach($rows as $r){$i=(int)$r['point_id'];if($i<=$last)llsd_fail('DIRECTORY_ORDER');$last=$i;$d=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$r['date_sync'],new DateTimeZone('UTC'));if(!$d||$d->format('Y-m-d H:i:s')!==$r['date_sync'])llsd_fail('DIRECTORY_DATE');yield ['projection'=>llsd_db_projection($r),'date_sync_utc'=>$d->getTimestamp()];}
}while(count($rows)===500);}
function llsd_begin_ajax(){llsd_admin();try{llsd_require_mutex();$settings=llsd_preflight();$old=llsd_state();$now=time();global $wpdb;$t=$wpdb->base_prefix.'fivepost_pickup_points';$max=$wpdb->get_var("SELECT MAX(date_sync) FROM `$t` WHERE is_active=1");if($wpdb->last_error||($max!==null&&(!is_string($max)||$max>=gmdate('Y-m-d H:i:s',$now))))llsd_fail('DIRECTORY_START_DATE');$s=llsd_cycle_new($old['state'],get_current_user_id(),$now,llsd_random());$s['source']=$settings['binding'];$s['digest_a']=null;$s['digest_b']=null;$s['b_next']=0;llsd_put($old,$s);llsd_admin_release();wp_send_json_success(['cycle'=>$s['cycle'],'stage'=>$s['stage']]);}catch(Throwable $e){llsd_fail_response($e);}}
add_action('wp_ajax_llsd_begin','llsd_begin_ajax');
function llsd_step_ajax(){llsd_admin();$request=null;$cycle=null;$trace=[];$who=get_current_user_id();try{
    llsd_require_mutex();$cycle=$_POST['cycle']??null;if(!llsd_token($cycle))llsd_fail('CYCLE_TOKEN');$before=llsd_state();$s=$before['state'];if(!llsd_cycle_owner($s,$cycle,$who))llsd_fail('CYCLE_OWNER');
    if($s['inflight']!==null)llsd_fail('PAGE_NOT_RESERVED');
    $request=llsd_random();$which=$s['stage']==='PAGES'?'A':'B';$page=$which==='A'?$s['next']:$s['b_next'];
    if($which==='B'&&($wait=llsd_verify_retry_delay($s,time()))>0){
        llsd_admin_release();wp_send_json_success(['phase'=>'UPDATING','stage'=>'VERIFY','retry_after'=>$wait,'page'=>$page,'code'=>$s['error']??'READONLY_RETRY']);
    }

    if(($wait=llsd_page_wait($s,time()))>0){
        llsd_admin_release();wp_send_json_success(['phase'=>'UPDATING','stage'=>$s['stage'],'wait_after'=>$wait,'page'=>$page]);
    }
    $claimed=$which==='A'?llsd_cycle_claim($s,$cycle,$who,$page,$request):llsd_cycle_verify_claim($s,$cycle,$who,$request);llsd_put($before,$claimed);
    $settings=llsd_cycle_settings($claimed);[$prior,$key,$m,$field]=llsd_manifest_record($claimed,$which,$page);
    try{[$raw,$native]=llsd_observed_page($settings,$page,$which==='A'?fn()=>llsd_native_page($page):fn()=>llsd_readonly_page($settings,$page),$which==='B',$trace);}
    catch(Throwable $e){
        // The SDK/HTTP call has returned and the observation hooks are removed.
        // Retry only confirmed transient HTTP errors from read-only B, before any manifest write.
        if($which==='B'&&llsd_mutex_held()){
            $cur=llsd_state();$state=llsd_trace_apply($cur['state'],$trace);$failure=$trace['last_http_failure']??null;
            $after=($failure['route']??null)==='pickup'?($failure['retry_after_seconds']??null):null;
            // Do not retry sooner than a valid Retry-After, including time spent handling the response.
            $retry=llsd_verify_retry($state,$cycle,$who,$request,llsd_code($e),time(),$after);
            if($retry!==null){
                llsd_put($cur,$retry);llsd_admin_release();
                wp_send_json_success(['phase'=>'UPDATING','stage'=>'VERIFY','retry_after'=>llsd_verify_retry_delay($retry,time()),'page'=>$page,'code'=>$retry['error']]);
            }
        }
        throw $e;
    }
    if(!llsd_mutex_held())llsd_fail('MUTEX_LOST');$m=llsd_manifest_page($m,$page,$raw,'llsd_source_projection');
    if($which==='A'&&(($native['pgn']??null)!==$m['next']||($native['tot']??null)!==$m['total_pages']||($native['isl']??null)!==$m['last']))llsd_fail('NATIVE_PAGE_DISAGREES');
    llsd_put($prior,['schema'=>1,'cycle'=>$cycle,'manifest'=>$m],$key);
    $current=llsd_state();$s=$current['state'];if(!llsd_cycle_is_claim($s,$cycle,$who,$request))llsd_fail('PAGE_CLAIM_LOST');$s=llsd_trace_apply($s,$trace);$s[$field]=llsd_fingerprint($m);
    llsd_cycle_settings($s);
    if($which==='A')$next=llsd_cycle_page_done($s,$cycle,$who,$request,$m);
    elseif(!$m['last']){$next=$s;$next['b_next']=$m['next'];$next['inflight']=null;$next['b_retry_count']=0;$next['b_retry_not_before']=0;$next['error']=null;}
    else{$a=llsd_manifest_complete_record($s,'A');$moment=time();$next=llsd_cycle_publish($s,$cycle,$who,$request,llsd_random(),$a,$m,llsd_rows(),$moment);if(!llsd_mutex_held()||time()-$s['started']>1800)llsd_fail('VERIFY_TIMEOUT_OR_MUTEX_LOST');llsd_cycle_settings($s);$next['last_verified_full_sync']=time();}
    if($next['phase']==='UPDATING')$next['page_not_before']=(int)ceil(microtime(true))+5;
    llsd_put($current,$next);llsd_admin_release();wp_send_json_success(['phase'=>$next['phase'],'stage'=>$next['stage'],'page'=>$m['next'],'total'=>$m['total_pages'],'next_after'=>llsd_page_wait($next,time())]);
}catch(Throwable $e){try{if($request&&llsd_mutex_held()){$cur=llsd_state();if(llsd_cycle_is_claim($cur['state'],$cycle,$who,$request))llsd_put($cur,llsd_cycle_page_failed(llsd_trace_apply($cur['state'],$trace),$cycle,$who,$request,llsd_code($e)));}}catch(Throwable $ignored){}llsd_fail_response($e);}}
add_action('wp_ajax_llsd_step','llsd_step_ajax');

// A cart package and actual rate carry the generation. Never treat pending zero as free.
add_filter('woocommerce_cart_shipping_packages',static function($packages){$g=llsd_generation();foreach($packages as &$p)$p['llsd_generation']=$g?:'BLOCKED';unset($p);return $packages;},101);
add_filter('woocommerce_package_rates',static function($rates,$package){$g=llsd_generation();foreach($rates as $rate){if(!($rate instanceof WC_Shipping_Rate)||$rate->get_method_id()!=='fivepost_shipping_method')continue;
    if($g&&($package['llsd_generation']??null)===$g){$rate->add_meta_data('_llsd_generation',$g);}else{$rate->set_cost(0);$rate->set_taxes([]);$rate->add_meta_data('_lldfix_quote',false);$rate->add_meta_data('_llra_confirmed',false);$rate->add_meta_data('_llsd_generation',false);}}
    return $rates;},122,2);
function llsd_order_generation_ok($data){$g=llsd_checkout_generation();if(!$g||!function_exists('WC')||!WC()->session||!WC()->shipping())return false;
    $chosen=array_values((array)WC()->session->get('chosen_shipping_methods',[]));$pack=WC()->shipping()->get_packages();if($chosen!==['fivepost_shipping_method:pickup']||count($pack)!==1)return false;
    $p=reset($pack);$r=$p['rates'][$chosen[0]]??null;return ($p['llsd_generation']??null)===$g&&$r instanceof WC_Shipping_Rate&&($r->get_meta_data()['_llsd_generation']??null)===$g&&llsd_mutex_held();}
// Manual control; browser requests one page at a time, never an uncontrolled retry loop.
add_action('admin_menu',static function(){add_submenu_page('woocommerce','Справочник 5Post','Справочник 5Post','manage_woocommerce','llsd-manual','llsd_admin_page');});
function llsd_admin_page(){if(!current_user_can('manage_woocommerce'))return;try{$s=llsd_state()['state'];$p=llsd_policy($s,time());}catch(Throwable $e){$s=null;$p=['notice'=>'STATE_ERROR'];}
    $resume=is_array($s)&&($s['phase']??null)==='UPDATING'&&($s['operator']??null)===get_current_user_id()&&$s['inflight']===null;
    $start=!is_array($s)||in_array($s['phase']??null,['UNVERIFIED','VERIFIED','FAILED'],true)&&($s['inflight']??null)===null;
    echo '<div class="wrap"><h1>Проверяемое обновление 5Post</h1><p>Состояние: '.esc_html($p['notice']).'</p><p>Во время обновления 5Post недоступен. Остальные способы доставки сохраняются.</p><button class="button button-primary" id="llsd-start" '.(($start||$resume)?'':'disabled').'>'.($resume?'Продолжить проверку':'Обновить и проверить').'</button><p id="llsd-progress" role="status" aria-live="polite"></p></div>';
    if(is_array($s['last_http_failure']??null)){
        $f=$s['last_http_failure'];$details=['first_request_utc'=>isset($s['first_request_utc'])?gmdate('c',$s['first_request_utc']):null,'last_http_failure'=>$f];
        if(is_int($f['received_utc']??null))$details['last_http_failure']['received_utc']=gmdate('c',$f['received_utc']);
        if(is_array($s['first_429']??null)){$details['first_429']=$s['first_429'];$details['first_429']['received_utc']=gmdate('c',$s['first_429']['received_utc']);}
        echo '<h2>Последняя ошибка HTTP</h2><pre>'.esc_html(wp_json_encode($details,JSON_PRETTY_PRINT)).'</pre>';
    }
    $config=['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('llsd_manual_sync'),'resume'=>$resume?$s['cycle']:null];
    echo '<script>(function(){const c='.wp_json_encode($config,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';const b=document.getElementById("llsd-start"),out=document.getElementById("llsd-progress");async function ask(action,extra={}){const body=new URLSearchParams({action,nonce:c.nonce,...extra});const r=await fetch(c.ajax,{method:"POST",credentials:"same-origin",body});const j=await r.json();if(!r.ok||!j.success)throw Error(j.data?.code||"Ошибка запроса");return j.data;} b.addEventListener("click",async()=>{b.disabled=true;try{const cycle=c.resume||(await ask("llsd_begin")).cycle;for(let i=0;i<500;i++){const r=await ask("llsd_step",{cycle});if(r.retry_after!==undefined){out.textContent="Повтор чтения страницы "+(r.page+1)+": "+r.code+". Пауза "+r.retry_after+" с.";await new Promise(resolve=>setTimeout(resolve,(r.retry_after+1)*1000));continue;}if(r.wait_after!==undefined){await new Promise(resolve=>setTimeout(resolve,(r.wait_after+1)*1000));continue;}out.textContent=(r.stage==="PAGES"?"Загрузка":"Проверка")+": "+r.page+" / "+r.total;if(r.phase==="VERIFIED"){out.textContent="Справочник полностью сверён. Обновление подтверждено.";return;}if(r.next_after>0)await new Promise(resolve=>setTimeout(resolve,r.next_after*1000));}throw Error("Достигнут предел проверки");}catch(e){out.textContent="Обновление не подтверждено: "+e.message+". Обновите страницу для проверки состояния.";}});})();</script>';
}
add_action('admin_notices',static function(){if(!current_user_can('manage_woocommerce'))return;try{$s=llsd_state()['state'];$p=llsd_policy($s,time());$notice=$p['notice'];}catch(Throwable $e){$notice='STATE_ERROR';}if($notice==='OK')return;echo '<div class="notice notice-warning"><p>5Post: '.esc_html($notice).'. <a href="'.esc_url(admin_url('admin.php?page=llsd-manual')).'">Проверяемое обновление справочника</a>.</p></div>';});
// Independent host scheduler calls this function. Staging never sends real mail.
function llsd_notice_status(){try{return llsd_policy(llsd_state()['state'],time())['notice'];}catch(Throwable $e){return 'STATE_ERROR';}}
require_once __DIR__.'/sync-notice.php';
// Invoke from an independent host job. The only default staging action is a
// status return; QA can inject a harmless sender. A production mail sender
// and the scheduler itself require the separate production packaging/demonstration.
function llsd_notice_tick($sender=null){global $wpdb;$status=llsd_notice_status();if(!is_callable($sender))return ['status'=>$status,'mail'=>'STAGING_SUPPRESSED'];
    try{$state=llsd_state()['state'];$old=llsd_db_read($wpdb,LLSD_NOTICE_KEY);
        return llsd_notice_dispatch($state,$old['state'],time(),
            static function($due)use($old){llsd_put($old,$due,LLSD_NOTICE_KEY);},$sender,
            static function($due)use($wpdb){$cur=llsd_db_read($wpdb,LLSD_NOTICE_KEY);if(($cur['state']['last_attempt']??null)===$due['last_attempt'])llsd_put($cur,$due,LLSD_NOTICE_KEY);});
    }catch(Throwable $e){return ['status'=>$status,'mail'=>'FAILED'];}}

// CLI only, after independently verified host maintenance/quiescence. Never
// expose an HTTP endpoint that clears an in-flight reservation.
if(defined('WP_CLI')&&WP_CLI){
    WP_CLI::add_command('llsd recovery-status',static function(){
        $s=llsd_state()['state'];
        WP_CLI::line(wp_json_encode(['phase'=>$s['phase']??'UNVERIFIED','cycle'=>$s['cycle']??null,'inflight'=>$s['inflight']??null,'revision'=>$s['revision']??null]));
    });
    WP_CLI::add_command('llsd abandon',static function($args,$assoc){
        try{
            if(count($args)!==2||($assoc['workers-drained']??null)!=='CONFIRMED' || !llsd_token($args[0]))llsd_fail('RECOVERY_NOT_AUTHORIZED');
            llsd_require_mutex();$old=llsd_state();
            $next=llsd_cycle_abandon($old['state'],$args[0],$args[1]==='NONE'?null:$args[1],true);
            llsd_put($old,$next);llsd_admin_release();WP_CLI::success('FAILED; 5Post remains blocked until a new full verified cycle.');
        }catch(Throwable $e){WP_CLI::error(llsd_code($e));}
    });
    WP_CLI::add_command('llsd invalidate-rollback',static function($args,$assoc){
        try{
            if(!defined('LLSD_ROLLBACK_HOLD')||count($args)!==1||($assoc['workers-drained']??null)!=='CONFIRMED')llsd_fail('RECOVERY_NOT_AUTHORIZED');
            llsd_require_mutex();$old=llsd_state();$next=llsd_rollback_invalidate($old['state'],$args[0],true);
            llsd_put($old,$next);llsd_admin_release();WP_CLI::success('FAILED; fresh verification required.');
        }catch(Throwable $e){WP_CLI::error(llsd_code($e));}
    });
    WP_CLI::add_command('llsd notice-probe',static function(){
        WP_CLI::line(wp_json_encode(llsd_notice_probe(time())));
    });
    WP_CLI::add_command('llsd notice-status',static function(){
        WP_CLI::line(wp_json_encode(llsd_notice_tick()));
    });
}
