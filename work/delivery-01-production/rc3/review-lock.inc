// Only a classic recalculation explicitly requesting 5Post may wait briefly
// for a concurrent review. Never continue on timeout or use a cached proof.
function llp_review_lock(mysqli $db): void {
    $lock=lls1_wp_publication_lock();
    if(($_GET['wc-ajax']??'')!=='update_order_review'
        ||array_values((array)(llra_request()['shipping_method']??[]))!==['fivepost_shipping_method:pickup']){
        lls1_wp_get_lock($db,$lock);
        return;
    }
    $r=$db->execute_query('SELECT GET_LOCK(?,3)',[$lock]);
    if(!$r||(string)$r->fetch_row()[0]!=='1')llsd_fail('DIRECTORY_BUSY');
}
