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
function apply_filters($name,$v){$h=$GLOBALS['hooks'][$name]??[];ksort($h);foreach($h as $c)foreach($c as [$fn,$n])$v=$fn($v);return $v;}
function is_wp_error($v){return $v instanceof Exception;}function wp_remote_retrieve_response_code($v){return $v['code'];}function wp_remote_retrieve_body($v){return $v['body'];}
function wp_send_json_error($v,$code){throw new DomainException($v['code']);}
require __DIR__.'/sync-wordpress.php';
$n=0;function check($ok,$label){global $n;if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(1);}++$n;echo "PASS $label\n";}
function rejects($fn,$code,$label){try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$label);return;}check(false,$label);}
$settings=['url'=>'https://api-omni.x5.ru/api/v1/pickuppoints/query'];$r=['code'=>200,'body'=>'{"number":0,"content":[]}'];$a=['method'=>'POST','body'=>'{"pageNumber":0,"pageSize":1000}'];
function observed($r,$a,$url){do_action('http_api_debug',$r,'response','transport',$a,$url);}
[$body,$result]=llsd_observed_page($settings,0,fn()=>observed($r,$a,$settings['url']));check($body['number']===0,'real response hook matched in model');
rejects(fn()=>llsd_observed_page($settings,0,fn()=>observed($r,$a,'https://other.invalid/query')),'HTTP_PAGE_NOT_OBSERVED','unexpected endpoint denied');
rejects(fn()=>llsd_observed_page($settings,0,fn()=>observed(['code'=>503,'body'=>''], $a,$settings['url'])),'HTTP_PAGE_ERROR','HTTP failure denied');
rejects(fn()=>llsd_observed_page($settings,0,fn()=>observed($r,['method'=>'POST','body'=>'{"pageNumber":1,"pageSize":1000}'],$settings['url'])),'HTTP_PAGE_REQUEST','wrong page denied');
rejects(fn()=>llsd_observed_page($settings,0,function()use($r,$a,$settings){observed($r,$a,$settings['url']);observed($r,$a,$settings['url']);}),'HTTP_PAGE_ERROR','duplicate HTTP response denied');
rejects(fn()=>do_action(LLSD_NATIVE_AJAX),'USE_CONTROLLED_REFRESH','direct native action denied');
add_action(LLSD_NATIVE_AJAX,static function(){echo json_encode(['ans'=>true,'pgn'=>(int)$_POST['pgn']+1,'tot'=>1,'isl'=>true]);$end=apply_filters('wp_die_ajax_handler',null);$end();},10);
$_POST=['action'=>'fixture'];$r=llsd_native_page(0);check($r['pgn']===1&&$_POST===['action'=>'fixture']&&empty($GLOBALS['llsd_native_inside']),'native response captured without leaking output or request state');
check(isset($GLOBALS['hooks']['woocommerce_package_rates'][122])&&isset($GLOBALS['hooks']['woocommerce_cart_shipping_packages'][101]),'generation hooks registered');
echo "TOTAL $n PASS\n";
