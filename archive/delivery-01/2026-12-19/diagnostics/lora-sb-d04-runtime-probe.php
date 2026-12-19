<?php
/** Plugin Name: Lora SB-D04 read-only runtime probe (temporary, staging only) */
if (!defined('ABSPATH')) return;
if (rtrim(home_url('/'),'/') !== 'https://loraleya.ru/test'
    || rtrim(site_url('/'),'/') !== 'https://loraleya.ru/test'
    || substr(rtrim(str_replace('\\','/',ABSPATH),'/'),-5) !== '/test'
    || $GLOBALS['wpdb']->base_prefix !== 'wpstg0_') return;

add_action('admin_notices', static function() {
    if (!current_user_can('manage_woocommerce') || ($_GET['page'] ?? '') !== 'llsd-manual') return;
    $url = wp_nonce_url(admin_url('admin-ajax.php?action=llsd_runtime_probe_readonly'), 'llsd_runtime_probe_readonly');
    echo '<div class="notice notice-info"><p><a target="_blank" rel="noopener" href="'.esc_url($url).'">Диагностика SB-D04 (только чтение)</a></p><form method="post" target="_blank" action="'.esc_url(admin_url('admin-ajax.php')).'"><input type="hidden" name="action" value="llsd_failed_page_probe_readonly"><input type="hidden" name="nonce" value="'.esc_attr(wp_create_nonce('llsd_failed_page_probe_readonly')).'"><p><button class="button" type="submit">Проверить ответ API на сбойной странице (без записи ПВЗ)</button></p></form></div>';
});

add_action('wp_ajax_llsd_runtime_probe_readonly', static function() {
    if (!current_user_can('manage_woocommerce') || !check_ajax_referer('llsd_runtime_probe_readonly','_wpnonce',false))
        wp_send_json_error(['code'=>'ACCESS_DENIED'],403);
    $class = 'WordPress\\Fivepost\\Fivepost_WP';
    $native = class_exists($class);
    $ajax = 'wp_ajax_five_post_force_renew_points';
    $cron = 'five_post_every_minute_event';
    $priority = $native ? has_action($ajax,[$class::getInstance(),'actionWpAjaxForseRenewPoints']) : false;
    $callbacks = static function($tag) {
        global $wp_filter;
        $out=[];
        if (!isset($wp_filter[$tag]) || !($wp_filter[$tag] instanceof WP_Hook)) return $out;
        foreach ($wp_filter[$tag]->callbacks as $p=>$items) {
            foreach ($items as $item) {
                $fn=$item['function']; $name='other';
                if (is_array($fn)) $name=(is_object($fn[0])?get_class($fn[0]):(string)$fn[0]).'::'.$fn[1];
                elseif (is_string($fn)) $name=$fn;
                elseif ($fn instanceof Closure) {
                    $r=new ReflectionFunction($fn);
                    $name='Closure@'.basename((string)$r->getFileName()).':'.$r->getStartLine();
                }
                $out[]=['priority'=>$p,'callback'=>$name];
            }
        }
        return $out;
    };
    $state='UNKNOWN';
    try { if (function_exists('llsd_state')) $state=llsd_state()['state']['phase']??'UNVERIFIED'; } catch (Throwable $e) { $state='READ_ERROR'; }
    wp_send_json([
        'scope'=>'test / wpstg0_',
        'hold'=>defined('LLSD_ROLLBACK_HOLD'),
        'controller'=>function_exists('llsd_paths_ready'),
        'order_guard'=>function_exists('llodg_verify'),
        'native_class'=>$native,
        'native_ajax_priority'=>$priority,
        'any_cron_callback'=>has_action($cron)!==false,
        'php_timezone'=>date_default_timezone_get(),
        'paths_ready'=>function_exists('llsd_paths_ready') && llsd_paths_ready(),
        'phase'=>$state,
        'ajax_callbacks'=>$callbacks($ajax),
        'cron_callbacks'=>$callbacks($cron),
    ],200,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
});

// One explicit read-only provider probe after a stopped failed cycle. No native
// mutation path, no new sync state, no manifest or directory write, no credentials.
add_action('wp_ajax_llsd_failed_page_probe_readonly',static function(){
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!current_user_can('manage_woocommerce')||!check_ajax_referer('llsd_failed_page_probe_readonly','nonce',false))
        wp_send_json_error(['code'=>'ACCESS_DENIED'],403);
    $out=['scope'=>'test / wpstg0_','mode'=>'READ_ONLY_ONE_PAGE','result'=>'NOT_RUN','http'=>[]];
    $locked=false;$watch=null;
    try{
        if(!function_exists('llsd_state')||!function_exists('llsd_readonly_page'))throw new DomainException('CONTROLLER_MISSING');
        llsd_require_mutex();$locked=true;
        $s=llsd_state()['state'];
        $out['phase']=$s['phase']??'UNVERIFIED';$out['a_completed_pages']=$s['next']??null;$out['b_completed_pages']=$s['b_next']??null;
        $out['previous_error']=$s['error']??null;
        if(!is_array($s)||($s['phase']??null)!=='FAILED'||!array_key_exists('inflight',$s)||$s['inflight']!==null)throw new DomainException('FAILED_STOPPED_CYCLE_REQUIRED');
        $err=$s['error']??'';
        $page=$err==='NATIVE_PAGE_FAILED'?($s['next']??null):($s['b_next']??null);
        if(!is_int($page)||$page<0||$page>=250)throw new DomainException('PROBE_PAGE_INVALID');
        $out['page_zero_based']=$page;
        $settings=llsd_preflight();$settings['deadline']=time()+60;
        $auth=dirname(dirname(dirname(dirname($settings['url'])))).'/jwt-generate-claims/rs256/1';
        $watch=static function($response,$context,$class,$args,$url)use(&$out,$settings,$auth){
            if($context!=='response')return;
            $route=$url===$settings['url']?'pickup':(explode('?',$url,2)[0]===$auth?'auth':null);
            if($route===null)return;
            $status=is_wp_error($response)?null:wp_remote_retrieve_response_code($response);
            $out['http'][]=['route'=>$route,'status'=>is_numeric($status)?(int)$status:null,'transport_error'=>is_wp_error($response),
                'timeout_seconds'=>is_numeric($args['timeout']??null)?(float)$args['timeout']:null];
        };
        add_action('http_api_debug',$watch,PHP_INT_MAX,5);
        [$raw,$ok]=llsd_observed_page($settings,$page,fn()=>llsd_readonly_page($settings,$page),true);
        $out['result']='PAGE_READ_OK';
        foreach(['number','totalPages','totalElements','numberOfElements'] as $k)$out[$k]=is_int($raw[$k]??null)?$raw[$k]:null;
    }catch(Throwable $e){$out['result']=function_exists('llsd_code')?llsd_code($e):'PROBE_ERROR';}
    finally{if($watch!==null)remove_action('http_api_debug',$watch,PHP_INT_MAX);if($locked)llsd_admin_release();}
    wp_send_json($out,200,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
});
