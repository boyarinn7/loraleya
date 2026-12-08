<?php
/** LoraLeya staging diagnostics. Read-only application operations; no theme edits. */
if (basename(__DIR__) !== 'test' || !is_file(__DIR__ . '/wp-load.php')) {
    http_response_code(403); exit('Place this file in the test directory next to wp-load.php.');
}
define('WP_USE_THEMES', false);
require_once __DIR__ . '/wp-load.php';
if (!is_user_logged_in()) { auth_redirect(); exit; }
if (!current_user_can('manage_options')) { status_header(403); exit('Administrator access required.'); }
$home_path = untrailingslashit((string) wp_parse_url(home_url('/'), PHP_URL_PATH));
$site_path = untrailingslashit((string) wp_parse_url(site_url('/'), PHP_URL_PATH));
if ($home_path !== '/test' || $site_path !== '/test' || realpath(ABSPATH) !== realpath(__DIR__)) {
    status_header(403); exit('Safety stop: WordPress home/site/root do not all match /test. No report generated.');
}
nocache_headers();
header('Content-Type: text/plain; charset=UTF-8');
header('Content-Disposition: attachment; filename="loraleya-test-report.txt"');
header('X-Content-Type-Options: nosniff');
function ll_diag($name, $value) {
    echo "\n=== " . $name . " ===\n";
    echo wp_json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
}
function ll_diag_path($p) {
    $root = realpath(ABSPATH); $real = realpath($p);
    if (!$real) return 'NOT_FOUND';
    if ($real === $root) return '[TEST_ROOT]';
    if (strpos($real, $root . DIRECTORY_SEPARATOR) === 0) return '[TEST_ROOT]/' . substr($real, strlen($root) + 1);
    return 'OUTSIDE_TEST_ROOT';
}
function ll_diag_file($path, $prod) {
    $a = realpath($path); $b = realpath($prod);
    $as = $a && is_file($a) ? @stat($a) : false; $bs = $b && is_file($b) ? @stat($b) : false;
    return array('path'=>ll_diag_path($path), 'writable'=>is_file($path) && is_writable($path), 'sha256'=>is_file($path) && is_readable($path) ? hash_file('sha256',$path) : null, 'production_candidate_exists'=>(bool)$bs, 'same_physical_file_as_production_candidate'=>($as && $bs) ? ($a === $b || ($as['dev']===$bs['dev'] && $as['ino']===$bs['ino'] && $as['ino']!==0)) : null);
}
echo "LORALEYA TEST DIAGNOSTICS v1\nNo site changes requested by this script. No credentials, orders or customer records collected.\n";
$theme = wp_get_theme(); $dir = get_stylesheet_directory(); $parent = get_template_directory();
$prod_root = dirname(__DIR__);
$prod_theme = $prod_root . '/wp-content/themes/' . get_stylesheet();
$prod_parent = $prod_root . '/wp-content/themes/' . get_template();
ll_diag('ENVIRONMENT', array('home'=>home_url('/'),'site'=>site_url('/'),'wordpress'=>get_bloginfo('version'),'php'=>PHP_VERSION,'woocommerce'=>defined('WC_VERSION') ? WC_VERSION : 'not active','multisite'=>is_multisite(),'theme'=>$theme->get('Name'),'theme_version'=>$theme->get('Version'),'stylesheet'=>get_stylesheet(),'template'=>get_template(),'stylesheet_directory'=>ll_diag_path($dir),'template_directory'=>ll_diag_path($parent),'content_directory'=>ll_diag_path(WP_CONTENT_DIR),'production_candidate_root_has_wp_load'=>is_file($prod_root.'/wp-load.php'),'front_page_mode'=>get_option('show_on_front'),'front_page_id'=>(int)get_option('page_on_front'),'posts_page_id'=>(int)get_option('page_for_posts')));
$files = array();
foreach (array('front-page.php','header.php','footer.php','style.css','functions.php','single-scenario.php','taxonomy-pa_fabric_color.php') as $f) {
    $files[$f] = ll_diag_file($dir.'/'.$f, $prod_theme.'/'.$f);
    if ($dir !== $parent) $files['parent/'.$f]=ll_diag_file($parent.'/'.$f,$prod_parent.'/'.$f);
}
ll_diag('THEME_FILES', $files);
$menus = array();
foreach (wp_get_nav_menus() as $m) {
    $items = array();
    foreach ((array)wp_get_nav_menu_items($m->term_id) as $i) {
        if (!$i || !isset($i->ID)) continue;
        // Strip query strings to avoid capturing tokens embedded in custom links.
        $url = preg_replace('/\?[^#]*/', '', (string)$i->url);
        $items[] = array('id'=>$i->ID,'parent'=>$i->menu_item_parent,'title'=>$i->title,'url'=>$url,'type'=>$i->type,'object'=>$i->object);
    }
    $menus[]=array('id'=>$m->term_id,'name'=>$m->name,'items'=>$items);
}
ll_diag('NAVIGATION',array('registered'=>get_registered_nav_menus(),'assigned'=>get_nav_menu_locations(),'menus'=>$menus));
$pages=array();
foreach (get_posts(array('post_type'=>array('page','scenario'),'post_status'=>array('publish','draft','pending','future'),'numberposts'=>150,'orderby'=>'menu_order title','order'=>'ASC')) as $p) {
    $pages[]=array('id'=>$p->ID,'type'=>$p->post_type,'title'=>$p->post_title,'slug'=>$p->post_name,'status'=>$p->post_status,'parent'=>$p->post_parent,'template'=>get_page_template_slug($p->ID));
}
ll_diag('PAGES_AND_SCENARIOS (max 150)', $pages);
foreach (array('product_cat','pa_fabric_color','pa_color','pa_size') as $tax) {
    if (!taxonomy_exists($tax)) continue;
    $terms=get_terms(array('taxonomy'=>$tax,'hide_empty'=>false,'number'=>200));
    if (is_wp_error($terms)) { ll_diag($tax,'ERROR'); continue; }
    $rows=array(); foreach($terms as $t) $rows[]=array('id'=>$t->term_id,'name'=>$t->name,'slug'=>$t->slug,'count'=>$t->count,'parent'=>$t->parent);
    ll_diag('TAXONOMY '.$tax,$rows);
}
if (function_exists('wc_get_products')) {
    global $wpdb;
    $counts=$wpdb->get_results("SELECT p.post_type, COALESCE(s.meta_value,'(unset)') AS stock_status, COUNT(DISTINCT p.ID) AS n FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} s ON s.post_id=p.ID AND s.meta_key='_stock_status' WHERE p.post_type IN ('product','product_variation') AND p.post_status='publish' GROUP BY p.post_type, s.meta_value ORDER BY p.post_type, s.meta_value", ARRAY_A);
    ll_diag('PUBLISHED_STOCK_COUNTS', $counts);
    $products=wc_get_products(array('limit'=>80,'status'=>array('publish','draft','pending'),'orderby'=>'ID','order'=>'ASC','return'=>'objects'));
    $rows=array(); foreach($products as $p) {
        $rows[]=array('id'=>$p->get_id(),'name'=>$p->get_name(),'type'=>$p->get_type(),'status'=>$p->get_status(),'category_ids'=>$p->get_category_ids(),'price'=>$p->get_price(),'manage_stock'=>$p->get_manage_stock(),'stock_quantity'=>$p->get_stock_quantity(),'stock_status'=>$p->get_stock_status(),'backorders'=>$p->get_backorders(),'variation_count'=>$p->is_type('variable')?count($p->get_children()):0);
    }
    ll_diag('PRODUCTS (max 80, no customer information)', $rows);
    ll_diag('WC_SETTINGS',array('currency'=>get_woocommerce_currency(),'shop_page_id'=>wc_get_page_id('shop'),'cart_page_id'=>wc_get_page_id('cart'),'checkout_page_id'=>wc_get_page_id('checkout'),'manage_stock'=>get_option('woocommerce_manage_stock'),'reviews_enabled'=>get_option('woocommerce_enable_reviews'),'guest_checkout'=>get_option('woocommerce_enable_guest_checkout')));
}
// Only the two relevant template files; never wp-config, plugin sources or credentials.
foreach (array('front-page.php','header.php') as $f) {
    $p=locate_template(array($f),false,false);
    if (!$p || ll_diag_path($p)==='OUTSIDE_TEST_ROOT' || !is_readable($p) || filesize($p)>100000) { ll_diag('SOURCE '.$f,'Unavailable or outside test root'); continue; }
    echo "\n=== SOURCE ".$f." ===\n"; echo file_get_contents($p)."\n";
}
echo "\n=== END REPORT ===\n";
