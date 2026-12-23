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
// Private scheduled CLI only. Do not load wp-cron.php or dispatch its queue.
define('DISABLE_WP_CRON',true);
define('DOING_CRON',true);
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
// A login form can terminate wp-load.php with die() and exit code zero.
// Never pass HTML to the cron log. The wrapper sets NOTICE_STOP on nonzero.
ob_start(static fn(string $chunk): string=>'',4096);
$a4Stage='BOOTSTRAP';
register_shutdown_function(static function()use(&$a4Stage): void {
    if($a4Stage==='VERIFIED')return;
    fwrite(STDERR,"NOTICE_JOB_FAILED ".$a4Stage.PHP_EOL);
    exit(1);
});

function lls1_cli_heartbeat(): ?int {
    // Fresh connection, no option cache and no uncommitted writer snapshot.
    $db=lls1_wp_db();
    try{
        $rows=$db->query("SELECT option_value FROM wpstg0_options WHERE option_name='ll_delivery_sync_notice_v2' LIMIT 2")->fetch_all(MYSQLI_NUM);
        if(!$rows)return null;
        $record=json_decode($rows[0][0],true,32,JSON_THROW_ON_ERROR);
        $stamp=$record['heartbeat']??null;
        if(count($rows)!==1||($record['schema']??null)!==3||!is_int($stamp)||$stamp<=0)
            throw new RuntimeException();
        return $stamp;
    }finally{$db->close();}
}
try{
    require $root.'/wp-load.php';
    $a4Stage='SCOPE';
    if(!lls1_wp_scope()||!DISABLE_WP_CRON||!DOING_CRON||defined('LLSD_ROLLBACK_HOLD')
        ||!function_exists('lls1_notice_tick'))throw new RuntimeException();
    lls1_wp_settings();
    $a4Stage='BEFORE';
    $a4Before=lls1_cli_heartbeat();
    $a4Start=time();
    if($a4Before!==null&&$a4Before>=$a4Start)throw new RuntimeException();
    $a4Stage='TICK';
    $a4Tick=lls1_notice_tick();
    $a4End=time();
    if(($a4Tick['reservation']??null)!=='COMMITTED'||!is_array($a4Tick['results']??null)
        ||array_diff($a4Tick['results'],['SIMULATED']))throw new RuntimeException();
    $a4Stage='READBACK';
    $a4After=lls1_cli_heartbeat();
    if($a4After===null||$a4After<=($a4Before??0)||$a4After<$a4Start||$a4After>$a4End)
        throw new RuntimeException();
    $a4Stage='OUTPUT';
    $a4Line=json_encode(['mode'=>'SIMULATED','status'=>$a4Tick['status'],'results'=>$a4Tick['results'],
        'previous_heartbeat'=>$a4Before,'heartbeat'=>$a4After,'heartbeat_verified'=>true],JSON_THROW_ON_ERROR).PHP_EOL;
    if(fwrite(STDOUT,$a4Line)!==strlen($a4Line))throw new RuntimeException();
    $a4Stage='VERIFIED';
}catch(Throwable $e){exit(1);}
exit(0);
