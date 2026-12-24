// Temporary RC3 observer. No browser switches, headers or new endpoints.
function llp_diag_method($methods){
    $v=array_values((array)$methods);
    if(!$v)return '-';
    return match($v[0]){
        'fivepost_shipping_method:pickup'=>'5',
        'll_cdek:manager'=>'C','ll_yandex:manager'=>'Y',default=>'?'};
}
function llp_diag_event($event){
    if(isset($GLOBALS['llp_diag'])&&count($GLOBALS['llp_diag']['events'])<36)
        $GLOBALS['llp_diag']['events'][]=$event;
}
function llp_diag_failure($stage,$e=null){
    if(!isset($GLOBALS['llp_diag'])||isset($GLOBALS['llp_diag']['first']))return;
    try{
        $code='DENY';
        if($e instanceof DomainException){
            $code=in_array($e->getMessage(),[/*LOCAL_CODES*/],true)?$e->getMessage():'DOMAIN';
        }elseif($e instanceof mysqli_sql_exception)$code='SQL_'.(int)$e->getCode();
        elseif($e instanceof JsonException)$code='JSON';
        elseif($e instanceof TypeError)$code='TYPE';
        elseif($e instanceof Error)$code='PHP_ERROR';
        elseif($e)$code='OTHER';
        $GLOBALS['llp_diag']['first']=[$stage,$code,(int)($e?->getLine()??0),llp_diag_ms()];
        if($code==='RUNTIME_CONTRACT'){
            $GLOBALS['llp_diag']['contract']=[
                'utc'=>date_default_timezone_get()==='UTC','cron'=>lls1_wp_cron_safe(),
                'renew'=>has_action('wp_ajax_five_post_force_renew_points','lls1_wp_deny_native')===PHP_INT_MIN,
                'vendor'=>class_exists('WordPress\\Fivepost\\Fivepost_WP',false),
                'legacy'=>function_exists('llsd_state'),'mu'=>defined('WPMU_PLUGIN_DIR')];
        }
    }catch(Throwable $ignored){}
}
function llp_diag_ms(){return (int)((hrtime(true)-$GLOBALS['llp_diag']['start'])/1000000);}
function llp_diag_rate($rates,$step){
    try{
        $state='-';
        foreach($rates as $key=>$rate){
            if(!is_string($key)||!str_starts_with($key,'fivepost_shipping_method'))continue;
            $state=$key==='fivepost_shipping_method:pickup'?'5':'other5';
            if($rate instanceof WC_Shipping_Rate){
                $m=$rate->get_meta_data();
                if(!empty($m['_lldfix_quote']))$state.='T';
                if(!empty($m['_llra_confirmed']))$state.='Q';
                if(!empty($m['_llsd_generation']))$state.='G';
            }
            break;
        }
        llp_diag_event($step.'='.$state);
    }catch(Throwable $ignored){}
    return $rates;
}
function llp_diag_open($path){
    if(!is_file($path)||is_link($path)||realpath($path)!==$path)return null;
    $f=@fopen($path,'r+b');
    if(!$f)return null;
    $s=fstat($f);$start=trim((string)fgets($f,16));
    if(!$s||($s['mode']&077)!==0||$s['nlink']!==1||$s['size']>65536
        ||!preg_match('/^[0-9]{10}$/D',$start)||time()<(int)$start||time()-(int)$start>900){
        fclose($f);return null;
    }
    return $f;
}
function llp_diag_start(){
    if(($_GET['wc-ajax']??null)!=='update_order_review'||($_SERVER['REQUEST_METHOD']??null)!=='POST')return;
    $path=LLP_PRIVATE.'/rc3-review.log';
    if(!($f=llp_diag_open($path)))return;
    fclose($f);
    $GLOBALS['llp_diag']=['utc'=>gmdate('Y-m-d\TH:i:s\Z'),'start'=>hrtime(true),
        'outer'=>llp_diag_method($_POST['shipping_method']??[]),'events'=>[]];
    register_shutdown_function(static function()use($path){
        try{
            $d=$GLOBALS['llp_diag'];$d['ms']=llp_diag_ms();unset($d['start']);
            $d['http']=http_response_code();$d['ready']=defined('LLP_READY');
            $d['fatal']=in_array(error_get_last()['type']??0,[E_ERROR,E_PARSE,E_COMPILE_ERROR],true);
            if(!($f=llp_diag_open($path)))return;
            if(flock($f,LOCK_EX|LOCK_NB)){
                if(fstat($f)['size']<=65536&&fseek($f,0,SEEK_END)===0)fwrite($f,json_encode($d)."\n");
                fflush($f);flock($f,LOCK_UN);
            }
            fclose($f);
        }catch(Throwable $ignored){}
    });
    add_action('wp_loaded',static function(){
        try{
            $form=function_exists('llra_request')?llra_request():[];
            $GLOBALS['llp_diag']['form']=llp_diag_method($form['shipping_method']??[]);
            $GLOBALS['llp_diag']['point']=!empty($form['fivepost_point_id'])&&$form['fivepost_point_id']!=='NoPoint';
            foreach([PHP_INT_MIN=>'in',119=>'theme',120=>'fix',121=>'local',122=>'proof',PHP_INT_MAX-1=>'pre',PHP_INT_MAX=>'out'] as $priority=>$step)
                add_filter('woocommerce_package_rates',static fn($rates)=>llp_diag_rate($rates,$step),$priority);
            add_filter('woocommerce_shipping_chosen_method',static function($default,$rates,$chosen){
                llp_diag_event('pick='.llp_diag_method($chosen).'>'.llp_diag_method($default));
                return $default;
            },PHP_INT_MAX,3);
            add_filter('woocommerce_shipping_packages',static function($packages){
                foreach((array)$packages as $p)llp_diag_rate($p['rates']??[],'package');
                return $packages;
            },PHP_INT_MAX);
            add_filter('woocommerce_update_order_review_fragments',static function($fragments){
                try{
                    $receipt=$fragments['#llra-review-receipt']??'';
                    $GLOBALS['llp_diag']['confirmed']=is_string($receipt)&&str_contains($receipt,'data-llra-confirmed="1"');
                    $GLOBALS['llp_diag']['chosen']=llp_diag_method(WC()->session->get('chosen_shipping_methods',[]));
                }catch(Throwable $ignored){}
                return $fragments;
            },PHP_INT_MAX);
        }catch(Throwable $ignored){}
    },PHP_INT_MAX);
}
try{llp_diag_start();}catch(Throwable $ignored){}
