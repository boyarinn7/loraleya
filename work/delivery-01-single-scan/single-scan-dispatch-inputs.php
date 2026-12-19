<?php
/** Read-only WP extraction for a protected shipment diagnostic.
 * Never calls native sender, writes order metadata or grants transport.
 * Actual staging sender remains unconditionally denied.
 */
require_once __DIR__.'/single-scan-shipment-expected.php';
require_once __DIR__.'/single-scan-shipment-reservation.php';
function lls1_dispatch_money_value($v): int {
    // The verified delivery quote stores whole or two-decimal floats. WC
    // order/product amounts must still be exact decimal strings or integers.
    if(is_float($v)){
        if(!is_finite($v)||$v<0||round($v,2)!==$v)llsd_fail('SHIP_MONEY');
        $v=number_format($v,2,'.','');
    }
    return lls1_ship_minor($v);
}
function lls1_dispatch_uint($v): int {
    if(is_int($v)&&$v>=0)return $v;
    if(!is_string($v)||!preg_match('/\A[0-9]{1,9}\z/D',$v))llsd_fail('SHIP_INTEGER');
    return (int)$v;
}
function lls1_dispatch_contacts($order): array {
    $out=[];
    foreach(['first_name','last_name','phone','email'] as $k){
        $m='get_billing_'.$k;$v=$order->$m('edit');
        if(!is_string($v)||trim($v)!==$v||!lls1_ship_nonempty($v))llsd_fail('SHIP_RECIPIENT');
        $out[$k]=$v;
    }
    return $out;
}
/** Use saved order values and current catalog exactly as vendor handler.
 * Payment evidence is intentionally conservative and not a production
 * payment-policy approval. No arbitrary client-provided "paid" boolean.
 */
