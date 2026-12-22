<?php
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(64);
$root=getenv('YK_A4_ROOT');
if(!$root||!is_file($root.'/yookassa.php')||!preg_match('/Version:\s+2\.17\.3\s/',file_get_contents($root.'/yookassa.php')))exit(65);
require_once $root.'/includes/lib/vendor/autoload.php';
require_once __DIR__.'/single-scan-yookassa.php';
require_once __DIR__.'/fixture-a4-ledger.php';
const A4_TX='2a173000-000f-4000-8000-012345678901';
const A4_SHOP='10101';
function a4snapshot(): array {
    return ['order_id'=>4201,'total'=>'2750.50','payment_method'=>'yookassa_epl','transaction'=>A4_TX,
        'currency'=>'RUB','status'=>'processing','refund_total'=>'0.00'];
}
function a4links(): array {return [['order_id'=>'4201','payment_id'=>A4_TX]];}
final class A4OfflineHttp extends \YooKassa\Client\CurlClient {
    public array $payment=['id'=>A4_TX,'status'=>'succeeded','paid'=>true,'test'=>false,'refundable'=>true,
        'recipient'=>['account_id'=>A4_SHOP,'gateway_id'=>'100'],
        'created_at'=>'2026-12-21T09:30:00.000Z','captured_at'=>'2026-12-21T09:31:00.000Z',
        'amount'=>['value'=>'2750.50','currency'=>'RUB'],'refunded_amount'=>['value'=>'0.00','currency'=>'RUB']];
    public array $refunds=['type'=>'list','items'=>[]];
    public string $fail='';
    public object $trace;
    public function __construct(){parent::__construct();$this->trace=(object)['paths'=>[]];}
    public function call($path,$method,$queryParams,$httpBody=null,$headers=[]){
        $this->trace->paths[]=$path;
        if($method!=='GET'||$httpBody!==null)throw new RuntimeException('Unexpected method');
        if($path==='/payments/'.A4_TX&&$queryParams===null)$value=$this->payment;
        elseif($path==='/refunds'&&($queryParams['payment_id']??null)===A4_TX&&($queryParams['limit']??null)===1
            &&count($queryParams)===2)$value=$this->refunds;
        else throw new RuntimeException('Unexpected request '.json_encode($queryParams));
        if($this->fail===$path)throw new RuntimeException('Mock timeout');
        return new \YooKassa\Common\ResponseObject(['code'=>200,'body'=>json_encode($value,JSON_THROW_ON_ERROR)]);
    }
}
