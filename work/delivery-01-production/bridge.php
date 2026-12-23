<?php
/** 5Post 1.0.12. Intercept the native serialized request before WP transport.
 * Exactly one guarded WP request. Then save the vendor metadata using WC CRUD
 * and terminate AJAX, so native code cannot send or save the same order twice. */
defined('LLP_BOUND')||exit;
function llp_order(int $id): WC_Order {
    $order=new WC_Order($id);
    if($id<1||$order->get_id()!==$id)llsd_fail('ORDER_UNAVAILABLE');
    $order->read_meta_data(true);
    return $order;
}
function llp_can_send(int $id): bool {
    $p=llp_config();$target=$p['pilot_order']??null;
    return $id>0&&llp_enabled('sales')&&llp_enabled('dispatch')&&is_int($target)
        &&($target===$id||($target===0&&($p['release_all']??false)===true));
}
function llp_reply(string $state): never {
    $message=match($state){
        'CREATED'=>'5Post подтвердил создание отправления. Идентификаторы сохранены.',
        'MANUAL_REVIEW'=>'Отправка остановлена. Сверьте заказ, оплату, возвраты и ПВЗ.',
        'HOLD'=>'Отправка отключена или нет допуска для этого заказа.',
        default=>'Повтор запрещён. Менеджеру нужно сверить заказ с кабинетом 5Post по senderOrderId.'
    };
    wp_send_json(['type'=>$state==='CREATED'?'success':'error','message'=>$message,'state'=>$state]);
    exit;
}
function lls1_dispatch_early(): void {
    try{
        $id=lls1_dispatch_form(wp_unslash($_POST['form']??[]))['order_id'];
        if(!llp_can_send($id))llp_reply('HOLD');
        try{$ctx=lls1_a4_current_request();}finally{llp_checkout_release();}
        if(($ctx['decision']['allow']??null)!==true)llp_reply('MANUAL_REVIEW');
        $GLOBALS['llp_request']=[$id,llsd_fingerprint($ctx)];
    }catch(Throwable $e){llp_reply('MANUAL_REVIEW');}
}
function llp_save_ids(int $id,string $sender,array $r): array {
    $body=$r['body']??null;
    if(!in_array($r['response']['code']??null,[200,202],true)||!is_string($body)||strlen($body)>1048576)return [];
    $list=json_decode($body,true,32,JSON_THROW_ON_ERROR);
    if(!llsd_list($list)||count($list)!==1||($list[0]['created']??null)!==true||!empty($list[0]['errors']))return [];
    $item=$list[0];$cargo=$item['cargoes'][0]??[];
    $meta=['_fivepost_order_id'=>$item['orderId']??null,'_fivepost_sender_order_id'=>$sender,
        '_fivepost_order_cargoes'=>serialize([['id'=>$cargo['cargoId']??null,'snd'=>$sender,'bc'=>$cargo['barcode']??null]])];
    if(!lls1_a4_saved_ids($item,$sender,$meta))return [];
    $order=llp_order($id);
    if(!lls1_order_unsent($order))return [];
    foreach($meta as $key=>$v)$order->update_meta_data($key,$v);
    $order->update_meta_data('_fivepost_sender_order_id_time',date('Y-m-d H:i:s'));
    $order->update_meta_data('_fivepost_order_paytype','Bill');
    $order->save_meta_data();
    $fresh=llp_order($id);$out=[];
    foreach($meta as $key=>$v)$out[$key]=$fresh->get_meta($key,true,'edit');
    return $out;
}
function lls1_dispatch_http_hold($pre,$args,$url){
    static $ticket=null;
    if(!lls1_dispatch_is_order_route($url))return $pre;
    $no=new WP_Error('llp_dispatch_blocked','5Post HOLD');
    if($pre!==false||$url!=='https://api-omni.x5.ru/api/v3/orders'||($args['method']??null)!=='POST')return $no;
    if($ticket!==null){
        $permit=$ticket;$ticket=null;
        if(!llp_can_send($permit['id'])||($args['redirection']??null)!==0||($args['sslverify']??null)!==true
            ||($args['blocking']??null)!==true||($args['body']??null)!==$permit['body']
            ||($args['headers']['Authorization']??null)!==$permit['auth'])return $no;
        return false;
    }
    $claim=$GLOBALS['llp_request']??null;unset($GLOBALS['llp_request']);
    if(!$claim||!doing_action('wp_ajax_five_post_send_order')||!llp_can_send($claim[0]))return $no;
    [$id,$digest]=$claim;
    $auth=$args['headers']['Authorization']??null;
    if(!is_string($auth)||!preg_match('/\ABearer [a-zA-Z0-9._~+\/=\-]+\z/D',$auth))return $no;
    $state='UNKNOWN';$db=null;
    try{
        $load=static function()use($id,$digest){
            $c=lls1_a4_current_request();
            if(!llp_can_send($id)||$c['snapshot']['order_id']!==$id||!hash_equals($digest,llsd_fingerprint($c)))llsd_fail('ORDER_CHANGED');
            return $c;
        };
        $db=lls1_wp_db();$ledger=new Lls1ShipmentReservation($db,LLP_PREFIX);
        $saved=[];
        $send=static function($url,$wire)use(&$ticket,$id,$auth,&$saved){
            // A4 has committed both unique reservation keys. No network under the publication lock.
            llp_checkout_release();
            $sender=json_decode($wire['body'],true,64,JSON_THROW_ON_ERROR)['partnerOrders'][0]['senderOrderId'];
            $ticket=['id'=>$id,'body'=>$wire['body'],'auth'=>$auth];
            try{
                $response=wp_remote_request($url,['method'=>'POST','redirection'=>0,'timeout'=>20,'sslverify'=>true,
                    'blocking'=>true,'headers'=>['Authorization'=>$auth,'Content-Type'=>'application/json; charset=utf-8'],
                    'body'=>$wire['body'],'limit_response_size'=>1048577]);
                if($ticket!==null||!is_array($response))llsd_fail('SHIP_RESPONSE_UNKNOWN');
            }finally{$ticket=null;}
            $saved=llp_save_ids($id,$sender,$response);
            return $response;
        };
        $read=static function($orderId)use($id,&$saved){return $orderId===$id?$saved:[];};
        $result=lls1_a4_yk_dispatch($ledger,$url,$args,$load,$send,$read);
        $state=$result['state'];
    }catch(Throwable $e){$state='UNKNOWN';}
    finally{llp_checkout_release();if($db instanceof mysqli)$db->close();}
    llp_reply($state);
}
