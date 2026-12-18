<?php
// Models the documented WordPress hook boundary; never boots WP, DB, or HTTP.
define('ABSPATH','/var/www/test/');define('DB_NAME','fixture');
$GLOBALS['wpdb']=new class {public $base_prefix='wpstg0_',$last_error='';function prepare($s,...$p){return $s;}function get_var($s){return '1';}};
function home_url($p){return 'https://loraleya.ru/test/';}function site_url($p){return home_url($p);}
$GLOBALS['hooks']=[];
function add_action($name,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$name][$priority][]=[$cb,$args];}
function add_filter($name,$cb,$priority=10,$args=1){add_action($name,$cb,$priority,$args);}
function remove_action($name,$cb,$priority=10){foreach($GLOBALS['hooks'][$name][$priority]??[] as $i=>$pair)if($pair[0]===$cb)unset($GLOBALS['hooks'][$name][$priority][$i]);}
function remove_filter($name,$cb,$priority=10){remove_action($name,$cb,$priority);}
function do_action($name,...$a){$h=$GLOBALS['hooks'][$name]??[];ksort($h);foreach($h as $c)foreach($c as [$fn,$n])$fn(...array_slice($a,0,$n));}
function apply_filters($name,$v,...$extra){$h=$GLOBALS['hooks'][$name]??[];ksort($h);foreach($h as $c)foreach($c as [$fn,$n])$v=$fn(...array_slice(array_merge([$v],$extra),0,$n));return $v;}
function is_wp_error($v){return $v instanceof Exception;}function wp_remote_retrieve_response_code($v){return $v['code'];}function wp_remote_retrieve_body($v){return $v['body'];}
function wp_remote_retrieve_header($v,$name){return $v['headers'][$name]??'';}
function wp_send_json_error($v,$code){throw new DomainException($v['code']);}
require __DIR__.'/sync-wordpress.php';
$n=0;function check($ok,$label){global $n;if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(1);}++$n;echo "PASS $label\n";}
function rejects($fn,$code,$label){try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$label);return;}check(false,$label);}
$settings=['url'=>'https://api-omni.x5.ru/api/v1/pickuppoints/query','deadline'=>time()+1800];$r=['code'=>200,'body'=>'{"number":0,"content":[]}'];$a=['timeout'=>15000,'redirection'=>5,'blocking'=>true,'method'=>'POST','body'=>'{"pageNumber":0,"pageSize":1000}'];
function observed($r,$a,$url){$a=apply_filters('http_request_args',$a,$url);do_action('http_api_debug',$r,'response','transport',$a,$url);}
[$body,$result]=llsd_observed_page($settings,0,fn()=>observed($r,$a,$settings['url']));check($body['number']===0,'real response hook matched in model');
rejects(fn()=>llsd_observed_page($settings,0,fn()=>observed($r,$a,'https://other.invalid/query')),'HTTP_PAGE_NOT_OBSERVED','unexpected endpoint denied');
rejects(fn()=>llsd_observed_page($settings,0,fn()=>observed(['code'=>503,'body'=>''], $a,$settings['url'])),'HTTP_PAGE_ERROR','HTTP failure denied');
rejects(fn()=>llsd_observed_page($settings,0,fn()=>observed($r,['method'=>'POST','body'=>'{"pageNumber":1,"pageSize":1000}'],$settings['url'])),'HTTP_PAGE_REQUEST','wrong page denied');
rejects(fn()=>llsd_observed_page($settings,0,function()use($r,$a,$settings){observed($r,$a,$settings['url']);observed($r,$a,$settings['url']);}),'HTTP_PAGE_ERROR','duplicate HTTP response denied');
rejects(fn()=>do_action(LLSD_NATIVE_AJAX),'USE_CONTROLLED_REFRESH','direct native action denied');
add_action(LLSD_NATIVE_AJAX,static function(){echo json_encode(['ans'=>true,'pgn'=>(int)$_POST['pgn']+1,'tot'=>1,'isl'=>true]);$end=apply_filters('wp_die_ajax_handler',null);$end();},10);
$_POST=['action'=>'fixture'];$r=llsd_native_page(0);check($r['pgn']===1&&$_POST===['action'=>'fixture']&&empty($GLOBALS['llsd_native_inside']),'native response captured without leaking output or request state');
check(isset($GLOBALS['hooks']['woocommerce_package_rates'][122])&&isset($GLOBALS['hooks']['woocommerce_cart_shipping_packages'][101]),'generation hooks registered');
$auth='https://api-omni.x5.ru/jwt-generate-claims/rs256/1?fixture=1';
check(llsd_http_limits($a,$auth,$settings,time())['timeout']===20,'JWT request capped');
check(llsd_http_limits($a,$settings['url'],$settings,time())['redirection']===0,'pickup redirects disabled');
check(llsd_http_limits($a,$settings['url'],array_replace($settings,['deadline'=>time()+3]),time())['timeout']===3,'remaining cycle budget caps request');
check(llsd_http_limits($a,'https://other.invalid/query',$settings,time())===$a,'unrelated traffic unchanged');
rejects(fn()=>llsd_http_limits($a,$auth,array_replace($settings,['deadline'=>1]),time()),'CYCLE_EXPIRED','expired cycle refuses network call');
check(apply_filters('http_request_args',$a,$settings['url'])===$a,'temporary HTTP filter removed after error');
// A synthetic file-origin/capture fixture, not a copy of the owner's test guard.
$hook=LLSD_NATIVE_CRON;$blocker=static function()use($hook){};
$sha=hash_file('sha256',__FILE__);$only=[PHP_INT_MIN=>[['function'=>$blocker]]];
check(llsd_cron_callbacks_safe([],'missing',''),'no registered cron callback accepted');
check(llsd_cron_callbacks_safe($only,__FILE__,$sha),'reviewed static blocker at earliest priority accepted');
check(!llsd_cron_callbacks_safe($only,__FILE__,str_repeat('0',64)),'changed guard fingerprint denied');
check(!llsd_cron_callbacks_safe($only,__DIR__.'/sync-wordpress.php',$sha),'wrong origin denied');
check(!llsd_cron_callbacks_safe([10=>[['function'=>$blocker]]],__FILE__,$sha),'different priority denied');
check(!llsd_cron_callbacks_safe($only+[10=>[['function'=>'unknown_writer']]],__FILE__,$sha),'additional cron callback denied');
$hook='other_event';$wrong=static function()use($hook){};
check(!llsd_cron_callbacks_safe([PHP_INT_MIN=>[['function'=>$wrong]]],__FILE__,$sha),'wrong captured hook denied');
rejects(fn()=>llsd_observed_page($settings,0,function()use($a,$settings){observed(['code'=>429,'body'=>''], $a,$settings['url']);throw new RuntimeException('fixture SDK failure');},true),'READONLY_HTTP_429','observed read-only HTTP code survives SDK exception');
rejects(fn()=>llsd_observed_page($settings,0,function()use($a,$settings){observed(['code'=>503,'body'=>''], $a,$settings['url']);throw new DomainException('NATIVE_PAGE_FAILED');}),'NATIVE_PAGE_FAILED','native error still not retry-classified');
check(llsd_readonly_http_code(429)==='READONLY_HTTP_429','safe HTTP status emitted');
check(llsd_readonly_http_code('503')==='READONLY_HTTP_503','numeric string status accepted');
check(llsd_readonly_http_code('private API response')==='READONLY_PAGE_FAILED','arbitrary response text never emitted');
$now=1760000000;
check(llsd_retry_after_seconds('60',$now)===60,'numeric Retry-After');
check(llsd_retry_after_seconds(gmdate('D, d M Y H:i:s',$now+60).' GMT',$now)===60,'HTTP date Retry-After');
check(llsd_retry_after_seconds('private token',$now)===null,'arbitrary Retry-After rejected');
check(llsd_retry_after_seconds('999999999999999999999',$now)===1801,'oversized numeric wait cannot fit cycle');
$fixture=['code'=>429,'body'=>'PRIVATE BODY','headers'=>['retry-after'=>'60','ratelimit-remaining'=>'0','x-ratelimit-reset'=>'1760000060','x-ratelimit-limit'=>'PRIVATE VALUE','authorization'=>'PRIVATE TOKEN']];
$f=llsd_http_failure_metadata($fixture,'pickup',23,$now);
check($f['headers']===['ratelimit-remaining'=>0,'x-ratelimit-reset'=>1760000060,'retry-after-seconds'=>60]&&$f['page_zero_based']===23,'only numeric allowed headers retained');
check(strpos(json_encode($f),'PRIVATE')===false,'no body or arbitrary header leakage');
$trace=[];
try{llsd_observed_page($settings,0,fn()=>observed($fixture,$a,$auth),true,$trace);check(false,'auth failure must reject');}
catch(DomainException $e){check($e->getMessage()==='HTTP_PAGE_NOT_OBSERVED'&&$trace['last_http_failure']['route']==='auth','auth 429 distinct from pickup 429');}
$trace=[];
try{llsd_observed_page($settings,0,fn()=>observed($fixture,$a,$settings['url']),true,$trace);check(false,'pickup failure must reject');}
catch(DomainException $e){check($e->getMessage()==='READONLY_HTTP_429'&&$trace['last_http_failure']['route']==='pickup'&&$trace['first_429']['status']===429&&is_int($trace['first_request_utc']),'pickup failure and first request retained');}
$state=llsd_trace_apply(['first_request_utc'=>$now],$trace);
check($state['first_request_utc']===$now&&$state['last_http_failure']['status']===429,'first cycle timestamp immutable');
check(llsd_trace_apply($state,[])===$state,'successful later call does not erase last failure');
require __DIR__.'/integration/lora-delivery-sync-rollback-hold.php';
check(defined('LLSD_ROLLBACK_HOLD')&&!llsd_paths_ready(),'rollback blocks controller readiness');
check(apply_filters('pre_schedule_event',null,(object)['hook'=>LLSD_NATIVE_CRON])===false,'rollback suppresses native scheduling');
check(apply_filters('pre_schedule_event',null,(object)['hook'=>'unrelated_event'])===null,'rollback preserves unrelated scheduling');
check(apply_filters('woocommerce_cart_shipping_packages',[[]])[0]['llsd_generation']==='ROLLBACK_HOLD','rollback separates cached rates');
rejects(fn()=>do_action(LLSD_NATIVE_AJAX),'USE_CONTROLLED_REFRESH','rollback continues denying native AJAX');
echo "TOTAL $n PASS\n";
