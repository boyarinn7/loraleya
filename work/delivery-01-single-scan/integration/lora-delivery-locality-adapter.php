<?php
/** Plugin Name: LoraLeya locality core (SB-D04 freshness delta, staging only) */
defined('ABSPATH') || exit;
if (rtrim(home_url('/'), '/') !== 'https://loraleya.ru/test'
    || rtrim(site_url('/'), '/') !== 'https://loraleya.ru/test'
    || substr(rtrim(str_replace('\\','/',ABSPATH),'/'),-5) !== '/test'
    || $GLOBALS['wpdb']->base_prefix !== 'wpstg0_') return;

// Read-only boundary to the vendor directory. No interception of vendor SQL.
function llr2loc_fields() {
    return ['address_city','address_city_type','address_region','address_region_type','locality_fias_code'];
}
function llr2loc_normal($s) {
    if (!is_string($s) || !preg_match('//u',$s)) return '';
    $s=trim(preg_replace('/\s+/u',' ',$s));
    // Explicit Russian case conversion fallback for runtimes without mbstring.
    $s=function_exists('mb_strtolower') ? mb_strtolower($s,'UTF-8') : strtr(strtolower($s),array_combine(
        preg_split('//u','АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ',-1,PREG_SPLIT_NO_EMPTY),
        preg_split('//u','абвгдеёжзийклмнопрстуфхцчшщъыьэюя',-1,PREG_SPLIT_NO_EMPTY)));
    return str_replace('ё','е',$s);
}
function llr2loc_identity($row) {
    if (!is_array($row)) return null;
    $out=[];
    foreach (llr2loc_fields() as $field) {
        if (!array_key_exists($field,$row)) return null;
        $v=$row[$field]??'';
        if (!is_string($v)||strlen($v)>1024||!preg_match('//u',$v)) return null;
        $out[$field]=$v;
    }
    return llr2loc_normal($out['address_city'])!=='' && llr2loc_normal($out['address_region'])!=='' ? $out : null;
}
function llr2loc_display_city($row) {
    $city=trim($row['address_city']); $type=trim($row['address_city_type']);
    if ($type!=='') {
        // Strip a matching terminal type only; never replace interior text.
        $city=preg_replace('/\s+'.preg_quote($type,'/').'$/iu','',$city,1);
    }
    return $city;
}
function llr2loc_same($a,$b) {
    $a=llr2loc_identity($a);$b=llr2loc_identity($b);
    return $a!==null && $b!==null && $a===$b;
}
function llr2loc_resolve($rows,$input,$truncated=false) {
    $wanted=llr2loc_normal($input);$matches=[];
    foreach ($rows as $row) {
        $a=llr2loc_identity($row);
        if (!$a) continue;
        if ($wanted!==llr2loc_normal(llr2loc_display_city($a)) && $wanted!==llr2loc_normal($a['address_city'])) continue;
        if (!in_array($a,$matches,true)) $matches[]=$a;
    }
    if ($truncated) return ['status'=>'REFINE','matches'=>$matches];
    if (!$matches) return ['status'=>'NOT_FOUND','matches'=>[]];
    return ['status'=>count($matches)===1?'UNIQUE':'AMBIGUOUS','matches'=>$matches];
}
function llr2loc_lookup($input) {
    global $wpdb;
    $q=llr2loc_normal($input);
    if (strlen($q)<2||strlen($q)>200) return ['status'=>'REFINE','matches'=>[]];
    $fields=implode(',',array_map(static function($f){return "BINARY COALESCE(`$f`,'') AS `$f`";},llr2loc_fields()));
    $sql=$wpdb->prepare("SELECT DISTINCT $fields FROM `{$wpdb->base_prefix}fivepost_pickup_points` WHERE is_active=1 AND ext_status='ACTIVE' AND REPLACE(LOWER(address_city),'ё','е') LIKE %s ORDER BY address_city,address_region,address_city_type,address_region_type,locality_fias_code LIMIT 151",$wpdb->esc_like($q).'%');
    $rows=$wpdb->get_results($sql,ARRAY_A);
    if ($wpdb->last_error || !is_array($rows)) return ['status'=>'ERROR','matches'=>[]];
    $truncated=count($rows)>150;
    $rows=array_slice($rows,0,150);
    $result=llr2loc_resolve($rows,$input,$truncated);
    // The UI can offer prefix candidates, but only exact untruncated matches auto-resolve.
    $result['suggestions']=array_values(array_filter(array_map('llr2loc_identity',$rows)));
    return $result;
}
function llr2loc_point($uuid,$expected) {
    global $wpdb;
    if (!is_string($uuid)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$uuid)||!llr2loc_identity($expected)) return null;
    $fields=implode(',',llr2loc_fields());
    $rows=$wpdb->get_results($wpdb->prepare("SELECT $fields,id,is_active,ext_status,date_sync,full_address FROM `{$wpdb->base_prefix}fivepost_pickup_points` WHERE id=%s AND is_active=1 AND ext_status='ACTIVE' LIMIT 2",strtolower($uuid)),ARRAY_A);
    if ($wpdb->last_error||!is_array($rows)||count($rows)!==1) return null;
    return llr2loc_same($rows[0],$expected)?$rows[0]:null;
}

