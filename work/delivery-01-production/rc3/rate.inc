// WC_Shipping_Rate::add_meta_data() applies wc_clean recursively. Restore
// only the numeric fields we wrote. Never coerce identifiers, zone or hashes.
function llra_stored_quote($q) {
    if(!is_array($q)||!is_array($q['lls1_context']??null))return null;
    foreach(['expires','deadline'] as $key){
        $v=$q[$key]??null;
        if(is_string($v)&&(string)(int)$v===$v)$v=(int)$v;
        if(!is_int($v)||$v<=0)return null;
        $q[$key]=$v;
    }
    $d=$q['lls1_context']['deadline']??null;
    if($d!==$q['deadline']&&$d!==(string)$q['deadline'])return null;
    $q['lls1_context']['deadline']=$q['deadline'];
    foreach(['customer','carrier'] as $key){
        $v=$q[$key]??null;
        if(is_string($v)&&preg_match('/\A(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?\z/D',$v))$v=(float)$v;
        if(!is_float($v)||!is_finite($v)||$v<0)return null;
        $q[$key]=$v;
    }
    return $q;
}
// Classic checkout may recalculate the default after a change of rate keys.
// Retain an explicit current selection only while this rate is still available.
function llra_keep_selection($default,$rates,$chosen) {
    $id='fivepost_shipping_method:pickup';
    if($chosen!==$id||($_GET['wc-ajax']??'')!=='update_order_review'
        ||!isset($rates[$id])||!($rates[$id] instanceof WC_Shipping_Rate)
        ||$rates[$id]->get_method_id()!=='fivepost_shipping_method'||!llp_enabled('sales'))return $default;
    $form=llra_request();
    if(array_values((array)($form['shipping_method']??[]))!==[$id]
        ||(isset($_POST['shipping_method'])&&array_values((array)$_POST['shipping_method'])!==[$id]))return $default;
    return lls1_checkout_context()?$id:$default;
}
add_filter('woocommerce_shipping_chosen_method','llra_keep_selection',120,3);
