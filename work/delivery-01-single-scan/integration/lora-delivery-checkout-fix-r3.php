<?php
/** Plugin Name: LoraLeya checkout native delivery integration R3 / SB-D04 delta (test only) */
defined('ABSPATH') || exit;
if (rtrim(home_url('/'), '/') !== 'https://loraleya.ru/test'
    || rtrim(site_url('/'), '/') !== 'https://loraleya.ru/test'
    || substr(rtrim(str_replace('\\','/',ABSPATH),'/'),-5) !== '/test'
    || $GLOBALS['wpdb']->base_prefix !== 'wpstg0_') return;

function lldfix_selection() {
    $data=[];
    if (isset($_POST['post_data']) && is_string($_POST['post_data'])) parse_str(wp_unslash($_POST['post_data']),$data);
    foreach (['fivepost_point_id','fivepost_point_zone'] as $k) {
        if (isset($_POST[$k]) && is_string($_POST[$k]) && $_POST[$k]!=='') $data[$k]=wp_unslash($_POST[$k]);
    }
    $id=$data['fivepost_point_id']??''; $zone=$data['fivepost_point_zone']??'';
    return [is_string($id)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$id)?strtolower($id):'',is_string($zone)&&preg_match('/^\d{1,5}$/D',$zone)?$zone:''];
}
function lldfix_normal($s) { return mb_strtolower(trim((string)$s),'UTF-8'); }
function lldfix_region_free($point) {
    $r=lldfix_normal($point->address_region); $t=lldfix_normal($point->address_region_type);
    return in_array($r,['москва','москва город','г москва','г. москва','московская область','московская обл','московская обл.'],true)
        || ($r==='московская' && in_array($t,['обл','обл.','область'],true));
}
function lldfix_quote($native,$package) {
    global $wpdb;
    [$id,$zone]=lldfix_selection();
    if (!$id || $zone==='' || !($native instanceof WC_Shipping_Rate)) return null;
    $m=$native->get_meta_data();
    $cost=(float)$native->get_cost();
    if (!is_finite($cost)||$cost<=0||!is_numeric($m['points']??null)||(int)$m['points']<1) return null;
    if (!is_string($m['search_params']??null)) return null;
    $raw=base64_decode($m['search_params'],true);
    $p=$raw===false?null:json_decode($raw,true);
    if (!is_array($p)||!is_string($p['sig']??null)||!is_callable(['Fivepost_Shipping_Method','sign_search_params'])||!hash_equals(Fivepost_Shipping_Method::sign_search_params($p),$p['sig'])) return null;
    if (($p['country']??'')!=='RU') return null;
    foreach (['city','state','postcode','country'] as $f) if ((string)($p[$f]??'')!==(string)($package['destination'][$f]??'')) return null;
    $point=$wpdb->get_row($wpdb->prepare("SELECT id,address_region,address_region_type,address_city,address_city_type,is_active,ext_status,date_sync,max_weight,max_cell_length,max_cell_width,max_cell_height,rates FROM `{$wpdb->base_prefix}fivepost_pickup_points` WHERE id=%s",$id));
    if ($wpdb->last_error) { error_log('Lora delivery: pickup directory query failed'); return null; }
    if (!$point || (string)$point->is_active!=='1' || $point->ext_status!=='ACTIVE') return null;
    if (!is_callable('lls1_pvz_is_excluded') || lls1_pvz_is_excluded($id)) return null;
    $date=strtotime((string)$point->date_sync);
    if (!$date||$date>time()+86400||!is_callable('lls1_checkout_package_context')||!lls1_checkout_package_context($package)) return null;
    $city=lldfix_normal($p['city']??'');
    $pointcity=lldfix_normal(strtr((string)$point->address_city,[' '.(string)$point->address_city_type=>'']));
    if (!$city||$city!==$pointcity) return null;
    $weight=$p['total_weight']??null;
    if (!is_numeric($weight)||$weight<=0||$weight*1000>(float)$point->max_weight) return null;
    foreach (['W'=>'width','H'=>'height','L'=>'length'] as $k=>$v) {
        $d=$p['dimensions'][$k]??null;
        if (!is_numeric($d)||$d<=0||$d>(float)$point->{'max_cell_'.$v}) return null;
    }
    $rates=(array)($m['rates']??[]); $r=(array)($rates[$zone]??[]);
    if (($r['rateType']??'')!=='HUB Moscow'||($r['rateCurrency']??'')!=='RUB'||(float)($r['vat']??0)!==22.0|| (float)($r['rateValueWithVat']??0)<=0 || (float)($r['rateExtraValueWithVat']??0)<=0 || !is_numeric($r['delivery_price']??null)||abs($cost-(float)$r['delivery_price'])>0.00001) return null;
    $stored=json_decode((string)$point->rates,true); if (!is_array($stored)) return null;
    $matches=0;
    foreach ($stored as $c) {
        if ((string)($c['zone']??'')!==$zone||($c['rateType']??'')!==$r['rateType']||($c['rateCurrency']??'')!==$r['rateCurrency']||(float)($c['vat']??0)!==(float)$r['vat']) continue;
        if (abs((float)($c['rateValueWithVat']??0)-(float)$r['rateValueWithVat'])<0.000001 && abs((float)($c['rateExtraValueWithVat']??0)-(float)$r['rateExtraValueWithVat'])<0.000001) $matches++;
    }
    if ($matches!==1) return null;
    // Carrier amount includes VAT; do not charge a second shipping tax.
    if (array_filter((array)$native->get_taxes(),static function($v){return (float)$v!=0.0;})) return null;
    return ['id'=>$id,'zone'=>$zone,'carrier'=>round($cost,2),'customer'=>lldfix_region_free($point)?0.0:250.0];
}
function lldfix_rates($rates,$package) {
    $native=null;
    foreach ($rates as $r) if ($r instanceof WC_Shipping_Rate && $r->get_method_id()==='fivepost_shipping_method') { $native=$r; break; }
    $quote=lldfix_quote($native,$package);
    // Keep the existing fallback and manager alternatives, but never let the
    // old callback mutate the original native object or its metadata.
    $copies=[]; foreach ($rates as $key=>$rate) $copies[$key]=is_object($rate)?clone $rate:$rate;
    $result=loraleya_checkout_delivery_rates($copies,$package);
    foreach ($result as $key=>$r) {
        if ($r->get_method_id()!=='fivepost_shipping_method') continue;
        if ($native) $r=$native;
        if ($quote) {
            $r->set_cost($quote['customer']);
            // Preserve the carrier label; WooCommerce/5Post render the complete HTML.
        } else {
            $r->set_cost(0); $r->set_taxes([]);
            if (!$native) $r->set_label('5Post — стоимость после выбора доступного ПВЗ');
        }
        $r->add_meta_data('_lldfix_quote',$quote?:false);
        $result[$key]=$r;
    }
    return $result;
}
add_action('after_setup_theme',static function(){
    if (has_filter('woocommerce_package_rates','loraleya_checkout_delivery_rates')!==120) { error_log('Lora delivery: expected checkout filter not found'); return; }
    remove_filter('woocommerce_package_rates','loraleya_checkout_delivery_rates',120);
    add_filter('woocommerce_package_rates','lldfix_rates',120,2);
    add_filter('woocommerce_cart_shipping_packages',static function($packages){
        // Force a new calculation only for checkout requests; normal cart
        // requests get a separate cache namespace without random polling.
        static $request=null;
        $ajax=$_GET['wc-ajax']??'';
        if (in_array($ajax,['update_order_review','checkout'],true) && $request===null) $request=wp_generate_uuid4();
        foreach ($packages as &$p) $p['lldfix_cache']=['v3',lldfix_selection(),$request,gmdate('Y-m-d')];
        unset($p); return $packages;
    },99);
    add_action('woocommerce_after_checkout_validation',static function($data,$errors){
        $methods=(array)($data['shipping_method']??[]);
        if (!$methods&&WC()->session) $methods=(array)WC()->session->get('chosen_shipping_methods',[]);
        [$id,$zone]=lldfix_selection();
        $packages=WC()->shipping()->get_packages();
        foreach ($methods as $i=>$method) {
            if (strpos((string)$method,'fivepost_shipping_method')!==0) continue;
            $r=$packages[$i]['rates'][$method]??null;
            $q=$r instanceof WC_Shipping_Rate?($r->get_meta_data()['_lldfix_quote']??false):false;
            if (!is_array($q)||!$id||$q['id']!==$id||$q['zone']!==$zone||abs((float)$r->get_cost()-$q['customer'])>0.00001) $errors->add('lldfix_unconfirmed','Стоимость доставки 5Post не подтверждена. Выберите доступный пункт выдачи повторно.');
        }
    },99,2);
},99);