function lls1_dispatch_order_values($order,array $snapshot): array {
    if(!($order instanceof WC_Order)||$order->get_id()!==($snapshot['order_id']??null))llsd_fail('SHIP_ORDER');
    $ship=array_values($order->get_items('shipping'));
    if(count($ship)!==1||$ship[0]->get_method_id()!=='fivepost_shipping_method'
        ||$order->get_meta('_ll_delivery_service')!=='fivepost'
        ||$order->get_meta('_ll_delivery_rate_id')!=='fivepost_shipping_method:pickup'
        ||$order->get_meta('_ll_fivepost_point_id')!==$snapshot['uuid']
        ||(string)$order->get_meta('_ll_fivepost_point_zone')!==$snapshot['zone'])llsd_fail('SHIP_SAVED_GUARD');
    $q=$snapshot['quote']??null;
    if(!is_array($q)||($q['id']??null)!==$snapshot['uuid']||($q['zone']??null)!==$snapshot['zone']
        ||!lls1_hash($q['lls1_context']['generation']??null)
        ||$q['lls1_context']['generation']!==$order->get_meta('_lls1_order_generation')
        ||!lls1_hash($q['basket']??null)||!is_numeric($q['carrier']??null)||(float)$q['carrier']<=0)llsd_fail('SHIP_SAVED_GUARD');
    $shipping=lls1_dispatch_money_value($ship[0]->get_total('edit'));
    $tax=lls1_dispatch_money_value($ship[0]->get_total_tax('edit'));
    if($shipping!==lls1_dispatch_money_value($order->get_shipping_total('edit'))
        ||$tax!==lls1_dispatch_money_value($order->get_shipping_tax('edit')))llsd_fail('SHIP_TOTAL_MISMATCH');
    // Any fee item is outside the first scoped native representation.
    if($order->get_items('fee'))llsd_fail('SHIP_PAYMENT_SCOPE');
    $products=[];
    foreach($order->get_items('line_item') as $item){
        $p=$item->get_product();if(!$p||!is_callable([$p,'get_price']))llsd_fail('SHIP_PRODUCT');
        $rates=WC_Tax::get_base_tax_rates($p->get_tax_class());$vat=-1;
        foreach($rates as $rate)if(in_array($rate['rate']??null,[0,10,20])){$vat=(int)$rate['rate'];break;}
        $products[]=['quantity'=>lls1_dispatch_uint($item->get_quantity()),'name'=>$p->get_name(),'sku'=>$p->get_sku(),'vat'=>$vat,
            'catalog_minor'=>lls1_ship_minor($p->get_price()),
            'saved_minor'=>lls1_dispatch_money_value($item->get_total('edit'))+lls1_dispatch_money_value($item->get_total_tax('edit'))];
    }
    $method=$order->get_payment_method('edit');$transaction=$order->get_transaction_id('edit');
    $paid=$order->is_paid()&&$order->get_date_paid('edit')!==null&&is_string($transaction)&&trim($transaction)!==''
        &&is_string($method)&&$method!==''&&!in_array($method,['cod','bacs','cheque'],true);
    return array_merge(lls1_dispatch_contacts($order),['order_id'=>$order->get_id(),'number'=>(string)$order->get_order_number(),
        'currency'=>$order->get_currency(),'paid'=>$paid,'status'=>$order->get_status(),
        'refunded_minor'=>lls1_dispatch_money_value($order->get_total_refunded()),'fees_minor'=>0,
        'shipping_count'=>count($ship),'uuid'=>$snapshot['uuid'],'products'=>$products,'delivery_minor'=>$shipping,
        'verified_delivery_minor'=>lls1_dispatch_money_value($q['customer']??null),'delivery_tax_minor'=>$tax,
        'total_minor'=>lls1_dispatch_money_value($order->get_total('edit'))]);
}
function lls1_pvz_is_excluded(string $uuid): bool {
    llsd_uuid($uuid);global $wpdb;
    // Local, explicit UUID exclusions never mutate the published directory.
    // No browser writer in this review candidate. The controlled admin
    // maintenance procedure is a separate QA/GA decision.
    $raw=$wpdb->get_var("SELECT option_value FROM wpstg0_options WHERE option_name='lls1_excluded_pvz_v2'");
    if($wpdb->last_error)llsd_fail('SHIP_EXCLUSION_READ');
    if($raw===null)return false;
    $ids=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!llsd_list($ids)||count($ids)>10000)llsd_fail('SHIP_EXCLUSION_STATE');
    foreach($ids as $id)if(llsd_uuid($id)!==$id)llsd_fail('SHIP_EXCLUSION_STATE');
    return in_array($uuid,$ids,true);
}
function lls1_dispatch_wp_point($order,array $snapshot): array {
    global $wpdb;$uuid=$snapshot['uuid'];$zone=$snapshot['zone'];$q=$snapshot['quote'];
    if(!is_callable('llra_match_address')||!is_callable('llr2loc_point')||!is_callable('lldfix_region_free')
        ||!llra_match_address($q['tuple']??null,$order->get_billing_city(),$order->get_billing_state()))llsd_fail('SHIP_LOCALITY');
    $local=llr2loc_point($uuid,$q['tuple']??null);
    if(!$local||$order->get_billing_address_1()!==$local['full_address'])llsd_fail('SHIP_LOCALITY');
    $rows=$wpdb->get_results($wpdb->prepare("SELECT id,address_region,address_region_type,is_active,ext_status,max_weight,max_cell_length,max_cell_width,max_cell_height,rates FROM wpstg0_fivepost_pickup_points WHERE id=%s LIMIT 2",$uuid),ARRAY_A);
    if($wpdb->last_error||!is_array($rows)||count($rows)!==1)llsd_fail('SHIP_POINT_UNAVAILABLE');
    $row=$rows[0];$rates=json_decode($row['rates'],true,32,JSON_THROW_ON_ERROR);$matches=0;
    if(!llsd_list($rates))llsd_fail('SHIP_TARIFF');
    foreach($rates as $r)if((string)($r['zone']??'')===$zone&&($r['rateType']??null)==='HUB Moscow'
        &&($r['rateCurrency']??null)==='RUB'&&(float)($r['vat']??0)===22.0
        &&(float)($r['rateValueWithVat']??0)>0&&(float)($r['rateExtraValueWithVat']??0)>0)++$matches;
    $configured=lldfix_region_free((object)$row)?0:25000;
    if($configured!==lls1_dispatch_money_value($q['customer']??null))llsd_fail('SHIP_TOTAL_MISMATCH');
    $out=['id'=>$row['id'],'is_active'=>lls1_dispatch_uint($row['is_active']),'ext_status'=>$row['ext_status'],
        'excluded'=>lls1_pvz_is_excluded($uuid),'zone_ok'=>$matches===1];
    foreach(['max_weight','max_cell_length','max_cell_width','max_cell_height'] as $k)$out[$k]=lls1_dispatch_uint($row[$k]);
    return $out;
}
function lls1_dispatch_wp_config(array $form): array {
    global $wpdb;
    if(!preg_match('/\A[1-9][0-9]{0,8}\z/D',$form['wh']))llsd_fail('SHIP_WAREHOUSE');
    $ship=new Fivepost_Shipping_Method();
    $rows=$wpdb->get_results($wpdb->prepare("SELECT partner_location_id FROM wpstg0_fivepost_warehouses WHERE warehouse_id=%d LIMIT 2",(int)$form['wh']),ARRAY_A);
    if($wpdb->last_error||!is_array($rows)||count($rows)!==1)llsd_fail('SHIP_WAREHOUSE');
    return ['warehouse_code'=>$form['wh'],'warehouse_uuid'=>$rows[0]['partner_location_id'],
        'partner'=>(string)$ship->get_option('partner_number'),'brand'=>$ship->get_option('sender_brand'),
        'unclaimed'=>$ship->get_option('unclaimed_orders')];
}
/** Common extraction used by both confirmation and actual native preflight.
 * Caller has obtained current directory proof; no raw request can supply
 * expected money, products, warehouse UUID or PVZ eligibility.
 */
function lls1_dispatch_wp_expected($order,array $snapshot,array $form,array $raw,bool $native): array {
    if(!lls1_wp_scope()||!is_callable('llodg_before_save')||!is_callable('ll_delivery_r2_verify_checkout')
        ||has_action('woocommerce_checkout_create_order','llodg_before_save')!==PHP_INT_MAX
        ||has_filter('woocommerce_package_rates','llra_rates')!==121
        ||!is_callable('llra_active')||!llra_active())llsd_fail('SHIP_EXISTING_GUARD');
    $values=lls1_dispatch_order_values($order,$snapshot);
    foreach(['first_name','last_name','phone','email'] as $k)$form[$k]=$native?($raw[$k]??null):$values[$k];
    return lls1_ship_expected($values,$form,lls1_dispatch_wp_config($form),lls1_dispatch_wp_point($order,$snapshot));
}
/** The same final-wire comparison is callable from an offline mock of the
 * HTTP hook. On a real site no result can lift STAGING_SEND_DISABLED.
 */
function lls1_dispatch_wire_check(string $url,array $args,array $snapshot,array $form,array $expected): string {
    if(!in_array($url,['https://api-omni.x5.ru/api/v3/orders','https://api-preprod-omni.x5.ru/api/v3/orders'],true)
        ||($args['method']??null)!=='POST')llsd_fail('SHIP_WIRE_ROUTE');
    return lls1_ship_payload($args['body']??null,$snapshot,$form,$expected);
}
