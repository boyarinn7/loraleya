<?php
/** WP doubles only. The plugin SDK uses A4OfflineHttp, never cURL. */
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(64);
require_once __DIR__.'/fixture-a4-yookassa.php';
define('YOOKASSA_VERSION','2.17.3');
define('ARRAY_A','ARRAY_A');
define('ABSPATH',__DIR__.'/fixture-only/');
function wp_get_environment_type(){return $GLOBALS['env4'];}
function home_url($path){return 'https://loraleya.ru'.$path;}
function site_url($path){return home_url($path);}
function get_option($key,$fallback=''){return $key==='yookassa_shop_id'?A4_SHOP:$fallback;}
class YooKassaGatewayEPL {
    public $enabled='yes';
    public function getApiClient(){return new \YooKassa\Client($GLOBALS['mock4']);}
}
function WC(){return new class{
    function payment_gateways(){return new class{
        function payment_gateways(){return ['yookassa_epl'=>new YooKassaGatewayEPL()];}
    };}
};}
$wpdb=new class{
    public $prefix='wpstg0_',$last_error='',$reads=0;
    function prepare($sql,$id){
        if(!str_contains($sql,'demo_yookassa_payment')||$id!==A4_TX)throw new RuntimeException();
        return 'synthetic';
    }
    function get_results($sql,$mode){++$this->reads;return a4links();}
};
$mock4=new A4OfflineHttp();
$env4='staging';
function blocked4(){
    try{lls1_yk_wp_receipt(a4snapshot());}catch(DomainException $e){return;}
    throw new RuntimeException('Scope accepted');
}
blocked4();
$env4='production';
blocked4();
if($wpdb->reads!==0||$mock4->trace->paths!==[])throw new RuntimeException('Unexpected access');
$wpdb->prefix='demo_';
$proof=lls1_yk_wp_receipt(a4snapshot());
if($proof['order_id']!==4201||$proof['amount_minor']!==275050||$wpdb->reads!==1||count($mock4->trace->paths)!==2)
    throw new RuntimeException('Adapter mismatch');
$wpdb->last_error='simulated';
blocked4();
if(count($mock4->trace->paths)!==2)throw new RuntimeException('SQL error ignored');
echo "A4 WP double PASS 4, external 0\n";
