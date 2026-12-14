<?php
// LORA-DELIVERY-01: read-only staging source verification. No order or shipment actions.
$root=realpath(__DIR__);
if (!$root || substr(str_replace('\\','/',$root),-5)!=='/test' || !is_file($root.'/wp-load.php')) {http_response_code(403);exit('TEST_ROOT_REQUIRED');}
define('DISABLE_WP_CRON',true);
require $root.'/wp-load.php';
if (rtrim(home_url('/'),'/')!=='https://loraleya.ru/test' || rtrim(site_url('/'),'/')!=='https://loraleya.ru/test' || $wpdb->base_prefix!=='wpstg0_' || !is_user_logged_in() || !current_user_can('manage_options') || !current_user_can('manage_woocommerce')) {http_response_code(403);exit('TEST_ADMIN_REQUIRED');}
nocache_headers();
$shipping=WP_PLUGIN_DIR.'/fivepost/classes/shipping.class.php';
$plugin=WP_PLUGIN_DIR.'/fivepost/fivepost.php';
$checkout=get_stylesheet_directory().'/inc/checkout-workflow.php';
$paths=['shipping'=>$shipping,'checkout'=>$checkout,'guard'=>WPMU_PLUGIN_DIR.'/loraleya-5post-test-guard.php','ajax_guard'=>WPMU_PLUGIN_DIR.'/loraleya-5post-test-ajax.php'];
$result=['task'=>'LORA-DELIVERY-01','mode'=>'READ_ONLY','test_root'=>'PASS','version'=>get_file_data($plugin,['Version'=>'Version'])['Version'],'files'=>[]];
foreach($paths as $k=>$path) $result['files'][$k]=is_readable($path)?hash_file('sha256',$path):null;
$result['checkout_baseline_match']=$result['files']['checkout']==='d907c1b4cef08c1b3dda41c1d2d550c7d925c232a6da036d577d06989e43f31a';
$result['old_filter_priority']=has_filter('woocommerce_package_rates','loraleya_checkout_delivery_rates');
$result['shipping_units']=[get_option('woocommerce_weight_unit'),get_option('woocommerce_dimension_unit')];
// Only the public pickup-point attributes of the already specified control point.
$table=$wpdb->base_prefix.'fivepost_pickup_points';
$result['control_point']=$wpdb->get_row($wpdb->prepare("SELECT id,address_region,address_region_type,address_city,is_active,ext_status,date_sync,max_weight,max_cell_length,max_cell_width,max_cell_height,rates FROM `$table` WHERE id=%s",'3165b19c-112d-4d04-bc44-98547185f144'),ARRAY_A);
$result['variation_418']=null;
if(function_exists('wc_get_product')&&($p=wc_get_product(418)))$result['variation_418']=['type'=>$p->get_type(),'weight'=>$p->get_weight(),'length'=>$p->get_length(),'width'=>$p->get_width(),'height'=>$p->get_height(),'price'=>$p->get_price()];
// Download report and precise shipping source only with authenticated admin access.
if(isset($_GET['download']) && $_GET['download']==='1') {
    if(!wp_verify_nonce($_GET['_wpnonce']??'','lld01_read')){http_response_code(403);exit('NONCE_REQUIRED');}
    header('Content-Type: text/plain; charset=UTF-8');header('Content-Disposition: attachment; filename="lora-delivery-preflight.txt"');
    echo wp_json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),"\n\n--- shipping.class.php ---\n";
    if(is_readable($shipping))readfile($shipping);exit;
}
header('Content-Type: text/html; charset=UTF-8');
echo '<!doctype html><meta charset="utf-8"><title>LORA DELIVERY preflight</title><h1>LORA-DELIVERY-01 — READ ONLY</h1><p>Установка не выполняется. Заказы, настройки, тарифы и отправления не изменяются.</p><pre>'.esc_html(wp_json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre><p><a href="'.esc_url(add_query_arg(['download'=>'1','_wpnonce'=>wp_create_nonce('lld01_read')])).'">Скачать отчёт и точный исходник shipping.class.php</a></p>';
