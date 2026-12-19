<?php
/** Independent narrow native 1.0.12 oracle. No SDK, WordPress or I/O.
 * Amounts are integer kopecks, converted to native JSON numbers last.
 * Caller must derive these inputs from saved order, approved form,
 * actual catalog/settings and locked PVZ row, never from outgoing JSON.
 */
require_once __DIR__.'/single-scan-shipment-contract.php';
function lls1_ship_sender_id(string $partner,string $number): string {
    if(!preg_match('/\A[0-9]{1,20}\z/D',$partner)||!preg_match('/\A[0-9]{1,40}\z/D',$number))llsd_fail('SHIP_NUMBER');
    return $partner.str_repeat('0',max(0,14-strlen($partner)-strlen($number))).$number;
}
function lls1_ship_minor($x): int {
    if(!is_string($x)&&!is_int($x))llsd_fail('SHIP_MONEY');
    if(!preg_match('/\A[0-9]{1,9}(?:\.[0-9]{1,2})?\z/D',(string)$x))llsd_fail('SHIP_MONEY');
    [$whole,$frac]=array_pad(explode('.',(string)$x,2),2,'');
    return (int)$whole*100+(int)str_pad($frac,2,'0');
}
function lls1_ship_json_money(int $minor) {
    if($minor<0)llsd_fail('SHIP_MONEY');
    return $minor%100===0?intdiv($minor,100):$minor/100;
}
function lls1_ship_expected(array $order,array $form,array $config,array $point): array {
    $id=$order['order_id']??null;
    if(!is_int($id)||$id<1||$id!==($form['order_id']??null)||($order['currency']??null)!=='RUB'
        ||($order['paid']??null)!==true||($form['ptype']??null)!=='0'
        ||!in_array($order['status']??null,['processing','completed'],true)
        ||($order['refunded_minor']??null)!==0||($order['fees_minor']??null)!==0
        ||($order['shipping_count']??null)!==1)llsd_fail('SHIP_PAYMENT_SCOPE');
    $uuid=llsd_uuid($order['uuid']??null);
    if(($point['id']??null)!==$uuid||($point['is_active']??null)!==1||($point['ext_status']??null)!=='ACTIVE'
        ||($point['excluded']??null)!==false||($point['zone_ok']??null)!==true)llsd_fail('SHIP_POINT_UNAVAILABLE');
    $units=[];
    foreach(['weight'=>['package_weight',6,'max_weight'],'length'=>['package_length',1,'max_cell_length'],
        'width'=>['package_width',1,'max_cell_width'],'height'=>['package_height',1,'max_cell_height']] as $k=>[$f,$places,$lim]){
        $units[$k]=lls1_ship_units($form[$f]??'', $places);
        if(!is_int($point[$lim]??null)||$point[$lim]<1||$units[$k]>$point[$lim])llsd_fail('SHIP_PACKAGE_LIMIT');
    }
    if(($config['warehouse_code']??null)!==($form['wh']??null))llsd_fail('SHIP_WAREHOUSE');
    $warehouse=llsd_uuid($config['warehouse_uuid']??null);
    foreach(['brand','first_name','last_name','phone','email'] as $k){
        $v=$k==='brand'?($config[$k]??null):($order[$k]??null);
        if(!lls1_ship_nonempty($v))llsd_fail('SHIP_RECIPIENT');
    }
    if(!preg_match('/\A\+79[0-9]{9}\z/D',$order['phone'])||!filter_var($order['email'],FILTER_VALIDATE_EMAIL))llsd_fail('SHIP_RECIPIENT');
    foreach(['first_name','last_name','phone','email'] as $k)
        if(($form[$k]??null)!==$order[$k])llsd_fail('SHIP_RECIPIENT_CHANGED');
    $sender=lls1_ship_sender_id($config['partner'],$order['number']);
    if(!in_array($config['unclaimed']??null,['mode1','mode2'],true))llsd_fail('SHIP_RETURN');
    $products=[];$catalog=0;$saved=0;
    if(!llsd_list($order['products']??null)||!$order['products'])llsd_fail('SHIP_PRODUCTS');
    foreach($order['products'] as $p){
        if(!is_int($p['quantity']??null)||$p['quantity']<1||$p['quantity']>10000
            ||!lls1_ship_nonempty($p['name']??null)||!lls1_ship_nonempty($p['sku']??null)
            ||!is_int($p['vat']??null)||!in_array($p['vat'],[-1,0,10,20],true)
            ||!is_int($p['catalog_minor']??null)||$p['catalog_minor']<0
            ||!is_int($p['saved_minor']??null)||$p['saved_minor']<0)llsd_fail('SHIP_PRODUCT');
        $cost=$p['catalog_minor']*$p['quantity'];
        // Native cargo uses current catalog price. Refuse mismatched saved
        // gross line totals; no automatic price or discount adjustment.
        if($cost!==$p['saved_minor'])llsd_fail('SHIP_SAVED_PRICE_MISMATCH');
        $catalog+=$cost;$saved+=$p['saved_minor'];
        $products[]=['name'=>$p['name'],'value'=>$p['quantity'],'price'=>lls1_ship_json_money($p['catalog_minor']),
            'currency'=>'RUB','vat'=>$p['vat'],'vendorCode'=>$p['sku']];
    }
    $delivery=$order['delivery_minor']??null;$total=$order['total_minor']??null;
    if(!is_int($delivery)||!in_array($delivery,[0,25000],true)||!is_int($total)||$total<=0
        ||$total!==$saved+$delivery||($order['verified_delivery_minor']??null)!==$delivery
        ||($order['delivery_tax_minor']??null)!==0)llsd_fail('SHIP_TOTAL_MISMATCH');
    $goods=lls1_ship_json_money($catalog);
    return ['partnerOrders'=>[[
        'senderOrderId'=>$sender,'clientOrderId'=>$sender,'brandName'=>$config['brand'],
        'clientName'=>$order['first_name'].' '.$order['last_name'],'clientPhone'=>$order['phone'],'clientEmail'=>$order['email'],
        'senderLocation'=>$warehouse,'receiverLocation'=>$uuid,'undeliverableOption'=>$config['unclaimed']==='mode2'?'UTILIZATION':'RETURN',
        'cargoes'=>[array_merge(['senderCargoId'=>$sender],$units,['price'=>$goods,'currency'=>'RUB','productValues'=>$products])],
        'cost'=>['deliveryCost'=>lls1_ship_json_money($delivery),'deliveryCostCurrency'=>'RUB',
            'prepaymentSum'=>lls1_ship_json_money($total),'paymentValue'=>0,'paymentCurrency'=>'RUB',
            'paymentType'=>'PREPAYMENT','price'=>$goods,'priceCurrency'=>'RUB']
    ]]];
}
