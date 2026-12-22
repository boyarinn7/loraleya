<?php
/** A4. Read-only YooKassa WooCommerce 2.17.3. No calls on include.
 * TEST has no live payment source. No capture, refund, retry or order write. */
require_once __DIR__.'/single-scan-a4.php';

function lls1_yk_local(array $s): void {
    if(!is_int($s['order_id']??null)||$s['order_id']<1
        ||($s['payment_method']??null)!=='yookassa_epl'||($s['currency']??null)!=='RUB'
        ||!in_array($s['status']??null,['processing','completed'],true)
        ||llsd_uuid($s['transaction']??null)!==$s['transaction']
        ||lls1_ship_minor($s['total']??null)<=0||lls1_ship_minor($s['refund_total']??null)!==0)
        llsd_fail('SHIP_PAYMENT_SCOPE');
}

/** Use the plugin's authenticated transport, with separate timeout and retry
 * settings. SDK 2.14.2 maps test=false to null and can turn a missing items
 * field into an empty collection. Validate these fields before conversion. */
function lls1_yk_receipt(array $s,array $links,string $shop,object $transport): array {
    lls1_yk_local($s);
    $tx=$s['transaction'];$minor=lls1_ship_minor($s['total']);
    if(!preg_match('/\A[1-9][0-9]{0,19}\z/D',$shop)||count($links)!==1
        ||($links[0]['payment_id']??null)!==$tx
        ||(string)($links[0]['order_id']??'')!==(string)$s['order_id'])
        llsd_fail('SHIP_PAYMENT_LINK');
    $http=clone $transport;
    $http->setConnectionTimeout(3);
    $http->setTimeout(6);
    $client=new class($http) extends \YooKassa\Client {
        private bool $payment=true;
        protected function decodeData(\YooKassa\Common\ResponseObject $response){
            $data=parent::decodeData($response);
            if(!is_array($data))llsd_fail('SHIP_PAYMENT_RESPONSE');
            if($this->payment){
                $this->payment=false;
                if(($data['test']??null)!==false||($data['paid']??null)!==true
                    ||!is_string($data['amount']['value']??null)||($data['amount']['currency']??null)!=='RUB'
                    ||lls1_ship_minor($data['amount']['value'])<=0
                    ||!is_string($data['captured_at']??null)||$data['captured_at']==='')
                    llsd_fail('SHIP_PAYMENT_RESPONSE');
                if(array_key_exists('refunded_amount',$data)){
                    $r=$data['refunded_amount'];
                    if(($r['currency']??null)!=='RUB'||!is_string($r['value']??null)||lls1_ship_minor($r['value'])!==0)
                        llsd_fail('SHIP_REFUND_REVIEW');
                }
            }elseif(!is_array(json_decode($response->getBody(),false,64,JSON_THROW_ON_ERROR)->items??null)
                ||($data['type']??null)!=='list'||($data['items']??null)!==[]
                ||($data['next_cursor']??null)!==null){
                // Even a pending or canceled case is for the manager.
                llsd_fail('SHIP_REFUND_REVIEW');
            }
            return $data;
        }
    };
    $client->setMaxRequestAttempts(0);
    $p=$client->getPaymentInfo($tx);
    if($p->getId()!==$tx||$p->getStatus()!==\YooKassa\Model\PaymentStatus::SUCCEEDED
        ||$p->getPaid()!==true||$p->getTest()===true||!$p->getCapturedAt()
        ||(string)$p->getRecipient()->getAccountId()!==$shop
        ||$p->getAmount()->getCurrency()!=='RUB'||lls1_ship_minor($p->getAmount()->getValue())!==$minor)
        llsd_fail('SHIP_CAPTURE_UNVERIFIED');
    $refunds=$client->getRefunds(['payment_id'=>$tx,'limit'=>1]);
    if($refunds->getItems()!==[]||$refunds->hasNextCursor())llsd_fail('SHIP_REFUND_REVIEW');
    return ['order_id'=>$s['order_id'],'transaction'=>$tx,'gateway'=>'yookassa_epl',
        'currency'=>'RUB','amount_minor'=>$minor,'state'=>'CAPTURED','refunded_minor'=>0];
}

/** No automatic registration. Only a separate production build may select
 * this adapter. A missing shop ID (including OAuth-only installs) fails closed. */
function lls1_yk_wp_receipt(array $s): array {
    global $wpdb;
    if(!defined('YOOKASSA_VERSION')||YOOKASSA_VERSION!=='2.17.3'
        ||!defined('ABSPATH')||!function_exists('wp_get_environment_type')
        ||wp_get_environment_type()!=='production'||rtrim(home_url('/'),'/')!=='https://loraleya.ru'
        ||rtrim(site_url('/'),'/')!=='https://loraleya.ru'||$wpdb->prefix==='wpstg0_'
        ||function_exists('lora5_guard_allowed')||defined('LLSD_ROLLBACK_HOLD')
        ||!preg_match('/\A[A-Za-z0-9_]+\z/D',$wpdb->prefix))llsd_fail('SHIP_PAYMENT_SCOPE');
    lls1_yk_local($s);
    $gateway=WC()->payment_gateways()->payment_gateways()['yookassa_epl']??null;
    if(!($gateway instanceof YooKassaGatewayEPL)||$gateway->enabled!=='yes')llsd_fail('SHIP_PAYMENT_GATEWAY');
    $rows=$wpdb->get_results($wpdb->prepare("SELECT payment_id,order_id FROM {$wpdb->prefix}yookassa_payment WHERE payment_id=%s LIMIT 2",$s['transaction']),ARRAY_A);
    if($wpdb->last_error||!is_array($rows))llsd_fail('SHIP_PAYMENT_LINK');
    return lls1_yk_receipt($s,$rows,(string)get_option('yookassa_shop_id',''),$gateway->getApiClient()->getApiClient());
}

/** Manager-facing decision for the initiating employee. Never retry a send
 * inside this function. Do not mask errors after reservation as unpaid. */
function lls1_a4_yk_dispatch(Lls1A4Ledger $ledger,string $url,array $args,callable $load,
    callable $transport,callable $readback,?callable $fixture=null): array {
    $manual=['state'=>'MANUAL_REVIEW','message'=>'Передача в 5Post остановлена. Менеджеру нужно сверить заказ, оплату и возвраты в ЮKassa.'];
    $loadChecked=static function()use($load){
        $ctx=$load();
        if(($ctx['decision']['allow']??null)!==true)llsd_fail('SHIP_PREFLIGHT_DENIED');
        return $ctx;
    };
    try{
        $ctx=$loadChecked();
        if($fixture!==null&&(PHP_SAPI!=='cli'||defined('ABSPATH')))return $manual;
        $before=llsd_fingerprint($ctx);
        $receipt=($fixture??'lls1_yk_wp_receipt')($ctx['snapshot']);
        lls1_a4_paid($ctx['snapshot'],$ctx['expected'],$receipt);
        // Payment reads may take seconds. Never send on a stale decision.
        $fresh=$loadChecked();
        if(!hash_equals($before,llsd_fingerprint($fresh)))return $manual;
    }catch(Throwable $e){return $manual;}
    $state=lls1_a4_once($ledger,$url,$args,static fn()=>$fresh,static fn()=>$receipt,$transport,$readback);
    return ['state'=>$state];
}
