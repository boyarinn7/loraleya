<?php
/** Checkout boundary: installed only as part of the complete staging package.
 * No global writer mutex during API downloads; only short publication exclusion.
 * No credentials, real order actions or network requests on include.
 */
require_once __DIR__.'/single-scan-wordpress.php';
require_once __DIR__.'/single-scan-order-review.php';

function lls1_checkout_model($policy,int $now): ?array {
    if(!is_array($policy)||($policy['allow']??null)!==true||!in_array($policy['mode']??null,['NORMAL','DEGRADED'],true)
        ||!lls1_hash($policy['generation']??null)||$now<=0)return null;
    // Stable bucket permits identical revalidation; lifetime never >30 min.
    return ['generation'=>$policy['generation'],'mode'=>$policy['mode'],'deadline'=>(intdiv($now,1800)+1)*1800];
}
function lls1_checkout_context(): ?array {
    // Dedicated non-reconnecting lock connection is retained until request
    // shutdown, including the WC order save after create_order validation.
    static $db=null,$failed=false,$proved=null;
    if($failed||!lls1_wp_scope()||defined('LLSD_ROLLBACK_HOLD'))return null;
    try{
        if($db===null){
            $db=lls1_wp_db();lls1_wp_get_lock($db,lls1_wp_publication_lock());
            register_shutdown_function(static function()use($db){
                try{$db->rollback();}catch(Throwable $e){}
                lls1_wp_release($db,lls1_wp_publication_lock());try{$db->close();}catch(Throwable $e){}
            });
        }
        $r=$db->execute_query('SELECT IS_USED_LOCK(?)=CONNECTION_ID()',[lls1_wp_publication_lock()]);
        if(!$r||(string)$r->fetch_row()[0]!=='1')llsd_fail('CHECKOUT_PUBLICATION_LOCK');
        // Raw state, never stale object cache. Source/version/guard checked.
        $settings=lls1_wp_settings();lls1_wp_old_stopped($db);
        // Read current attempt policy on the independent WP connection so
        // page failure/DEGRADED is not hidden by the long live-row snapshot.
        // Publication itself is excluded by the dedicated mutex.
        global $wpdb;
        $raw=$wpdb->get_var("SELECT option_value FROM wpstg0_options WHERE option_name='ll_delivery_sync_state_v2'");
        if($wpdb->last_error||!is_string($raw))llsd_fail('LIVE_PROOF_REQUIRED');
        $s=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        $policy=lls1_wp_policy_for_source($s,time(),$settings['binding']);
        if(!$policy['allow'])return null;
        $p=$s['published'];$identity=llsd_fingerprint($p);
        if($proved===null){
            $db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            if(!$db->begin_transaction())llsd_fail('LIVE_PROOF_TRANSACTION');
            (new Lls1AtomicPublisher($db,'wpstg0_',lls1_wp_publication_lock(),lls1_vendor_columns()))->lockLiveProof($p,'lls1_vendor_projection');
            $proved=$identity;
        }elseif(!hash_equals($proved,$identity))llsd_fail('LIVE_PROOF_CHANGED');
        return lls1_checkout_model($policy,time());
    }catch(Throwable $e){$failed=true;if($db instanceof mysqli){try{$db->rollback();}catch(Throwable $ignored){}}return null;}
}
function lls1_checkout_packages($packages) {
    $context=lls1_checkout_context();
    foreach($packages as &$package)$package['lls1_context']=$context?:'UNSAFE';
    unset($package);return $packages;
}
function lls1_checkout_package_context($package): ?array {
    $current=lls1_checkout_context();
    return $current!==null&&($package['lls1_context']??null)===$current?$current:null;
}
function lls1_checkout_rates($rates,$package) {
    $context=lls1_checkout_package_context($package);
    foreach($rates as $rate){
        if(!($rate instanceof WC_Shipping_Rate)||$rate->get_method_id()!=='fivepost_shipping_method')continue;
        $q=$rate->get_meta_data()['_llra_confirmed']??null;
        if($context&&is_array($q)&&($q['lls1_context']??null)===$context){
            $rate->add_meta_data('_llsd_generation',$context['generation']);
        }else{
            // Preserve pending map and alternate carriers, never authorize zero.
            $rate->set_cost(0);$rate->set_taxes([]);
            $rate->add_meta_data('_lldfix_quote',false);$rate->add_meta_data('_llra_confirmed',false);
            $rate->add_meta_data('_llsd_generation',false);
        }
    }
    return $rates;
}
function lls1_checkout_generation_ok($data): bool {
    $context=lls1_checkout_context();
    if(!$context||!function_exists('WC')||!WC()||!WC()->session||!WC()->shipping())return false;
    $chosen=array_values((array)WC()->session->get('chosen_shipping_methods',[]));
    $packs=WC()->shipping()->get_packages();
    if($chosen!==['fivepost_shipping_method:pickup']||count($packs)!==1)return false;
    $p=reset($packs);$r=$p['rates'][$chosen[0]]??null;
    if(($p['lls1_context']??null)!==$context||!($r instanceof WC_Shipping_Rate))return false;
    $m=$r->get_meta_data();
    return ($m['_llsd_generation']??null)===$context['generation']
        &&($m['_llra_confirmed']['lls1_context']??null)===$context;
}
function lls1_checkout_order_flag($order): bool {
    if(!($order instanceof WC_Order)||!($context=lls1_checkout_context()))return false;
    $q=$order->get_meta('_ll_verified_delivery_quote');
    if(!is_array($q)||($q['lls1_context']??null)!==$context)return false;
    $order->update_meta_data('_lls1_order_generation',$context['generation']);
    if($context['mode']==='DEGRADED'){
        $order->update_meta_data('_lls1_review_required','yes');
        $order->update_meta_data('_lls1_review_notice_at',time());
    }
    return true;
}
function lls1_checkout_customer_warning(): void {
    $context=lls1_checkout_context();
    if($context&&$context['mode']==='DEGRADED'){
        echo '<p class="woocommerce-info" role="status">'.esc_html('Для доставки 5Post доступность выбранного пункта выдачи будет подтверждена менеджером перед отправкой заказа.').'</p>';
    }
}
function lls1_checkout_register(): void {
    add_filter('woocommerce_cart_shipping_packages','lls1_checkout_packages',98);
    add_filter('woocommerce_package_rates','lls1_checkout_rates',122,2);
    add_action('woocommerce_review_order_before_submit','lls1_checkout_customer_warning',10);
}
