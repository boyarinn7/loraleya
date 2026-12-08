<?php
/** LoraLeya staging-only change 01. Delete this installer after verification. */
require_once __DIR__ . '/wp-load.php';
nocache_headers();
if (!is_user_logged_in() || !current_user_can('manage_options') || !current_user_can('edit_themes')) {
    status_header(403); exit('Forbidden: log in to the test WordPress as administrator.');
}
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
$old = '<div class="eyebrow">Жаккардовая сервировка стола &middot; Сделано в России</div>';
$new = '<div class="eyebrow">Жаккардовая сервировка стола &middot; Шторы</div>';
$baseline = '370c278e4ea4092f277575ef3c1a025ece446119bb76a5ad47a2e50ae066929b';
function ll01_assert($test, $message) { if (!$test) { throw new RuntimeException($message); } }
function ll01_line($k, $v) { echo esc_html($k . '=' . $v) . "\n"; }
echo '<!doctype html><html lang="ru"><meta charset="utf-8"><title>LoraLeya — тест 01</title><body style="font:16px system-ui;max-width:950px;margin:40px auto;padding:16px"><h1>LoraLeya — тест 01</h1>';
try {
    $root = realpath(__DIR__);
    ll01_assert(rtrim(home_url(), '/') === 'https://loraleya.ru/test' && rtrim(site_url(), '/') === 'https://loraleya.ru/test', 'Not the expected staging URL');
    ll01_assert($root && basename($root) === 'test' && realpath(ABSPATH) === $root, 'Unexpected WordPress root');
    $dir = $root . '/wp-content/themes/loraleya';
    ll01_assert(get_stylesheet() === 'loraleya' && realpath(get_stylesheet_directory()) === $dir && realpath($dir) === $dir, 'Unexpected theme directory');
    $file = $dir . '/front-page.php';
    $prod = dirname($root) . '/wp-content/themes/loraleya/front-page.php';
    ll01_assert(is_file(dirname($root) . '/wp-load.php') && is_file($prod) && is_file($file) && realpath($file) === $file && realpath($prod) !== $file, 'Cannot establish separation from production candidate');
    $s = stat($file); $p = stat($prod);
    ll01_assert($s && $p && ($s['dev'] !== $p['dev'] || $s['ino'] !== $p['ino']), 'Shared physical file');
    ll01_assert(is_writable($file) && is_writable($dir), 'Test file or directory not writable');
    $before = file_get_contents($file);
    $prodhash = hash_file('sha256', $prod);
    ll01_assert(is_string($before) && is_string($prodhash), 'Read failed');
    $hash = hash('sha256', $before);
    $original = $hash === $baseline && substr_count($before, $old) === 1 && substr_count($before, $new) === 0;
    $changed = substr_count($before, $new) === 1 && substr_count($before, $old) === 0 && hash('sha256', str_replace($new, $old, $before)) === $baseline;
    ll01_assert($original || $changed, 'Source differs from diagnostic baseline; no write performed');
    $action = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_admin_referer('lora_step_01');
        $action = isset($_POST['operation']) && is_string($_POST['operation']) ? $_POST['operation'] : '';
        ll01_assert(in_array($action, ['apply','rollback'], true), 'Invalid operation');
    }
    $result = $changed ? 'ALREADY_APPLIED' : 'READY';
    if (($action === 'apply' && $original) || ($action === 'rollback' && $changed)) {
        $after = $action === 'apply' ? str_replace($old, $new, $before) : str_replace($new, $old, $before);
        // A single literal text substitution, with the original permissions preserved.
        $tmp = tempnam($dir, '.lora01-');
        ll01_assert($tmp && dirname($tmp) === $dir, 'Temporary file creation failed');
        try {
            ll01_assert(file_put_contents($tmp, $after, LOCK_EX) === strlen($after), 'Temporary file write failed');
            ll01_assert(chmod($tmp, $s['mode'] & 0777), 'Permission preservation failed');
            ll01_assert(hash_file('sha256', $tmp) === hash('sha256', $after), 'Temporary file verification failed');
            clearstatcache(true, $file);
            ll01_assert(realpath($file) === $file && hash_file('sha256', $file) === $hash && hash_file('sha256', $prod) === $prodhash, 'Concurrent source change; refusing replacement');
            ll01_assert(rename($tmp, $file), 'Atomic replacement failed');
        } finally { if (is_file($tmp)) { unlink($tmp); } }
        if (function_exists('opcache_invalidate')) { @opcache_invalidate($file, true); }
        clearstatcache(true, $file);
        ll01_assert(hash_file('sha256', $file) === hash('sha256', $after), 'Readback failed');
        $changed = $action === 'apply';
        $result = $changed ? 'APPLIED' : 'ROLLED_BACK';
    }
    echo '<pre>';
    ll01_line('RESULT', $result);
    ll01_line('SITE', home_url('/'));
    ll01_line('FILE', 'wp-content/themes/loraleya/front-page.php');
    ll01_line('TEST_PRODUCTION_FILE_SEPARATION', 'PASS');
    ll01_line('BASELINE_SHA256', $baseline);
    ll01_line('CURRENT_SHA256', hash_file('sha256', $file));
    ll01_line('PRODUCTION_CANDIDATE_HASH_UNCHANGED', hash_file('sha256', $prod) === $prodhash ? 'PASS' : 'FAIL');
    ll01_line('DATABASE_WRITES_BY_INSTALLER', 'NONE');
    echo '</pre><form method="post">';
    wp_nonce_field('lora_step_01');
    echo $changed ? '<button name="operation" value="rollback">Вернуть исходную надпись</button>' : '<button name="operation" value="apply">Заменить надпись на «Шторы»</button>';
    echo '</form><p><a target="_blank" rel="noopener" href="' . esc_url(home_url('/')) . '">Открыть тестовую главную</a></p>';
} catch (Throwable $e) { echo '<pre>STOP: ' . esc_html($e->getMessage()) . '</pre>'; }
echo '</body></html>';
