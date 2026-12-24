// Classic WC dispatches this after its nonce and cart checks, BEFORE it
// writes chosen_shipping_methods. Do not feed an empty rate list to WC on
// contention. A retry never grants a quote, a generation or a payment.
function llp_review_epoch(): string {
    if(($_GET['wc-ajax']??null)!=='update_order_review'||!isset($_POST['post_data'])
        ||!is_string($_POST['post_data'])||!function_exists('llra_request'))return '';
    $form=llra_request();
    $method=['fivepost_shipping_method:pickup'];
    $epoch=$form['llra_review_epoch']??'';
    if(($form['llra_retry_capable']??null)!=='1'||!is_string($epoch)
        ||!preg_match('/\A[a-z0-9-]{1,64}\z/D',$epoch)
        ||array_values((array)($form['shipping_method']??[]))!==$method
        ||(isset($_POST['shipping_method'])&&array_values((array)$_POST['shipping_method'])!==$method))return '';
    return $epoch;
}
function llp_review_lock(mysqli $db): void {
    $lock=lls1_wp_publication_lock();
    if(llp_review_epoch()===''){
        if(($_GET['wc-ajax']??'')!=='update_order_review'
            ||array_values((array)(llra_request()['shipping_method']??[]))!==['fivepost_shipping_method:pickup']){
            lls1_wp_get_lock($db,$lock);
            return;
        }
        // Unmodified RC3 pages still have the original contract.
        $r=$db->execute_query('SELECT GET_LOCK(?,3)',[$lock]);
        if(!$r||(string)$r->fetch_row()[0]!=='1')llsd_fail('DIRECTORY_BUSY');
        return;
    }
    $r=$db->execute_query('SELECT GET_LOCK(?,0)',[$lock]);
    $value=$r?($r->fetch_row()[0]??null):null;
    // SQL NULL, exceptions and unexpected values are NOT contention.
    if((string)$value==='0'){
        $GLOBALS['llp_review_contended']=true;
        llsd_fail('DIRECTORY_BUSY');
    }
    if((string)$value!=='1')llsd_fail('CHECKOUT_PUBLICATION_LOCK');
}
function llp_review_reserve(): void {
    $epoch=llp_review_epoch();
    if($epoch===''||!llp_enabled('sales')||!llra_active()||defined('LLSD_ROLLBACK_HOLD'))return;
    // Use the very same connection. No second acquisition, no cached proof.
    lls1_checkout_context(false,true);
    if(!empty($GLOBALS['llp_review_contended'])&&llp_enabled('sales')&&llra_active()&&lls1_wp_scope()){
        wp_send_json(['llra_retry'=>$epoch,'fragments'=>(object)[],'messages'=>'','has_errors'=>false]);
    }
}
add_action('woocommerce_checkout_update_order_review','llp_review_reserve',PHP_INT_MAX,0);
