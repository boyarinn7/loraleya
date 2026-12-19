<?php
/** Read-only transport extracted from accepted baseline e512d31; no native writer or hook registration on include. */
require_once __DIR__.'/single-scan-core.php';
function lls1_net_code($e){return $e instanceof DomainException&&preg_match('/\A[A-Z0-9_]{1,60}\z/D',$e->getMessage())?$e->getMessage():'SYNC_INTERNAL_ERROR';}
function lls1_net_settings(){
    if(!defined('FIVEPOST_PLUGIN_DIR')||get_file_data(FIVEPOST_PLUGIN_DIR.'fivepost.php',['version'=>'Version'])['version']!=='1.0.12')llsd_fail('VENDOR_VERSION_UNVERIFIED');
    require_once FIVEPOST_PLUGIN_DIR.'classes/shipping.class.php';
    $s=new Fivepost_Shipping_Method();$key=$s->get_option('api_key');$mode=$s->get_option('api_wtype');
    if(!$s->has_settings()||!is_string($key)||$key===''||!in_array($mode,['TEST','API'],true)||$s->get_option('service_enlog')==='yes')llsd_fail('SOURCE_SETTINGS_UNVERIFIED');
    return ['key'=>$key,'mode'=>$mode,'binding'=>hash_hmac('sha256',$mode."\0".$key,wp_salt('auth')),
        'url'=>($mode==='TEST'?'https://api-preprod-omni.x5.ru':'https://api-omni.x5.ru').'/api/v1/pickuppoints/query'];
}
function lls1_net_http_route($url,$settings){
    $auth=dirname(dirname(dirname(dirname($settings['url'])))).'/jwt-generate-claims/rs256/1';
    if($url===$settings['url'])return 'pickup';
    return explode('?',$url,2)[0]===$auth?'auth':null;
}
function lls1_net_http_limits($args,$url,$settings,$now){
    if(lls1_net_http_route($url,$settings)===null)return $args;
    $remaining=($settings['deadline']??0)-$now;if($remaining<=0)llsd_fail('CYCLE_EXPIRED');
    $timeout=$args['timeout']??20;if(!is_numeric($timeout)||!is_finite((float)$timeout)||(float)$timeout<=0)$timeout=20;
    $args['timeout']=min(20,$remaining,(float)$timeout);$args['redirection']=0;$args['blocking']=true;
    return $args;
}
// Keep only known, numeric HTTP metadata. Never retain URLs, bodies, credentials
// or arbitrary header values. Retry-After date accepts the standard HTTP GMT form.
function lls1_net_header_number($v){
    if(is_int($v))return $v>=0?$v:null;
    return is_string($v)&&preg_match('/\A[0-9]{1,10}\z/D',trim($v))?(int)trim($v):null;
}
function lls1_net_retry_after_seconds($v,$now){
    $n=lls1_net_header_number($v);if($n!==null)return $n;
    if(is_string($v)&&preg_match('/\A[0-9]+\z/D',trim($v))){
        $digits=ltrim(trim($v),'0');$max=(string)PHP_INT_MAX;
        return strlen($digits)>strlen($max)||(strlen($digits)===strlen($max)&&strcmp($digits,$max)>0)?PHP_INT_MAX:(int)$digits;
    }
    if(!is_string($v)||strlen($v)>40)return null;
    $tz=new DateTimeZone('UTC');
    $d=DateTimeImmutable::createFromFormat('!D, d M Y H:i:s \G\M\T',$v,$tz);
    if(!$d||$d->format('D, d M Y H:i:s \G\M\T')!==$v)return null;
    return max(0,$d->getTimestamp()-$now);
}
function lls1_net_http_failure_metadata($res,$route,$page,$now){
    if(!in_array($route,['auth','pickup'],true))return null;
    if(is_wp_error($res))return ['route'=>$route,'page_zero_based'=>$page,'received_utc'=>$now,'status'=>null,'transport_error'=>true,'headers'=>[],'retry_after_seconds'=>null];
    $status=wp_remote_retrieve_response_code($res);
    if(!is_int($status)&&!(is_string($status)&&preg_match('/\A[0-9]{3}\z/D',$status)))return null;
    $status=(int)$status;if($status<300||$status>599)return null;
    $headers=[];
    foreach(['ratelimit-limit','ratelimit-remaining','ratelimit-reset','x-ratelimit-limit','x-ratelimit-remaining','x-ratelimit-reset'] as $name){
        $n=lls1_net_header_number(wp_remote_retrieve_header($res,$name));if($n!==null)$headers[$name]=$n;
    }
    $retry=lls1_net_retry_after_seconds(wp_remote_retrieve_header($res,'retry-after'),$now);
    if($retry!==null)$headers['retry-after-seconds']=$retry;
    return ['route'=>$route,'page_zero_based'=>$page,'received_utc'=>$now,'status'=>$status,'transport_error'=>false,'headers'=>$headers,'retry_after_seconds'=>$retry];
}
function lls1_net_trace_apply($s,$trace){
    if(!isset($s['first_request_utc'])&&is_int($trace['first_request_utc']??null))$s['first_request_utc']=$trace['first_request_utc'];
    if(is_array($trace['last_http_failure']??null))$s['last_http_failure']=$trace['last_http_failure'];
    if(!isset($s['first_429'])&&is_array($trace['first_429']??null))$s['first_429']=$trace['first_429'];
    return $s;
}
function lls1_net_observed_page($settings,$page,$call,$readonly=false,&$trace=null){$trace=[];$seen=null;$count=0;$error=null;$http_failure=null;$hook=static function($res,$context,$class,$args,$url)use($settings,$page,&$seen,&$count,&$error,&$http_failure,&$trace){
    $route=lls1_net_http_route($url,$settings);
    if($context!=='response'||$route===null)return;
    $failure=lls1_net_http_failure_metadata($res,$route,$page,time());if($failure!==null){$trace['last_http_failure']=$failure;if($failure['status']===429&&!isset($trace['first_429']))$trace['first_429']=$failure;}
    if($route!=='pickup')return;++$count;
    try{if($count!==1||($args['method']??null)!=='POST'||!is_numeric($args['timeout']??null)||$args['timeout']<=0||$args['timeout']>20||($args['redirection']??null)!==0||($args['blocking']??null)!==true)llsd_fail('HTTP_PAGE_ERROR');
        $body=json_decode($args['body']??'',true,16,JSON_THROW_ON_ERROR);if(($body['pageNumber']??null)!==$page||($body['pageSize']??null)!==1000)llsd_fail('HTTP_PAGE_REQUEST');
        if(is_wp_error($res))llsd_fail('HTTP_PAGE_ERROR');
        $status=wp_remote_retrieve_response_code($res);
        if(!in_array($status,[200,'200'],true)){$http_failure=lls1_net_readonly_http_code($status);llsd_fail('HTTP_PAGE_ERROR');}
        $raw=wp_remote_retrieve_body($res);if(!is_string($raw)||strlen($raw)>20*1024*1024)llsd_fail('HTTP_PAGE_SIZE');
        $seen=json_decode($raw,true,64,JSON_THROW_ON_ERROR);if(!is_array($seen))llsd_fail('HTTP_PAGE_JSON');
    }catch(Throwable $e){$error=lls1_net_code($e);}
};$limits=static function($args,$url)use($settings,&$trace){$now=time();$args=lls1_net_http_limits($args,$url,$settings,$now);if(lls1_net_http_route($url,$settings)!==null&&!isset($trace['first_request_utc']))$trace['first_request_utc']=$now;return $args;};
add_filter('http_request_args',$limits,PHP_INT_MAX,2);add_action('http_api_debug',$hook,PHP_INT_MAX,5);
$caught=null;try{$native=$call();}catch(Throwable $e){$caught=$e;}finally{remove_action('http_api_debug',$hook,PHP_INT_MAX);remove_filter('http_request_args',$limits,PHP_INT_MAX);}
if($readonly&&$count===1&&$http_failure!==null&&$error==='HTTP_PAGE_ERROR')llsd_fail($http_failure);
if($caught!==null)throw $caught;
if($error||$count!==1||!is_array($seen))llsd_fail($error?:'HTTP_PAGE_NOT_OBSERVED');return [$seen,$native];}
function lls1_net_readonly_http_code($code){
    if(is_int($code)||(is_string($code)&&preg_match('/\A[0-9]{3}\z/D',$code))){
        $n=(int)$code;if($n>=300&&$n<=599)return 'READONLY_HTTP_'.$n;
    }
    return 'READONLY_PAGE_FAILED';
}
function lls1_net_readonly_page($settings,$page){
    $sdk=new \Ipol\Fivepost\Api\Sdk(new \Ipol\Fivepost\Api\Adapter\CurlAdapter(15,false),'',null,$settings['mode']);
    $req=new \Ipol\Fivepost\Api\Entity\Request\JwtGenerate();$req->setApikey($settings['key']);$auth=$sdk->jwtGenerate($req)->getResponse();$jwt=$auth->getJwt();if(!$auth->getSuccess()||!is_string($jwt)||$jwt==='')llsd_fail('SOURCE_AUTH_FAILED');
    $sdk=new \Ipol\Fivepost\Api\Sdk(new \Ipol\Fivepost\Api\Adapter\CurlAdapter(15,false),$jwt,null,$settings['mode']);unset($jwt);
    $req=new \Ipol\Fivepost\Api\Entity\Request\PickupPoints();$req->setPageNumber($page)->setPageSize(1000);$r=$sdk->pickupPoints($req)->getResponse();if(!$r->getSuccess())llsd_fail('READONLY_PAGE_FAILED');return true;
}

function lls1_net_page(array $settings,int $page,int $deadline,array &$trace): array {
    $settings['deadline']=$deadline;
    [$raw,$ok]=lls1_net_observed_page($settings,$page,fn()=>lls1_net_readonly_page($settings,$page),true,$trace);
    if($ok!==true)llsd_fail('READONLY_PAGE_FAILED');
    return $raw;
}
