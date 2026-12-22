<?php
/** Staging order confirmation and early dispatch boundary.
 * Real 5Post sends are independently denied until the exact vendor nonce and
 * outgoing payload contract are implemented and accepted. No live permissions.
 */
require_once __DIR__.'/single-scan-order-flags.php';
require_once __DIR__.'/single-scan-shipment-contract.php';
require_once __DIR__.'/single-scan-dispatch-inputs.php';
require_once __DIR__.'/single-scan-a4.php';
require_once __DIR__.'/single-scan-yookassa.php';
const LLS1_REVIEW_META='_lls1_pvz_confirmation';
const LLS1_FORM_META='_lls1_pvz_package';
function lls1_dispatch_decimal($v): string {
    if(!is_string($v)&&!is_int($v))llsd_fail('DISPATCH_DECIMAL');
    $v=(string)$v;
    if(!preg_match('/\A[0-9]{1,6}(?:\.[0-9]{1,3})?\z/D',$v))llsd_fail('DISPATCH_DECIMAL');
    $parts=explode('.',$v,2);$a=ltrim($parts[0],'0');$b=rtrim($parts[1]??'','0');
    $s=($a===''?'0':$a).($b!==''?'.'.$b:'');
    if($s==='0')llsd_fail('DISPATCH_DECIMAL');
    return $s;
}
function lls1_dispatch_form($form): array {
    if(!is_array($form))llsd_fail('DISPATCH_FORM');
    $id=$form['order_id']??null;
    if((!is_int($id)&&!is_string($id))||!preg_match('/\A[1-9][0-9]{0,11}\z/D',(string)$id))llsd_fail('DISPATCH_ORDER_ID');
    $out=['order_id'=>(int)$id];
    foreach(['package_weight','package_length','package_width','package_height'] as $k)$out[$k]=lls1_dispatch_decimal($form[$k]??null);
    foreach(['ptype','wh'] as $k){
        $v=$form[$k]??null;
        if((!is_int($v)&&!is_string($v))||!preg_match('/\A[A-Za-z0-9_-]{1,80}\z/D',(string)$v))llsd_fail('DISPATCH_FORM');
        $out[$k]=(string)$v;
    }
    return $out;
}
function lls1_dispatch_binding(array $snapshot,array $form,array $revision): array {
    $form=lls1_dispatch_form($form);
    if(($snapshot['order_id']??null)!==$form['order_id']||!lls1_hash($revision['generation']??null)
        ||!is_int($revision['review_cutoff']??null)||$revision['review_cutoff']<0
        ||!is_int($revision['failures']??null)||$revision['failures']<0
        ||!is_int($revision['verified_at']??null)||$revision['verified_at']<=0
        ||!lls1_hash($revision['source']??null)||!in_array($revision['mode']??null,['NORMAL','DEGRADED'],true))llsd_fail('DISPATCH_BINDING');
    return lls1_review_binding(['order_id'=>$form['order_id'],'uuid'=>$snapshot['uuid']??null,'zone'=>$snapshot['zone']??null,
        'conditions'=>llsd_fingerprint(['order'=>$snapshot,'package'=>$form]),
        'review_revision'=>llsd_fingerprint($revision)]);
}
function lls1_order_snapshot($order): array {
    if(!lls1_order_is_fivepost($order)||!lls1_order_unsent($order)||!is_int($order->get_id())||$order->get_id()<=0)llsd_fail('DISPATCH_ORDER');
    $uuid=llsd_uuid($order->get_meta('_fivepost_point_id'));$zone=$order->get_meta('_fivepost_point_zone');
    if(!is_string($zone)||!preg_match('/\A[0-9]{1,5}\z/D',$zone))llsd_fail('DISPATCH_ZONE');
    // Do not allow contradictory custom/native metadata.
    foreach(['_ll_fivepost_point_id'=>$uuid,'_ll_fivepost_point_zone'=>$zone] as $k=>$expected){
        $actual=$order->get_meta($k);if($actual!==''&&$actual!==$expected)llsd_fail('DISPATCH_POINT_MISMATCH');
    }
    $lines=[];
    foreach(['line_item','shipping','fee','coupon','tax'] as $type){
        foreach($order->get_items($type) as $key=>$item){
            // Include saved line values, including shipping details and taxes;
            // no customer data leaves WordPress; persist only the resulting hash.
            $data=$item->get_data();unset($data['meta_data']);
            $meta=[];
            foreach($item->get_meta_data() as $m)$meta[]=$m->get_data();
            $lines[$type.':'.$key]=['data'=>$data,'meta'=>$meta];
        }
    }
    $q=$order->get_meta('_ll_verified_delivery_quote');
    return ['order_id'=>$order->get_id(),'uuid'=>$uuid,'zone'=>$zone,
        'billing'=>$order->get_address('billing'),'shipping'=>$order->get_address('shipping'),
        'currency'=>$order->get_currency(),'total'=>(string)$order->get_total('edit'),
        'shipping_total'=>(string)$order->get_shipping_total('edit'),'total_tax'=>(string)$order->get_total_tax('edit'),
        'transaction'=>$order->get_transaction_id('edit'),'payment_method'=>$order->get_payment_method(),'status'=>$order->get_status(),
        'refund_total'=>(string)$order->get_total_refunded(),'items'=>$lines,'quote'=>$q];
}
function lls1_order_revision(): array {
    $context=lls1_checkout_context();
    if(!$context)llsd_fail('DISPATCH_UNSAFE');
    global $wpdb;
    $raw=$wpdb->get_var("SELECT option_value FROM wpstg0_options WHERE option_name='ll_delivery_sync_state_v2'");
    if($wpdb->last_error||!is_string($raw))llsd_fail('DISPATCH_STATE');
    $s=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    $p=lls1_policy($s,time());
    if(!$p['allow']||$p['generation']!==$context['generation']||$p['mode']!==$context['mode'])llsd_fail('DISPATCH_STATE');
    return ['generation'=>$context['generation'],'mode'=>$context['mode'],'source'=>$s['published']['source']??null,
        'verified_at'=>$s['published']['verified_at'],'review_cutoff'=>$s['review_cutoff']??0,'failures'=>$s['attempt']['failures']];
}
function lls1_order_can_manage(int $id): bool {
    return $id>0&&current_user_can('manage_woocommerce')&&current_user_can('edit_shop_order',$id);
}
function lls1_order_confirm_ajax(): void {
    if(!lls1_wp_scope()||($_SERVER['REQUEST_METHOD']??'')!=='POST'){
        wp_send_json_error(['code'=>'ACCESS_DENIED'],403);return;
    }
    try{
        $post=wp_unslash($_POST);
        $form=lls1_dispatch_form($post['package']??null);$id=$form['order_id'];
        if(!lls1_order_can_manage($id)||!check_ajax_referer('lls1_confirm_'.$id,'nonce',false)){
            wp_send_json_error(['code'=>'ACCESS_DENIED'],403);return;
        }
        $order=wc_get_order($id);
        $snapshot=lls1_order_snapshot($order);$revision=lls1_order_revision();
        $view=$post['view']??null;
        if(!lls1_hash($view)||!hash_equals(llsd_fingerprint(['order'=>$snapshot,'revision'=>$revision]),$view))llsd_fail('DISPATCH_VIEW_CHANGED');
        if(!lls1_order_review_status($order))llsd_fail('REVIEW_NOT_REQUIRED');
        $expected=lls1_dispatch_wp_expected($order,$snapshot,$form,[],false);
        $snapshot['expected_digest']=llsd_fingerprint($expected);
        $binding=lls1_dispatch_binding($snapshot,$form,$revision);
        $checks=[];foreach(['available','limits','tariff'] as $k)$checks[$k]=($post[$k]??null)==='yes';
        $confirm=lls1_review_confirmation($binding,get_current_user_id(),time(),$post['source']??null,$checks,true);
        $order->update_meta_data('_lls1_review_required','yes');
        $order->update_meta_data(LLS1_REVIEW_META,$confirm);
        $order->update_meta_data(LLS1_FORM_META,$form);
        $order->save_meta_data();
        // WC CRUD supports both HPOS and legacy; readback before acknowledging.
        $check=wc_get_order($id);
        if(!($check instanceof WC_Order)||$check->get_meta(LLS1_REVIEW_META)!==$confirm
            ||$check->get_meta(LLS1_FORM_META)!==$form)llsd_fail('REVIEW_READBACK');
        wp_send_json_success(['confirmed'=>true,'manager'=>$confirm['manager'],'confirmed_at'=>$confirm['confirmed_at']]);
    }catch(Throwable $e){wp_send_json_error(['code'=>lls1_net_code($e)],409);}
}
function lls1_order_confirmation_panel($order): void {
    if(!lls1_order_review_status($order)||!lls1_order_can_manage($order->get_id()))return;
    try{
        $s=lls1_order_snapshot($order);$r=lls1_order_revision();$id=$s['order_id'];
        $view=llsd_fingerprint(['order'=>$s,'revision'=>$r]);
        $saved=$order->get_meta(LLS1_FORM_META);$saved=is_array($saved)?$saved:[];
        $confirm=$order->get_meta(LLS1_REVIEW_META);
        if($saved){
            try{
                $checked=$s;$checked['expected_digest']=llsd_fingerprint(lls1_dispatch_wp_expected($order,$s,$saved,[],false));
                $gate=lls1_review_gate($r['mode'],true,lls1_dispatch_binding($checked,$saved,$r),$confirm,time(),true);
                if($gate['allow'])echo '<p style="color:#008a20">'.esc_html('ПВЗ подтверждён менеджером №'.$confirm['manager'].'; '.wp_date('d.m.Y H:i',$confirm['confirmed_at'])).'</p>';
            }catch(Throwable $ignored){}
        }
        $config=['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('lls1_confirm_'.$id),'view'=>$view,'id'=>$id];
        echo '<div id="lls1-order-confirm"><h4>Проверка ПВЗ перед отправкой</h4><p>UUID: '.esc_html($s['uuid']).'; зона: '.esc_html($s['zone']).'</p><p>Проверьте доступность, параметры груза и тариф в кабинете 5Post или у поддержки. Укажите параметры именно того отправления, которое собираетесь создать.</p>';
        foreach(['package_weight'=>'Вес, кг','package_length'=>'Длина, см','package_width'=>'Ширина, см','package_height'=>'Высота, см','ptype'=>'Код способа оплаты 5Post','wh'=>'Код склада 5Post'] as $k=>$label){
            echo '<p><label>'.esc_html($label).' <input type="text" data-lls1-field="'.esc_attr($k).'" value="'.esc_attr((string)($saved[$k]??'')).'"></label></p>';
        }
        echo '<p><label>Источник <select data-lls1-source><option value="partner_cabinet">Кабинет партнёра</option><option value="provider_support">Поддержка 5Post</option><option value="provider_api">Поддерживаемый API</option></select></label></p>';
        foreach(['available'=>'ПВЗ доступен','limits'=>'Вес и габариты допустимы','tariff'=>'Тариф и себестоимость проверены'] as $k=>$label)echo '<p><label><input type="checkbox" data-lls1-check="'.esc_attr($k).'"> '.esc_html($label).'</label></p>';
        echo '<button type="button" class="button button-primary" data-lls1-confirm>Подтвердить ПВЗ</button><p role="status" data-lls1-result></p></div>';
        echo '<script>(function(){const c='.wp_json_encode($config,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';';
        echo <<<'JS'
const root=document.getElementById("lls1-order-confirm");if(!root)return;
const button=root.querySelector("[data-lls1-confirm]"),out=root.querySelector("[data-lls1-result]");
button.onclick=async()=>{button.disabled=true;try{
 const body=new URLSearchParams({action:"lls1_confirm_order",nonce:c.nonce,view:c.view,"package[order_id]":String(c.id),source:root.querySelector("[data-lls1-source]").value});
 for(const input of root.querySelectorAll("[data-lls1-field]"))body.set("package["+input.dataset.lls1Field+"]",input.value.trim());
 for(const input of root.querySelectorAll("[data-lls1-check]"))body.set(input.dataset.lls1Check,input.checked?"yes":"no");
 const response=await fetch(c.ajax,{method:"POST",credentials:"same-origin",body});
 const data=await response.json();if(!response.ok||!data.success)throw Error(data.data?.code||"Ошибка проверки");
 out.textContent="Подтверждение сохранено. Для отображения статуса обновите страницу.";
}catch(e){out.textContent="Подтверждение не получено: "+e.message;}finally{button.disabled=false;}};
JS;
        echo '})();</script>';
    }catch(Throwable $e){echo '<p>'.esc_html('Подтверждение пока невозможно: '.lls1_net_code($e)).'</p>';}
}
/** Read-only decision against actual saved order + actual native form.
 * TEST keeps its unconditional transport hold. Only an admitted release
 * may connect the payment boundary to a live sender.
 */
function lls1_dispatch_context($order,$form): array {
    $snapshot=lls1_order_snapshot($order);$revision=lls1_order_revision();
    $normalized=lls1_dispatch_form($form);
    $expected=lls1_dispatch_wp_expected($order,$snapshot,$normalized,$form,true);
    $snapshot['expected_digest']=llsd_fingerprint($expected);
    $binding=lls1_dispatch_binding($snapshot,$normalized,$revision);
    // Compute stored-order guard result before consulting manager review.
    // A previous or unresolved transmission never qualifies.
    $db=lls1_wp_db();try{$reservation=(new Lls1ShipmentReservation($db,'wpstg0_'))->read($snapshot['order_id']);}finally{$db->close();}
    $guards=lls1_order_unsent($order)&&$reservation===null&&lls1_hash($snapshot['expected_digest']);
    $decision=lls1_review_gate($revision['mode'],lls1_order_review_status($order),$binding,$order->get_meta(LLS1_REVIEW_META),time(),$guards);
    return ['snapshot'=>$snapshot,'expected'=>$expected,'form'=>$normalized,'decision'=>$decision];
}
function lls1_dispatch_preflight($order,$form): array {
    return lls1_dispatch_context($order,$form)['decision'];
}
function lls1_a4_current_request(): array {
    $raw=wp_unslash($_POST['form']??[]);
    $form=lls1_dispatch_form($raw);
    if(!lls1_wp_scope()||($_SERVER['REQUEST_METHOD']??'')!=='POST'
        ||($_POST['action']??null)!=='five_post_send_order'||!lls1_order_can_manage($form['order_id'])
        ||!check_ajax_referer('fivepost_admin','lls1_fivepost_nonce',false))llsd_fail('ACCESS_DENIED');
    return lls1_dispatch_context(wc_get_order($form['order_id']),$raw);
}
function lls1_dispatch_early(): void {
    // All real staging sends remain forbidden even if preflight passes.
    // Do not fabricate a vendor nonce contract or a successful shipment.
    $code='STAGING_SEND_DISABLED';
    try{
        $result=lls1_a4_current_request()['decision'];
        if(!$result['allow'])$code=$result['reason'];
    }catch(Throwable $e){$code=lls1_net_code($e);}
    wp_send_json_error(['code'=>$code],403);
}
function lls1_dispatch_is_order_route($url): bool {
    if(!is_string($url))return false;
    $p=parse_url($url);if(!is_array($p))return false;
    $host=strtolower(rtrim((string)($p['host']??''),'.'));
    return in_array($host,['api-omni.x5.ru','api-preprod-omni.x5.ru'],true)
        &&in_array(strtolower(rtrim((string)($p['path']??''),'/')),['/api/v3/orders','/api/v1/createorder'],true);
}
function lls1_dispatch_http_hold($pre,$args,$url) {
    if(lls1_dispatch_is_order_route($url))return new WP_Error('lls1_staging_send_hold','Actual 5Post order transmission is not authorized on staging.');
    return $pre;
}
// 1.0.12 posts to the root admin URL even for a subdirectory install.
// Stop the delegated handler before jQuery sees the click. No nonce is
// ever attached to a production URL. Server-side 403 and HTTP hold remain.
function lls1_dispatch_test_stop(): void {
    if(!lls1_wp_scope())return;
    echo <<<'HTML'
<script>
document.addEventListener('click',function(e){
    if(!e.target.closest?.('#send-order'))return;
    e.preventDefault();
    e.stopImmediatePropagation();
    window.alert('TEST. Передача заказа в 5Post отключена.');
},true);
if(window.jQuery?.ajaxPrefilter)window.jQuery.ajaxPrefilter(function(options,original,xhr){
    const data=original.data;
    const actions=typeof data==='string'?new URLSearchParams(data).getAll('action'):[data?.action];
    const url=new URL(options.url,location.href);
    const root=url.origin===location.origin && url.pathname==='/wp-admin/admin-ajax.php';
    if(actions.includes('five_post_send_order') || (root && actions.some(a=>typeof a==='string' && a.startsWith('five_post_'))))
        xhr.abort('STAGING_SEND_DISABLED');
});
</script>
HTML;
}
/** Scope the nonce to same-origin native admin AJAX POSTs only.
 * Vendor 1.0.12 currently omits this nonce. jQuery serialization is a
 * candidate integration; actual native form transport is a QA gate.
 */
function lls1_dispatch_nonce_script(): void {
    if(!lls1_wp_scope()||!current_user_can('edit_shop_orders'))return;
    $cfg=['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('fivepost_admin')];
    echo '<script>(function($,c){if(!$||!$.ajaxPrefilter)return;$.ajaxPrefilter(function(options){try{'
        .'const u=new URL(options.url,location.href),a=new URL(c.url,location.href);'
        .'if(u.origin!==location.origin||u.origin!==a.origin||u.pathname!==a.pathname||String(options.type||options.method||"GET").toUpperCase()!=="POST"||typeof options.data!=="string")return;'
        .'const d=new URLSearchParams(options.data);if(d.getAll("action").length!==1||d.get("action")!=="five_post_send_order")return;'
        .'d.set("lls1_fivepost_nonce",c.nonce);options.data=d.toString();}catch(e){}});})(window.jQuery,'
        .wp_json_encode($cfg,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).');</script>';
}
function lls1_order_confirmation_register(): void {
    add_action('admin_footer','lls1_dispatch_nonce_script');
    add_action('admin_head','lls1_dispatch_test_stop');
    add_action('wp_ajax_lls1_confirm_order','lls1_order_confirm_ajax');
    add_action('woocommerce_admin_order_data_after_shipping_address','lls1_order_confirmation_panel',20);
    add_action('wp_ajax_five_post_send_order','lls1_dispatch_early',PHP_INT_MIN+1);
    add_filter('pre_http_request','lls1_dispatch_http_hold',PHP_INT_MAX,3);
}
