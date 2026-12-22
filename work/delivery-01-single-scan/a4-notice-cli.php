<?php
/** Standalone CLI in a private directory. Only argument: absolute TEST root. */
if(PHP_SAPI!=='cli'||$argc!==2||defined('ABSPATH'))exit(64);
$root=realpath($argv[1]);
if(!$root||$argv[1]!==$root||!str_ends_with($root,'/loraleya.ru/test')
    ||realpath($root.'/wp-load.php')!==$root.'/wp-load.php'
    ||!is_file($root.'/wp-content/mu-plugins/lora-delivery-single-scan-loader.php')
    ||is_file($root.'/wp-content/mu-plugins/lora-delivery-sync-rollback-hold.php')
    ||!hash_equals('b15a3c04bbb216dbf6b76717d0ad6636e9aa0e5b9ed08fbe124c8ede9df288f0',
        (string)@hash_file('sha256',$root.'/wp-content/mu-plugins/loraleya-5post-test-guard.php')))exit(65);
ini_set('display_errors','0');
define('DISABLE_WP_CRON',true);
define('WP_USE_THEMES',false);
define('LLS1_A4_SIMULATION',true);
$_SERVER['HTTP_HOST']='loraleya.ru';
$_SERVER['HTTPS']='on';
$_SERVER['REQUEST_URI']='/test/';
$_SERVER['REQUEST_METHOD']='GET';
// Pre-initialize the WP filters before plugins are loaded. No external
// WP HTTP or email during this job, even from unrelated bootstrap callbacks.
foreach(['pre_http_request','pre_wp_mail'] as $hook){
    $GLOBALS['wp_filter'][$hook][PHP_INT_MAX][]=['function'=>static fn()=>false,'accepted_args'=>0];
}
$GLOBALS['wp_filter']['pre_http_request'][PHP_INT_MAX][0]['function']=static fn()=>new WP_Error('lls1_offline');
ob_start();
$exit=1;$out='NOTICE_JOB_FAILED';
try{
    require $root.'/wp-load.php';
    if(!lls1_wp_scope()||!DISABLE_WP_CRON||defined('LLSD_ROLLBACK_HOLD')
        ||!function_exists('lls1_notice_tick'))throw new RuntimeException();
    lls1_wp_settings();
    $r=lls1_notice_tick();
    $out=json_encode(['mode'=>'SIMULATED','status'=>$r['status'],'results'=>$r['results']],JSON_THROW_ON_ERROR);
    if($r['reservation']==='COMMITTED'&&!array_diff($r['results'],['SIMULATED']))$exit=0;
}catch(Throwable $e){}
ob_end_clean();
fwrite(STDOUT,$out.PHP_EOL);
exit($exit);