// The existing R3 calculator and Interface R1 remain untouched. Augment only
// their fivepost rate, after R3, and keep the independent guard in its own file.
function llra_token($a) {
    $j=wp_json_encode(llr2loc_identity($a));
    return base64_encode($j).'.'.wp_hash('ll-locality-v1|'.$j);
}
function llra_unpack($token) {
    if (!is_string($token)||strlen($token)>4096||substr_count($token,'.')!==1) return null;
    [$encoded,$sig]=explode('.',$token,2);
    $j=base64_decode($encoded,true);
    if ($j===false||!hash_equals(wp_hash('ll-locality-v1|'.$j),$sig)) return null;
    return llr2loc_identity(json_decode($j,true));
}
function llra_request() {
    // Use the serialized checkout form for review requests, and direct POST
    // fields for final checkout. Never mix values from the two sources.
    if (isset($_POST['post_data'])&&is_string($_POST['post_data'])) {
        $data=[]; parse_str(wp_unslash($_POST['post_data']),$data); return $data;
    }
    return wp_unslash($_POST);
}
function llra_match_address($a,$city,$state) {
    return llr2loc_identity($a)!==null && llr2loc_normal($city)!=='' &&
        llr2loc_normal($city)===llr2loc_normal(llr2loc_display_city($a)) &&
        llr2loc_normal($state)===llr2loc_normal($a['address_region']);
}
function llra_lookup_ajax() {
    check_ajax_referer('llra_lookup','nonce');
    $q=is_string($_POST['q']??null)?sanitize_text_field(wp_unslash($_POST['q'])):'';
    if (mb_strlen($q,'UTF-8')<2||mb_strlen($q,'UTF-8')>70) wp_send_json_success(['status'=>'REFINE','items'=>[]]);
    $r=llr2loc_lookup($q);
    if ($r['status']==='ERROR') wp_send_json_error(['message'=>'Справочник временно недоступен.'],503);
    $rows=$r['matches']?:($r['suggestions']??[]);
    $items=[];$counts=[];
    foreach ($rows as $a) {
        $label=$a['address_city'].' — '.$a['address_region'];
        if ($a['address_region_type']!==''&&mb_stripos($a['address_region'],$a['address_region_type'],0,'UTF-8')===false) $label.=' '.$a['address_region_type'];
        $counts[$label]=($counts[$label]??0)+1;
        $items[]=['city'=>llr2loc_display_city($a),'region'=>$a['address_region'],'label'=>$label,
            'type'=>$a['address_city_type'],'regionType'=>$a['address_region_type'],'code'=>$a['locality_fias_code'],'token'=>llra_token($a)];
    }
    foreach ($items as &$i) {
        if ($counts[$i['label']]>1) $i['label'].=' ('.$i['type'].' '.$i['regionType'].'; код '.($i['code']?:'не указан').')';
        unset($i['code'],$i['type'],$i['regionType']);
    }
    unset($i);
    wp_send_json_success(['status'=>$r['status'],'items'=>array_slice($items,0,40)]);
}
function llra_lines($lines) {
    if (!is_array($lines)||!$lines) return null;
    $out=[];
    foreach ($lines as $key=>$line) {
        if (!is_array($line)||!isset($line['product_id'],$line['quantity'],$line['data'])||!($line['data'] instanceof WC_Product)) return null;
        $p=$line['data'];$qty=$line['quantity'];
        if (!is_numeric($qty)||!is_finite((float)$qty)||(float)$qty<=0) return null;
        $out[(string)$key]=[(int)$line['product_id'],(int)($line['variation_id']??0),(string)$qty,$p->get_id(),
            (string)$p->get_weight(),(string)$p->get_length(),(string)$p->get_width(),(string)$p->get_height()];
    }
    ksort($out,SORT_STRING);return $out;
}
function llra_basket_key($package) {
    if (!function_exists('WC')||!WC()||!WC()->cart) return null;
    $packageLines=llra_lines($package['contents']??null);$cartLines=llra_lines(WC()->cart->get_cart());
    if (!$packageLines||!$cartLines) return null;
    return hash('sha256',wp_json_encode([$packageLines,$cartLines]));
}
function llra_active() {
    return is_callable('lldfix_quote')&&is_callable('lldfix_selection')&&has_filter('woocommerce_package_rates','lldfix_rates')===120;
}
function llra_price_equal($a,$b) { return is_numeric($a)&&is_numeric($b)&&is_finite((float)$a)&&is_finite((float)$b)&&abs((float)$a-(float)$b)<0.00001; }
function llra_zero_taxes($taxes) {
    foreach ((array)$taxes as $t) if (!llra_price_equal($t,0)) return false;
    return true;
}
function llra_quote($rate,$package,$data) {
    if (!llra_active()||!($rate instanceof WC_Shipping_Rate)||$rate->get_method_id()!=='fivepost_shipping_method') return null;
    $meta=$rate->get_meta_data();$q=$meta['_lldfix_quote']??null;
    if (!is_array($q)||!isset($q['id'],$q['zone'],$q['customer'],$q['carrier'])||!is_numeric($q['customer'])||!in_array((float)$q['customer'],[0.0,250.0],true)||
        !llra_price_equal($rate->get_cost(),$q['customer'])||!llra_zero_taxes($rate->get_taxes())) return null;
    [$uuid,$zone]=lldfix_selection();
    if (!$uuid||$zone===''||$q['id']!==$uuid||$q['zone']!==$zone||
        !is_string($data['fivepost_point_id']??null)||strtolower($data['fivepost_point_id'])!==$uuid||
        !is_string($data['fivepost_point_zone']??null)||$data['fivepost_point_zone']!==$zone) return null;
    // Both checkout fields and WooCommerce's actual destination must describe
    // the same selected locality.  The token never establishes PVZ membership.
    $a=llra_unpack($data['llra_locality']??null);$dest=$package['destination']??[];
    if (!$a||!llra_match_address($a,$data['billing_city']??null,$data['billing_state']??null)||
        !llra_match_address($a,$dest['city']??null,$dest['state']??null)||($dest['country']??'')!=='RU') return null;
    $point=llr2loc_point($uuid,$a);
    if (!$point||!is_string($point['full_address']??null)||trim($point['full_address'])==='') return null;
    $sync=strtotime((string)$point['date_sync']);$now=time();
    if (!$sync||$sync>$now+86400||!is_callable('lls1_checkout_package_context')) return null;
    $context=lls1_checkout_package_context($package);if(!$context)return null;
    // R3 checked the unmodified positive native rate at priority 120. To
    // revalidate it, restore the precise ORIGINAL value from native metadata
    // on a CLONE, rather than the rounded carrier amount stored by R3.
    $nativeRates=(array)($meta['rates']??[]);$native=(array)($nativeRates[$zone]??[]);
    $nativeCost=$native['delivery_price']??null;
    if (!is_numeric($nativeCost)||!llra_price_equal(round((float)$nativeCost,2),$q['carrier'])) return null;
    $copy=clone $rate;$copy->set_cost((float)$nativeCost);
    $fresh=lldfix_quote($copy,$package);
    if (!is_array($fresh)||$fresh['id']!==$uuid||$fresh['zone']!==$zone||
        !llra_price_equal($fresh['carrier'],$q['carrier'])||!llra_price_equal($fresh['customer'],$q['customer'])) return null;
    $basket=llra_basket_key($package);if (!$basket) return null;
    return ['tuple'=>$a,'id'=>$uuid,'zone'=>$zone,'customer'=>(float)$q['customer'],'carrier'=>(float)$q['carrier'],
        'basket'=>$basket,'search'=>hash('sha256',(string)($meta['search_params']??'')),
        'sync'=>(string)$point['date_sync'],'deadline'=>$context['deadline'],'lls1_context'=>$context,'address'=>$point['full_address']];
}
function llra_rates($rates,$package) {
    $data=llra_request();
    foreach ($rates as $rate) {
        if (!($rate instanceof WC_Shipping_Rate)||$rate->get_method_id()!=='fivepost_shipping_method') continue;
        try { $proof=llra_quote($rate,$package,$data); }
        catch (Throwable $e) { error_log('Lora locality: quote not verified');$proof=null; }
        if ($proof) {
            $proof['expires']=min(time()+1800,$proof['deadline']);
            $rate->add_meta_data('_llra_confirmed',$proof);
        } else {
            // Preserve native map HTML and original signed search data; the
            // zero is a PENDING placeholder, not a confirmed commercial price.
            $rate->set_cost(0);$rate->set_taxes([]);
            $rate->add_meta_data('_lldfix_quote',false);
            $rate->add_meta_data('_llra_confirmed',false);
        }
    }
    return $rates;
}
function llra_cache($packages) {
    $data=llra_request();$token=$data['llra_locality']??'';
    foreach ($packages as &$p) $p['llra_cache']=hash('sha256',is_string($token)?$token:'');
    unset($p);return $packages;
}
function llra_order_matches_basket($order) {
    $want=[];$got=[];
    foreach (WC()->cart->get_cart() as $line) {
        $key=(int)$line['product_id'].':'.(int)($line['variation_id']??0);
        $want[$key]=($want[$key]??0)+(float)$line['quantity'];
    }
    foreach ($order->get_items('line_item') as $line) {
        $key=(int)$line->get_product_id().':'.(int)$line->get_variation_id();
        $got[$key]=($got[$key]??0)+(float)$line->get_quantity();
    }
    ksort($want,SORT_STRING);ksort($got,SORT_STRING);
    return $want!==[]&&$want===$got;
}
// Check totals in the shop currency precision, using WooCommerce's already
// discounted item/fee totals and tax totals rather than recalculating prices.
function llra_total_equal($a,$b) {
    if (!is_numeric($a)||!is_numeric($b)||!is_finite((float)$a)||!is_finite((float)$b)) return false;
    $dp=wc_get_price_decimals();
    return is_int($dp)&&$dp>=0&&$dp<=6&&round((float)$a,$dp)===round((float)$b,$dp);
}
function llra_sum_amounts($amounts) {
    $sum=0.0;
    foreach ($amounts as $a) {
        if (!is_numeric($a)||!is_finite((float)$a)) return null;
        $sum+=(float)$a;
    }
    return is_finite($sum)?$sum:null;
}
function llra_totals_match($customer,$order=null) {
    $cart=WC()->cart;
    if (!$cart||!llra_price_equal($cart->get_shipping_total(),$customer)||!llra_price_equal($cart->get_shipping_tax(),0)) return false;
    $cartTotal=$cart->get_total('edit');
    $expected=llra_sum_amounts([$cart->get_cart_contents_total(),$cart->get_fee_total(),$cart->get_total_tax(),$customer]);
    if ($expected===null||!llra_total_equal($cartTotal,$expected)) return false;
    if ($order===null) return true;
    if (!($order instanceof WC_Order)||!llra_price_equal($order->get_shipping_total('edit'),$customer)||
        !llra_price_equal($order->get_shipping_tax('edit'),0)||!llra_total_equal($order->get_total('edit'),$cartTotal)||
        !llra_total_equal($order->get_total_tax('edit'),$cart->get_total_tax())) return false;
    // Include actual discounted line totals and fees; taxes are included once.
    $amounts=[$customer,$order->get_total_tax('edit')];
    foreach (['line_item','fee'] as $type) foreach ($order->get_items($type) as $line) $amounts[]=$line->get_total('edit');
    $orderExpected=llra_sum_amounts($amounts);
    return $orderExpected!==null&&llra_total_equal($order->get_total('edit'),$orderExpected);
}
function ll_delivery_r2_verify_checkout($data,$order=null) {
    if (!llra_active()||has_filter('woocommerce_package_rates','llra_rates')!==121||!function_exists('WC')||!WC()||!WC()->session||!WC()->shipping()) return false;
    $chosen=(array)WC()->session->get('chosen_shipping_methods',[]);
    $methods=(array)($data['shipping_method']??[]);$packages=WC()->shipping()->get_packages();
    // First release supports exactly one shipping package and one actual rate.
    if (count($chosen)!==1||count($methods)!==1||count($packages)!==1||array_values($chosen)!==array_values($methods)) return false;
    $method=reset($chosen);if ($method!=='fivepost_shipping_method:pickup') return false;
    $pkg=reset($packages);$rate=$pkg['rates'][$method]??null;
    if (!($rate instanceof WC_Shipping_Rate)) return false;
    $q=$rate->get_meta_data()['_llra_confirmed']??null;
    if (!is_array($q)||!is_int($q['expires']??null)||$q['expires']<=time()) return false;
    $request=llra_request();
    if (!llra_match_address($q['tuple']??null,$data['billing_city']??null,$data['billing_state']??null)) return false;
    $fresh=llra_quote($rate,$pkg,$request);
    if (!$fresh) return false;
    $stored=$q;unset($stored['expires']);
    if ($stored!==$fresh||$q['expires']>$fresh['deadline']||!llra_totals_match($fresh['customer'],$order)) return false;
    // Last check runs after the native and theme create_order callbacks but
    // before WooCommerce saves the order. The order must match this same quote.
    if ($order!==null) {
        if (!($order instanceof WC_Order)||!llra_order_matches_basket($order)||!llra_match_address($fresh['tuple'],$order->get_billing_city(),$order->get_billing_state())) return false;
        $items=$order->get_items('shipping');if (count($items)!==1) return false;
        $item=reset($items);
        if ($item->get_method_id()!=='fivepost_shipping_method'||!llra_price_equal($item->get_total(),$fresh['customer'])||!llra_price_equal($item->get_total_tax(),0)) return false;
        foreach (['_fivepost_point_id','_ll_fivepost_point_id'] as $k) if (strtolower((string)$order->get_meta($k))!==$fresh['id']) return false;
        foreach (['_fivepost_point_zone','_ll_fivepost_point_zone'] as $k) if ((string)$order->get_meta($k)!==$fresh['zone']) return false;
        if ($order->get_meta('_ll_delivery_service')!=='fivepost'||$order->get_meta('_ll_delivery_rate_id')!==$method) return false;
        // Canonical PVZ address comes from the same authoritative row, not free text.
        $order->set_billing_address_1($fresh['address']);
        $snapshot=$fresh;unset($snapshot['address']);
        $order->update_meta_data('_ll_verified_delivery_quote',$snapshot);
    }
    return true;
}
// The WooCommerce fragment API echoes a receipt for THIS review request only.
// This is an ordering marker for the UI, not an authorization token.
function llra_review_ready($data) {
    if (!llra_active()||!WC()||!WC()->session||!WC()->shipping()) return false;
    $chosen=(array)WC()->session->get('chosen_shipping_methods',[]);
    if (array_values($chosen)!==['fivepost_shipping_method:pickup']) return false;
    $a=llra_unpack($data['llra_locality']??null);
    if (!$a||!llra_match_address($a,$data['billing_city']??null,$data['billing_state']??null)) return false;
    $packages=WC()->shipping()->get_packages();
    if (count($packages)!==1) return false;
    $p=reset($packages);$d=$p['destination']??[];
    $rate=$p['rates']['fivepost_shipping_method:pickup']??null;
    if (($d['country']??'')!=='RU'||!llra_match_address($a,$d['city']??null,$d['state']??null)||
        !($rate instanceof WC_Shipping_Rate)||$rate->get_method_id()!=='fivepost_shipping_method') return false;
    // Same native search-parameter contract already checked by R3; a stale
    // map payload is not evidence that this locality's review is ready.
    $meta=$rate->get_meta_data();$encoded=$meta['search_params']??null;
    if (!is_string($encoded)||!is_numeric($meta['points']??null)||(int)$meta['points']<1) return false;
    $raw=base64_decode($encoded,true);$params=$raw===false?null:json_decode($raw,true);
    if (!is_array($params)||!is_string($params['sig']??null)||!is_callable(['Fivepost_Shipping_Method','sign_search_params'])||
        !hash_equals(Fivepost_Shipping_Method::sign_search_params($params),$params['sig'])) return false;
    foreach (['city','state','postcode','country'] as $f) if ((string)($params[$f]??'')!==(string)($d[$f]??'')) return false;
    return true;
}
function llra_review_fragment($fragments) {
    $data=llra_request();$epoch=$data['llra_review_epoch']??'';
    if (!is_string($epoch)||!preg_match('/^[a-z0-9-]{1,64}$/D',$epoch)) $epoch='';
    $ready=false;
    if ($epoch!=='') {
        try {$ready=llra_review_ready($data);} catch (Throwable $e) {error_log('Lora locality: review unavailable');}
    }
    $fragments['#llra-review-receipt']='<span id="llra-review-receipt" hidden data-llra-epoch="'.esc_attr($epoch).'" data-llra-ready="'.($ready?'1':'0').'"></span>';
    return $fragments;
}
add_filter('woocommerce_update_order_review_fragments','llra_review_fragment',120);
add_action('wp_ajax_llra_lookup','llra_lookup_ajax');
add_action('wp_ajax_nopriv_llra_lookup','llra_lookup_ajax');
add_filter('woocommerce_cart_shipping_packages','llra_cache',100);
add_filter('woocommerce_package_rates','llra_rates',121,2);
add_action('wp_footer','llra_footer',95);

