<?php
/** Emergency staging-only hold. Install only during approved maintenance,
 * with old PHP requests stopped, before removing the controller. */
if (!defined('ABSPATH')) return;
if (rtrim(home_url('/'),'/')!=='https://loraleya.ru/test'||rtrim(site_url('/'),'/')!=='https://loraleya.ru/test'
    ||substr(rtrim(str_replace('\\','/',ABSPATH),'/'),-5)!=='/test'||$GLOBALS['wpdb']->base_prefix!=='wpstg0_') return;
define('LLSD_ROLLBACK_HOLD',true);
add_action('plugins_loaded',static function(){
    if(class_exists('WordPress\\Fivepost\\Fivepost_WP')){
        $v=\WordPress\Fivepost\Fivepost_WP::getInstance();
        remove_action('five_post_every_minute_event',[$v,'actionEveryMinuteEvent'],10);
    }
},PHP_INT_MAX);
add_filter('pre_schedule_event',static function($pre,$event){return ($event->hook??null)==='five_post_every_minute_event'?false:$pre;},PHP_INT_MAX,2);
add_action('wp_ajax_five_post_force_renew_points',static function(){wp_send_json_error(['code'=>'SYNC_ROLLBACK_HOLD'],503);},PHP_INT_MIN);
add_filter('woocommerce_cart_shipping_packages',static function($packages){foreach($packages as &$p)$p['llsd_generation']='ROLLBACK_HOLD';unset($p);return $packages;},PHP_INT_MAX);
add_filter('woocommerce_package_rates',static function($rates){foreach($rates as $rate){
    if(!($rate instanceof WC_Shipping_Rate)||$rate->get_method_id()!=='fivepost_shipping_method')continue;
    $rate->set_cost(0);$rate->set_taxes([]);$rate->add_meta_data('_lldfix_quote',false);$rate->add_meta_data('_llra_confirmed',false);$rate->add_meta_data('_llsd_generation',false);
}return $rates;},PHP_INT_MAX);
