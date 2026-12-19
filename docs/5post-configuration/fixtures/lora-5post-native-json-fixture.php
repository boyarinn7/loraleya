<?php
/**
 * LORA-DELIVERY-01 — offline native serialization fixture, 5Post 1.0.12.
 * CLI only, no WordPress, no database, no network, no actual orders.
 * Run: php lora-5post-native-json-fixture.php /path/to/extracted/fivepost
 * Use an isolated PHP 8.x runner with networking disabled (defence in depth).
 * Expected JSON is hand-written from the synthetic inputs, NOT from the SDK.
 * Source archive SHA256: f46a20122454a684818512700efb9f96ce9dae96c3ebc0eb69385f81fc782afd
 */
if (PHP_SAPI !== 'cli' || defined('ABSPATH') || defined('WPINC') || $argc !== 2) {
    fwrite(STDERR, "CLI in an isolated process only; pass extracted fivepost directory.\n");
    exit(2);
}
function must($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
function same($actual, $expected, $label) {
    // Sort only object keys; preserve list ordering and JSON scalar types.
    $normalize = function ($value) use (&$normalize) {
        if (!is_array($value)) return $value;
        if ($value !== [] && array_keys($value) !== range(0, count($value)-1)) ksort($value);
        return array_map($normalize, $value);
    };
    must($normalize($actual) === $normalize($expected),
        $label . "\nExpected: " . json_encode($expected, JSON_UNESCAPED_UNICODE)
        . "\nActual: " . json_encode($actual, JSON_UNESCAPED_UNICODE));
}

const FIX_POINT = '11111111-1111-4111-8111-111111111111';
const FIX_WAREHOUSE = '22222222-2222-4222-8222-222222222222';
const FIX_ORDER = '33333333-3333-4333-8333-333333333333';
const FIX_CARGO = '44444444-4444-4444-8444-444444444444';
const FIX_SENDER = '12340000004201';
const FIX_ALT_SENDER = '12340000009021';

// WordPress/WooCommerce stubs only. No WP bootstrap and no persistence.
function current_user_can($cap) { return $cap === 'edit_shop_orders'; }
function __($s, $domain = '') { return $s; }
function absint($value) { return abs((int)$value); }
function add_action(...$args) {}
function get_bloginfo($key) { return 'Fixture shop'; }
function wc_get_order_statuses() { return []; }
function get_option($key, $default = false) {
    return ['woocommerce_weight_unit'=>'kg','woocommerce_dimension_unit'=>'cm'][$key] ?? $default;
}
function sanitize_text_field($value) { return trim(strip_tags((string)$value)); }
function sanitize_email($value) { return filter_var($value, FILTER_SANITIZE_EMAIL); }
function wc_sanitize_order_id($value) { return absint($value); }
function wc_get_weight($value, $to, $from) {
    must($to === 'g' && $from === 'kg', 'Unexpected weight conversion');
    return $value * 1000;
}
function wc_get_dimension($value, $to, $from) {
    must($to === 'mm' && $from === 'cm', 'Unexpected dimension conversion');
    return $value * 10;
}
function wc_get_order($id) {
    must($id === 4201, 'Unexpected order lookup');
    return $GLOBALS['fixtureOrder'];
}
class FixtureAjaxExit extends RuntimeException {
    public $payload;
    public function __construct($payload) { parent::__construct('Mock wp_send_json'); $this->payload=$payload; }
}
function wp_send_json($payload, $status=null) { throw new FixtureAjaxExit($payload); }
function wp_die(...$args) { throw new RuntimeException('Unexpected wp_die'); }
function wp_mail(...$args) { throw new RuntimeException('Email is forbidden'); }
class WP_Error {}
class WC_Shipping_Method {
    public $id, $method_title, $method_description, $title, $enabled, $instance_id, $supports;
    public $settings = [], $form_fields = [];
    public function get_option($key, $fallback = false) { return $GLOBALS['fixtureSettings'][$key] ?? $fallback; }
    public function init_settings() { $this->settings = $GLOBALS['fixtureSettings']; }
}
class WC_Product_Simple {
    public function get_weight() { return '0.5'; }
    public function get_length() { return '25'; }
    public function get_width() { return '15'; }
    public function get_height() { return '4'; }
    public function get_price() { return '1250.25'; }
    public function get_name() { return 'Fixture textile'; }
    public function get_id() { return 8001; }
    public function get_tax_class() { return ''; }
    public function get_sku() { return 'FIX-SKU-01'; }
}
class WC_Order_Item_Product {
    public function get_product() { return new WC_Product_Simple(); }
    public function get_quantity() { return 2; }
}
class WC_Order_Item_Shipping {
    public function get_method_id() { return 'fivepost_shipping_method'; }
    public function get_total() { return '200.00'; }
    public function get_total_tax() { return '50.00'; }
}
class WC_Tax {
    public static function get_base_tax_rates($class) { return [['rate'=>20]]; }
}
class FixtureOrder {
    public $meta = ['_fivepost_point_id'=>FIX_POINT], $saveCount = 0, $number = '4201';
    public function get_order_number() { return $this->number; }
    public function get_total() { return '2650.50'; } // deliberate 100 RUB discount
    public function get_meta($key) { return $this->meta[$key] ?? ''; }
    public function get_items($type = 'line_item') {
        return $type === 'shipping' ? [new WC_Order_Item_Shipping()] : [new WC_Order_Item_Product()];
    }
    public function get_address() {
        return ['city'=>'Fixture city','state'=>'FIX','postcode'=>'000000','address_1'=>'Fixture address','country'=>'RU'];
    }
    public function update_meta_data($key, $value) { $this->meta[$key] = $value; }
    public function save() { ++$this->saveCount; }
}
class FixtureDb {
    public $base_prefix = 'fixture_', $pointExists = true;
    public function get_results($sql) {
        must(strpos($sql, 'fixture_fivepost_tarifs') !== false, 'Unexpected DB query');
        return [];
    }
    public function prepare($sql, ...$args) { return [$sql, $args]; }
    public function get_row($prepared) {
        [$sql, $args] = $prepared;
        if (strpos($sql, 'fixture_fivepost_warehouses') !== false) {
            same($args, [2], 'Warehouse ID');
            return (object)['warehouse_id'=>2, 'partner_location_id'=>FIX_WAREHOUSE];
        }
        if (strpos($sql, 'fixture_fivepost_pickup_points') !== false) {
            same($args, [FIX_POINT], 'Point ID from order metadata');
            return $this->pointExists ? (object)[
                'id'=>FIX_POINT, 'cash_allowed'=>'1', 'card_allowed'=>'1',
                'max_cell_height'=>'400','max_cell_length'=>'610','max_cell_width'=>'360','max_weight'=>'15000000',
                'ext_status'=>'ACTIVE'
            ] : null;
        }
        throw new RuntimeException('Unexpected DB lookup');
    }
}
class FixtureHeaders { public function getAll() { return []; } }

// The ONLY adapter transport; strictly rejects everything outside the fixture.
// No real network function is called, even on failure. Never return credentials.
function wp_remote_request($url, $args) {
    $parts = parse_url($url);
    must(($parts['scheme']??'') === 'https' && ($parts['host']??'') === 'api-preprod-omni.x5.ru', 'Non-fixture URL refused');
    must(($args['method']??'') === 'POST', 'Non-POST refused');
    $path = $parts['path'] ?? '';
    $GLOBALS['fixtureCalls'][] = $path;
    if ($path === '/jwt-generate-claims/rs256/1') {
        $body = ['status'=>'OK','jwt'=>'fixture-token-not-real'];
    } elseif ($path === '/api/v3/orders') {
        $GLOBALS['fixtureWire'] = $args['body']; // actual native SDK JSON
        $sender = $GLOBALS['fixtureExpectedSender']; // independent response fixture
        $body = [[
            'created'=>true, 'orderId'=>FIX_ORDER, 'senderOrderId'=>$sender,
            'cargoes'=>[['cargoId'=>FIX_CARGO,'senderCargoId'=>$sender,'barcode'=>'FIXTURE0001']],
            'errors'=>[]
        ]];
    } else {
        throw new RuntimeException('Unexpected endpoint: '.$path);
    }
    return ['response'=>['code'=>200,'message'=>'OK'],'headers'=>new FixtureHeaders(),
        'body'=>json_encode($body, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)];
}
function expected_body($ptype, $sender) {
    $types = ['0'=>'PREPAYMENT','1'=>'CASH','2'=>'CASHLESS'];
    return ['partnerOrders'=>[[
        'senderOrderId'=>$sender,'clientOrderId'=>$sender,'brandName'=>'Fixture brand',
        'clientName'=>'Fixture Buyer','clientPhone'=>'+79000000000','clientEmail'=>'buyer@example.invalid',
        'senderLocation'=>FIX_WAREHOUSE,'receiverLocation'=>FIX_POINT,'undeliverableOption'=>'RETURN',
        'cargoes'=>[[
            'senderCargoId'=>$sender,'height'=>100,'length'=>305,'width'=>200,
            'weight'=>1250000,'price'=>2500.5,'currency'=>'RUB',
            'productValues'=>[['name'=>'Fixture textile','value'=>2,'price'=>1250.25,'currency'=>'RUB','vat'=>20,'vendorCode'=>'FIX-SKU-01']]
        ]],
        'cost'=>[
            'deliveryCost'=>250,'deliveryCostCurrency'=>'RUB','prepaymentSum'=>$ptype==='0'?2650.5:0,
            'paymentValue'=>$ptype==='0'?0:2750.5,'paymentCurrency'=>'RUB','paymentType'=>$types[$ptype],
            'price'=>2500.5,'priceCurrency'=>'RUB'
        ]
    ]]];
}
function run_case($name, $ptype, $number, $sender, $weight='1.25', $pointExists=true) {
    global $wpdb;
    $wpdb = new FixtureDb();
    $wpdb->pointExists = $pointExists;
    $GLOBALS['fixtureOrder'] = $order = new FixtureOrder();
    $order->number = $number;
    $GLOBALS['fixtureExpectedSender'] = $sender;
    $GLOBALS['fixtureCalls'] = [];
    $GLOBALS['fixtureWire'] = null;
    // Exact native admin form keys; all values are synthetic.
    $_POST = ['action'=>'five_post_send_order','form'=>[
        'order_id'=>'4201','first_name'=>'Fixture','last_name'=>'Buyer','phone'=>'+79000000000',
        'email'=>'buyer@example.invalid','type'=>'individual','legal_name'=>'',
        'package_weight'=>$weight,'package_length'=>'30.5','package_width'=>'20','package_height'=>'10',
        'from_place'=>'','ptype'=>$ptype,'wh'=>'2'
    ]];
    $response = null;
    try {
        \WordPress\Fivepost\Fivepost_WP::getInstance()->actionWpAjaxFivepostSendOrder();
    } catch (FixtureAjaxExit $e) { $response = $e->payload; }
    must(is_array($response), 'Native handler failed to return JSON');
    if ($weight !== '1.25' || !$pointExists) {
        same($response['type']??null, 'error', 'Native rejection');
        same($GLOBALS['fixtureCalls'], [], 'No transport even simulated for rejected PVZ');
        same($GLOBALS['fixtureWire'], null, 'No shipment JSON for rejected PVZ');
        same($order->saveCount, 0, 'No mock save on rejection');
        same($order->meta, ['_fivepost_point_id'=>FIX_POINT], 'No metadata changes');
        return ['case'=>$name,'result'=>'PASS','native_response'=>$response];
    }
    same($GLOBALS['fixtureCalls'], ['/jwt-generate-claims/rs256/1','/api/v3/orders'], 'Native endpoints');
    must(is_string($GLOBALS['fixtureWire']), 'No captured wire body');
    $actual = json_decode($GLOBALS['fixtureWire'], true, 512, JSON_THROW_ON_ERROR);
    $expected = expected_body($ptype, $sender);
    same($actual, $expected, 'JSON body independent oracle');
    same($response['type']??null, 'success', 'Simulated native response');
    same($order->saveCount, 1, 'One in-memory save only');
    same($order->meta['_fivepost_order_id']??null, FIX_ORDER, 'Stored API order ID');
    same($order->meta['_fivepost_sender_order_id']??null, $sender, 'Stored sender ID');
    same($order->meta['_fivepost_order_cargoes']??null,
        serialize([['id'=>FIX_CARGO,'snd'=>$sender,'bc'=>'FIXTURE0001']]), 'Stored serialized cargoes');
    same($order->meta['_fivepost_order_paytype']??null, ['0'=>'Bill','1'=>'Cash','2'=>'Card'][$ptype], 'Stored pay type');
    must(!empty($order->meta['_fivepost_sender_order_id_time']), 'Stored time missing');
    return ['case'=>$name,'result'=>'PASS','actual_json'=>$actual,'expected_json'=>$expected,'mock_metadata'=>$order->meta];
}
try {
    $root = realpath($argv[1]);
    must($root !== false && is_dir($root), 'Invalid extracted module directory');
    $hashes = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $p) {
        if ($p->isFile() && substr($p->getFilename(), -4) === '.php') {
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($p->getPathname(), strlen($root)+1));
            $hashes[$relative] = hash_file('sha256', $p->getPathname());
        }
    }
    ksort($hashes, SORT_STRING);
    $manifest = '';
    foreach ($hashes as $name=>$digest) $manifest .= $name."\0".$digest."\n";
    same(count($hashes), 198, 'Vendor PHP files');
    same(hash('sha256',$manifest), 'fa5d45ee4b28199fb8055a8136b99cc3cbe7ad97628d65d69a13c6c756b69ccf', 'Vendor PHP tree SHA256');
    define('FIVEPOST_PLUGIN_DIR', $root.DIRECTORY_SEPARATOR);
    define('FIVEPOST_LIB_NAMESPACE', 'Ipol\\Fivepost');
    define('FIVEPOST_NAMESPACE', 'WordPress\\Fivepost');
    $GLOBALS['fixtureSettings'] = [
        'api_key'=>'fixture-key-not-real','api_wtype'=>'TEST','partner_number'=>'1234','sender_brand'=>'Fixture brand',
        'unclaimed_orders'=>'mode1','en_send_track_msg'=>'no','enabled'=>'yes'
    ];
    require $root.'/autoload.php';
    require $root.'/classes/fivepost-wp.class.php';
    $results = [];
    $results[] = run_case('prepayment-discount','0','4201',FIX_SENDER);
    $results[] = run_case('cash','1','4201',FIX_SENDER);
    $results[] = run_case('cashless','2','4201',FIX_SENDER);
    $results[] = run_case('display-order-number-differs-from-id','0','9021',FIX_ALT_SENDER);
    $results[] = run_case('overweight-rejected','0','4201',FIX_SENDER,'15.001');
    $results[] = run_case('missing-point-rejected','0','4201',FIX_SENDER,'1.25',false);
    echo json_encode(['status'=>'PASS','external_http'=>0,'actual_orders'=>0,'cases'=>$results],
        JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: ".$e->getMessage()." at ".$e->getFile().":".$e->getLine()."\n");
    exit(1);
}
