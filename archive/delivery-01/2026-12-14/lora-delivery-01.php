<?php
/** Plugin Name: LoraLeya delivery integration pilot (test only) */
defined('ABSPATH') || exit;
function lld01_test_site() {
    return rtrim(home_url('/'), '/') === 'https://loraleya.ru/test'
        && rtrim(site_url('/'), '/') === 'https://loraleya.ru/test'
        && substr(rtrim(str_replace('\\','/',ABSPATH),'/'),-5)==='/test'
        && isset($GLOBALS['wpdb']) && $GLOBALS['wpdb']->base_prefix === 'wpstg0_';
}
if (!lld01_test_site()) return;
if (!is_readable(WP_PLUGIN_DIR.'/fivepost/classes/shipping.class.php') || hash_file('sha256',WP_PLUGIN_DIR.'/fivepost/classes/shipping.class.php')!=='6f54541af97e335ad4aa72593292e6411221f3c622336fd8a985c50d033f8369') return;
function lld01_selection() {
    $data=[];
    if (isset($_POST['post_data']) && is_string($_POST['post_data'])) parse_str(wp_unslash($_POST['post_data']),$data);
    foreach (['fivepost_point_id','fivepost_point_zone'] as $k) if (isset($_POST[$k])) $data[$k]=wp_unslash($_POST[$k]);
    $id=$data['fivepost_point_id']??''; $zone=$data['fivepost_point_zone']??'';
    return [is_string($id)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$id)?strtolower($id):'',is_scalar($zone)&&preg_match('/^\d{1,5}$/D',(string)$zone)?(string)$zone:''];
}
function lld01_lower($s) {
    if (function_exists('mb_strtolower')) return mb_strtolower($s,'UTF-8');
    return strtolower(strtr($s,array_combine(preg_split('//u','АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ',-1,PREG_SPLIT_NO_EMPTY),preg_split('//u','абвгдеёжзийклмнопрстуфхцчшщъыьэюя',-1,PREG_SPLIT_NO_EMPTY))));
}
function lld01_region_free($point) {
    $r=lld01_lower(trim((string)($point->address_region??'')));
    $t=lld01_lower(trim((string)($point->address_region_type??'')));
    return in_array($r,['москва','москва город','г москва','г. москва','московская область','московская обл','московская обл.'],true)
        || ($r==='московская' && in_array($t,['обл','обл.','область'],true));
}
function lld01_point($id) {
    global $wpdb;
    if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$id)) return null;
    return $wpdb->get_row($wpdb->prepare("SELECT id,address_region,address_region_type,address_city,address_city_type,is_active,ext_status,date_sync,max_weight,max_cell_length,max_cell_width,max_cell_height,rates FROM `{$wpdb->base_prefix}fivepost_pickup_points` WHERE id=%s",$id));
}
function lld01_quote($rate,$id,$zone,$complete) {
    if (!$complete || !$id || !$zone || !($rate instanceof WC_Shipping_Rate)) return null;
    $meta=$rate->get_meta_data();
    if (!is_numeric($meta['points']??null) || (int)$meta['points']<1) return null;
    $point=lld01_point($id);
    if (!$point || (string)($point->is_active??'')!=='1' || ($point->ext_status??'')!=='ACTIVE') return null;
    $date=strtotime((string)($point->date_sync??''));
    if (!$date || $date<time()-7*86400 || $date>time()+86400) return null;
    $raw=$meta['search_params']??'';
    if (!is_string($raw)) return null;
    $decoded=base64_decode($raw,true);
    $params=$decoded!==false?json_decode($decoded,true):null;
    if (!is_array($params)||!is_string($params['sig']??null)||!hash_equals(Fivepost_Shipping_Method::sign_search_params($params),$params['sig'])) return null;
    $city=lld01_lower(trim((string)($params['city']??'')));
    $pointcity=lld01_lower(trim(strtr((string)$point->address_city,[' '.(string)$point->address_city_type=>''])));
    if (!$city || $city!==$pointcity || ($params['country']??'')!=='RU') return null;
    $weight=$params['total_weight']??null;
    if (!is_numeric($weight)||$weight<=0||$weight*1000>(float)$point->max_weight) return null;
    foreach (['W'=>'width','H'=>'height','L'=>'length'] as $k=>$v) {
        $d=$params['dimensions'][$k]??null;
        if (!is_numeric($d)||$d<=0||$d>(float)$point->{'max_cell_'.$v}) return null;
    }
    $r=(object)(((array)($meta['rates']??[]))[$zone]??[]);
    $cost=(float)$rate->get_cost();
    if (($r->rateType??'')!=='HUB Moscow' || ($r->rateCurrency??'')!=='RUB' || (float)($r->vat??0)!==22.0 || (float)($r->rateValueWithVat??0)<=0 || (float)($r->rateExtraValueWithVat??0)<=0 || !is_finite($cost) || $cost<=0 || !isset($r->delivery_price) || abs($cost-(float)$r->delivery_price)>0.011) return null;
    $matches=0;
    foreach ((array)json_decode((string)$point->rates) as $candidate) {
        if ((string)($candidate->zone??'')!==$zone || ($candidate->rateType??'')!=='HUB Moscow' || ($candidate->rateCurrency??'')!=='RUB' || (float)($candidate->vat??0)!==22.0) continue;
        if (abs((float)($candidate->rateValueWithVat??0)-(float)$r->rateValueWithVat)<0.000001 && abs((float)($candidate->rateExtraValueWithVat??0)-(float)$r->rateExtraValueWithVat)<0.000001) $matches++;
    }
    if ($matches!==1) return null;
    return ['carrier'=>round($cost,2),'customer'=>lld01_region_free($point)?0.0:round($cost,2),'id'=>$id,'zone'=>$zone];
}
function lld01_complete($package) {
    if (empty($package['contents'])) return false;
    foreach ($package['contents'] as $line) {
        $p=$line['data']??null;
        if (!($p instanceof WC_Product) || (int)($line['quantity']??0)<1) return false;
        foreach (['weight','length','width','height'] as $field) if (!is_numeric($p->{'get_'.$field}()) || (float)$p->{'get_'.$field}()<=0) return false;
    }
    return true;
}
// Adapt only the carrier's calculation input, never the real cart or order line.
add_filter('woocommerce_shipping_methods',function($methods){
    if (!isset($methods['fivepost_shipping_method']) || $methods['fivepost_shipping_method']!=='Fivepost_Shipping_Method' || !class_exists('Fivepost_Shipping_Method')) return $methods;
    if (!class_exists('LLD01_Shipping_Method',false)) {
        class LLD01_Shipping_Method extends Fivepost_Shipping_Method {
            public function calculate_shipping($package=array()) {
                try {
                    foreach ($package['contents']??[] as $key=>$line) {
                        $p=$line['data']??null;
                        if ($p instanceof WC_Product_Variation) {
                            $proxy=new WC_Product_Simple();
                            foreach (['weight','length','width','height','price'] as $f) $proxy->{'set_'.$f}($p->{'get_'.$f}());
                            $package['contents'][$key]['data']=$proxy;
                        }
                    }
                    parent::calculate_shipping($package);
                } catch (Throwable $e) { $this->rates=[]; }
            }
        }
    }
    $methods['fivepost_shipping_method']='LLD01_Shipping_Method';return $methods;
},PHP_INT_MAX);
// Include selected point and a request-scoped key in package cache hash; do not reuse old quotes.
add_filter('woocommerce_cart_shipping_packages',function($packages){
    static $key=null; if ($key===null) $key=wp_generate_uuid4();
    foreach ($packages as &$p) $p['lld01_quote_key']=[$key,lld01_selection()]; unset($p);return $packages;
},99);
add_action('after_setup_theme',function(){
    if (has_filter('woocommerce_package_rates','loraleya_checkout_delivery_rates')!==120) return;
    remove_filter('woocommerce_package_rates','loraleya_checkout_delivery_rates',120);
    add_filter('woocommerce_package_rates','lld01_rates',120,2);
},99);
function lld01_rates($rates,$package) {
    $native=null;
    foreach ($rates as $r) if ($r instanceof WC_Shipping_Rate && $r->get_method_id()==='fivepost_shipping_method') {$native=$r;break;}
    [$id,$zone]=lld01_selection();
    $quote=lld01_quote($native,$id,$zone,lld01_complete($package));
    // Preserve original map metadata and manual carrier alternatives. Never treat provisional rate as final.
    $result=loraleya_checkout_delivery_rates($rates,$package);
    foreach ($result as $r) {
        if ($r->get_method_id()!=='fivepost_shipping_method') continue;
        if ($quote) {
            $r->set_cost($quote['customer']);$r->set_taxes([]);
            $r->set_label($quote['customer']===0.0?'5Post — бесплатно':'5Post — доставка');
            $r->add_meta_data('_lld01_quote',$quote);
        } else {
            $r->set_cost(0);$r->set_taxes([]);
            $r->set_label('5Post — стоимость не определена; выберите доступный ПВЗ');
            $r->add_meta_data('_lld01_quote',false);
        }
    }
    return $result;
}
// Final server validation uses freshly calculated package rate, not client price.
add_action('woocommerce_after_checkout_validation',function($data,$errors){
    $methods=(array)($data['shipping_method']??[]);
    if (!$methods && WC()->session) $methods=(array)WC()->session->get('chosen_shipping_methods',[]);
    [$id,$zone]=lld01_selection();
    foreach ($methods as $i=>$method) {
        if (strpos((string)$method,'fivepost_shipping_method')!==0) continue;
        $packages=WC()->shipping()->get_packages();$rate=$packages[$i]['rates'][$method]??null;
        $q=$rate instanceof WC_Shipping_Rate?($rate->get_meta_data()['_lld01_quote']??false):false;
        if (!is_array($q)||!$id||$q['id']!==$id||$q['zone']!==$zone||abs((float)$rate->get_cost()-$q['customer'])>0.001) $errors->add('lld01_invalid_quote','Стоимость 5Post не подтверждена. Проверьте ПВЗ и параметры упаковки или выберите другой способ доставки.');
    }
},99,2);
add_filter('woocommerce_cart_shipping_method_full_label',function($label,$rate){
    if ($rate->get_method_id()==='fivepost_shipping_method' && empty($rate->get_meta_data()['_lld01_quote'])) return esc_html($rate->get_label());
    return $label;
},PHP_INT_MAX,2);

// Request recalculation when the map writes a hidden field without a change event.
add_action('wp_footer',function(){
    if (!function_exists('is_checkout')||!is_checkout()||is_wc_endpoint_url('order-pay')||is_order_received_page()) return;
    echo '<script>(function($){if(!$)return;var previous=null,timer=null;function check(){var el=document.querySelector("[name=fivepost_point_id]"),z=document.querySelector("[name=fivepost_point_zone]");if(!el)return;var key=el.value+"|"+(z?z.value:"");if(previous===null){previous=key;return;}if(key===previous)return;previous=key;clearTimeout(timer);timer=setTimeout(function(){$(document.body).trigger("update_checkout");},250);}$(document).on("change input","[name=fivepost_point_id],[name=fivepost_point_zone]",check);setInterval(check,500);})(window.jQuery);</script>';
},100);