function llra_footer() {
    if (!is_checkout()||is_wc_endpoint_url('order-pay')||is_wc_endpoint_url('order-received')) return;
    $cfg=['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('llra_lookup')]; ?>
<style>
.llra-hide{display:none!important}.llra-options{display:grid;gap:6px;margin:6px 0}.llra-options button{background:#24211d;color:#e5d6b7;border:1px solid #776744;text-align:left;padding:9px;white-space:normal;cursor:pointer;width:100%}.llra-message{margin:6px 0;font-size:14px;color:#cbb888}.llra-wait .fivepost-button-map,.llra-wait #ll-fivepost-map-action{display:none!important}
</style>
<span id="llra-review-receipt" hidden data-llra-epoch="" data-llra-ready="0"></span>
<script id="llra-ui">
(function($){'use strict';if(!$)return;
const cfg=<?php echo wp_json_encode($cfg,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
const form=document.querySelector('form.checkout'),city=document.getElementById('billing_city'),state=document.getElementById('billing_state'),stateField=document.getElementById('billing_state_field');
if(!form||!city||!state||!stateField||state.tagName!=='INPUT')return;
const token=document.createElement('input');token.type='hidden';token.name='llra_locality';form.appendChild(token);
const epoch=document.createElement('input');epoch.type='hidden';epoch.name='llra_review_epoch';form.appendChild(epoch);
const wrap=document.createElement('div'),msg=document.createElement('div'),opts=document.createElement('div');
msg.className='llra-message';msg.setAttribute('role','status');msg.setAttribute('aria-live','polite');
opts.className='llra-options';wrap.append(msg,opts);city.parentElement.appendChild(wrap);
let selected=null,seq=0,timer=null,wasActive=null,busy=false,controller=null,manual=null,lastPvzAddress='',reviewNo=0;
const reviewSeed=Date.now().toString(36)+'-'+Math.random().toString(36).slice(2,12);
const norm=s=>String(s||'').trim().toLocaleLowerCase('ru').replace(/ё/g,'е').replace(/\s+/g,' ');
function active(){
 const checked=[...form.querySelectorAll('input[name^="shipping_method"]:checked,input[type=hidden][name^="shipping_method"]')];
 return checked.some(el=>el.value==='fivepost_shipping_method:pickup');
}
function byId(id){return document.getElementById(id);}
function clearPoint(leaving=false,forceAddress=false){
 const point=byId('fivepost_point_id'),address=byId('billing_address_1');
 const had=!!point?.value;
 // Record the PVZ-derived address before clearing, never snapshot it as a
 // manual carrier's address. On a stale manual fragment preserve a newly
 // typed manual address if it differs from the remembered PVZ address.
 if((active()||leaving)&&had&&address?.value)lastPvzAddress=address.value;
 const nativeAddress=window._fivepost_selected_point?.address;
 if(address&&(forceAddress||((active()||leaving)&&had)||
   ((had||leaving)&&lastPvzAddress&&norm(address.value)===norm(lastPvzAddress))||
   (nativeAddress&&norm(address.value)===norm(nativeAddress))))address.value='';
 ['fivepost_point_id','fivepost_point_zone','fivepost_point_pay_cash','fivepost_point_pay_card'].forEach(id=>{const el=byId(id);if(el)el.value='';});
 if('_fivepost_selected_point' in window)window._fivepost_selected_point=null;
 return had;
}
function beginReview(){
 if(!active()||!selected)return;
 epoch.value=reviewSeed+'-'+(++reviewNo).toString(36);busy=true;visibility();
}
function update(){$(document.body).trigger('update_checkout');}
function visibility(){
 const on=active();wrap.hidden=!on;stateField.classList.toggle('llra-hide',on);
 form.classList.toggle('llra-wait',on&&(!selected||busy));
 if(on&&selected)state.value=selected.region;
}
function cancel(){seq++;clearTimeout(timer);if(controller)controller.abort();controller=null;}
function choose(item){
 cancel();selected=item;city.value=item.city;state.value=item.region;token.value=item.token;
 opts.replaceChildren();clearPoint();msg.textContent='Регион: '+item.region+'. Выберите ПВЗ в этом населённом пункте.';
 busy=true;visibility();update();
}
function render(data){
 const items=Array.isArray(data.items)?data.items:[];
 if(data.status==='UNIQUE'&&items.length===1){choose(items[0]);return;}
 msg.textContent=items.length?(data.status==='REFINE'?'Уточните название или выберите населённый пункт.':'Уточните населённый пункт и регион.'):'Населённый пункт не найден. Проверьте название.';
 for(const item of items){const b=document.createElement('button');b.type='button';b.textContent=item.label;b.addEventListener('click',()=>choose(item));opts.appendChild(b);}
}
async function lookup(){
 const version=++seq,q=city.value;
 opts.replaceChildren();if(norm(q).length<2){msg.textContent='Введите населённый пункт.';return;}
 msg.textContent='Поиск населённого пункта…';controller=new AbortController();
 try{
  const r=await fetch(cfg.url,{method:'POST',credentials:'same-origin',signal:controller.signal,body:new URLSearchParams({action:'llra_lookup',nonce:cfg.nonce,q})});
  const j=await r.json();if(version!==seq||!active()||norm(q)!==norm(city.value))return;
  if(!r.ok||!j.success||!j.data)throw Error('lookup');render(j.data);
 }catch(e){if(version===seq&&active())msg.textContent='Справочник временно недоступен. Повторите ввод.';}
}
function invalidate(){
 cancel();selected=null;token.value='';epoch.value='';state.value='';clearPoint();busy=false;opts.replaceChildren();visibility();
 msg.textContent='Введите населённый пункт.';timer=setTimeout(lookup,320);
}
function refresh(){
 const on=active();
 if(on&&wasActive!==true){
  // Only an actual prior manual carrier state is allowed to be restored.
  // Never save the initial 5Post address under a manual snapshot.
  manual=wasActive===false?{state:state.value,city:city.value,address:byId('billing_address_1')?.value||''}:null;
  wasActive=true;clearPoint(false,true);invalidate();
 }
 else if(!on&&wasActive===true){
  wasActive=false;cancel();selected=null;token.value='';epoch.value='';busy=false;opts.replaceChildren();
  clearPoint(true);
  if(manual&&norm(manual.city)===norm(city.value)){
   state.value=manual.state;
   if(!byId('billing_address_1')?.value&&byId('billing_address_1'))byId('billing_address_1').value=manual.address;
  }
  manual=null;visibility();update(); // send the cleaned form, even if an old review was in flight
 }
 else if(!on){
  wasActive=false;
  // Late fragments must not reintroduce 5Post technical fields into manual checkout.
  clearPoint(); // do not loop if an old fragment keeps reintroducing a field
 }
 visibility();
}
city.addEventListener('input',()=>{if(active()&&(!selected||norm(city.value)!==norm(selected.city)))invalidate();});
// WooCommerce's updated_checkout is the supported review event. Never alter
// vendor AJAX requests or responses, replace map markers or patch vendor JS.
$(document.body).on('update_checkout',beginReview);
$(document.body).on('updated_checkout',()=>{
 refresh();if(!active())return;
 if(!selected){clearPoint();return;}
 const receipt=byId('llra-review-receipt');
 busy=!(epoch.value&&receipt?.dataset.llraEpoch===epoch.value&&receipt.dataset.llraReady==='1');
 visibility();
 if(busy){
  msg.textContent='Обновление ПВЗ не подтверждено.';
  if(!opts.children.length){const b=document.createElement('button');b.type='button';b.textContent='Повторить обновление';b.addEventListener('click',update);opts.appendChild(b);}
  return;
 }
 opts.replaceChildren();
 const row=document.querySelector('.llui-shipping-summary');const point=byId('fivepost_point_id');
 if(point?.value&&byId('billing_address_1')?.value)lastPvzAddress=byId('billing_address_1').value;
 if(row&&row.dataset.lluiStatus==='confirmed')msg.textContent='Регион: '+selected.region+'.';
 else if(point&&point.value)msg.textContent='Регион: '+selected.region+'. ПВЗ или стоимость не подтверждены. Выберите доступный пункт этого населённого пункта.';
 else msg.textContent='Регион: '+selected.region+'. Выберите ПВЗ в этом населённом пункте.';
});
$(document.body).on('change','input[name^="shipping_method"]',refresh);
// Keep the existing Interface R1 error handling, but redirect a hidden region
// target to the visible locality input BEFORE R1 handles its click.
document.addEventListener('click',e=>{
 const link=e.target.closest('a.llui-error-link');
 if(active()&&link&&['#billing_state','#billing_state_field'].includes(link.dataset.lluiTarget)){
  link.dataset.lluiTarget='#billing_city_field';link.href='#billing_city_field';
 }
 if(active()&&(!selected||busy)&&e.target.closest('.fivepost-button-map,#ll-fivepost-map-action')){
  e.preventDefault();e.stopImmediatePropagation();city.focus();
 }
},true);
refresh();
})(window.jQuery);
</script><?php }
