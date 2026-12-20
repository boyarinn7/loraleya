<?php
/** Plugin Name: LoraLeya A1 — temporary staging v1 recovery
 * REVIEW ONLY. Install only beside the exact existing maintenance hold,
 * after authorized exclusion of conflicting refresh initiators.
 * No automatic DB writes, no API requests, no order operations.
 */

function lla1_scope(): bool {
    if (!defined('ABSPATH') || !defined('WPMU_PLUGIN_DIR') || !isset($GLOBALS['wpdb'])) return false;
    $wpdb = $GLOBALS['wpdb'];
    return rtrim(home_url('/'),'/') === 'https://loraleya.ru/test'
        && rtrim(site_url('/'),'/') === 'https://loraleya.ru/test'
        && substr(rtrim(str_replace('\\','/',ABSPATH),'/'),-5) === '/test'
        && $wpdb->base_prefix === 'wpstg0_' && $wpdb->options === 'wpstg0_options'
        && realpath(WPMU_PLUGIN_DIR) === realpath(__DIR__)
        && realpath(ABSPATH . 'wp-content/mu-plugins') === realpath(__DIR__);
}

function lla1_fail(string $code): void { throw new DomainException($code); }
function lla1_block_legacy(): void {
    wp_send_json_error(['code'=>'V1_RECOVERY_HOLD'],503);
}

function lla1_ready(): void {
    if (!lla1_scope() || !defined('LLSD_ROLLBACK_HOLD') || LLSD_ROLLBACK_HOLD !== true)
        lla1_fail('HOLD_NOT_ACTIVE');
    $hashes = [
        'lora-delivery-sync-rollback-hold.php'=>'51b2e71cad2232e40bc80d897c72644bcc8e5efae52c520166418fbf602f74b9',
        'lora-delivery-sync-loader.php'=>'703d8f6616a376fdf15ae18564f6229b7018f59f75a3425f396dfd0f5ad42548',
        'lora-delivery-order-guard.php'=>'cccc69b026da9c5687cd5ffd1b11db4645b9c9e1550870157ec4e534c6527c24',
        'loraleya-5post-test-guard.php'=>'b15a3c04bbb216dbf6b76717d0ad6636e9aa0e5b9ed08fbe124c8ede9df288f0',
        'lora-delivery-sync/sync-wordpress.php'=>'a37f75cc2c278b9abec123885237ad9f3312b4dea55a240f6bc74074c61f2471',
        'lora-delivery-sync/sync-cycle.php'=>'be22cb3c5ef5e86320a72c6ad8dd249304fefbf7000fc101112179f122e135da',
        'lora-delivery-sync/sync-state-db.php'=>'372637f65264be2c3b28bbc0589e0d57db7f83dbc2f81d87a42874d82ca5f42e',
    ];
    foreach ($hashes as $name=>$sha) {
        $p=__DIR__.'/'.$name;
        if (!is_file($p) || !is_readable($p) || !hash_equals($sha,(string)hash_file('sha256',$p)))
            lla1_fail('BASELINE_MISMATCH');
    }
    foreach (['llsd_state','llsd_mutex','llsd_mutex_held','llsd_admin_release','llsd_mutex_name',
              'llsd_cycle_abandon','llsd_token','llsd_cron_quiescent','llsd_paths_ready',
              'lora5_guard_allowed','llodg_verify'] as $fn) {
        if (!function_exists($fn)) lla1_fail('V1_RUNTIME_MISSING');
    }
    foreach (['llsd_begin','llsd_step','five_post_force_renew_points'] as $action) {
        if (has_action('wp_ajax_'.$action,'lla1_block_legacy') !== PHP_INT_MIN)
            lla1_fail('V1_ENTRY_NOT_HELD');
    }
    if (!llsd_cron_quiescent() || llsd_paths_ready()
        || has_action('woocommerce_checkout_create_order','llodg_before_save') !== PHP_INT_MAX
        || has_action('woocommerce_after_checkout_validation','llodg_validate') !== PHP_INT_MAX)
        lla1_fail('CONFLICTING_RUNTIME');
}

/* Explicit JSON null is required; absent/null SQL result or non-null reservation
 * is not authorization. Snapshot digest binds the operator confirmation. */
function lla1_transition(array $prior, string $expected, string $revision): array {
    $raw=$prior['raw']??null;
    $s=$prior['state']??null;
    if (!is_string($raw) || !is_array($s) || json_decode($raw,true,32,JSON_THROW_ON_ERROR)!==$s
        || ($s['schema']??null)!==1 || !llsd_token($s['revision']??null)
        || !llsd_token($s['cycle']??null) || ($s['phase']??null)!=='UPDATING')
        lla1_fail('V1_STATE_NOT_ELIGIBLE');
    if (!array_key_exists('inflight',$s) || $s['inflight'] !== null)
        lla1_fail('V1_INFLIGHT_NOT_PROVEN_EMPTY');
    if (!llsd_token($expected) || !hash_equals(hash('sha256',$raw),$expected))
        lla1_fail('V1_SNAPSHOT_CHANGED');
    if (!llsd_token($revision) || hash_equals($s['revision'],$revision))
        lla1_fail('V1_REVISION_INVALID');
    // Call only from the locked, authorized maintenance path below, never to
    // clear a reservation. The proof is targeted exclusion of v1 initiators,
    // a held writer mutex and an explicit null claim, NOT full PHP drain.
    $next=llsd_cycle_abandon($s,$s['cycle'],null,true);
    $next['revision']=$revision;
    return $next;
}

function lla1_option_index($wpdb): bool {
    $rows=$wpdb->get_results('SHOW INDEX FROM `wpstg0_options`',ARRAY_A);
    if ($wpdb->last_error || !is_array($rows)) return false;
    $keys=[];
    foreach ($rows as $r) {
        if ((string)($r['Non_unique']??'')==='0') $keys[$r['Key_name']??''][]=$r;
    }
    foreach ($keys as $parts) {
        if (count($parts)===1 && ($parts[0]['Column_name']??null)==='option_name'
            && (string)($parts[0]['Seq_in_index']??'')==='1'
            && array_key_exists('Sub_part',$parts[0]) && $parts[0]['Sub_part']===null) return true;
    }
    return false;
}

/* Same v1 mutex name and existing raw-byte CAS contract. In addition the SQL
 * predicate checks lock ownership on the actual UPDATE connection, so a wpdb
 * reconnect cannot make an unlocked write. Never retry an unknown result. */
function lla1_commit_locked($wpdb, array $prior, string $expected, string $revision): void {
    if (!llsd_mutex_held()) lla1_fail('V1_MUTEX_NOT_HELD');
    $next=lla1_transition($prior,$expected,$revision);
    if (!lla1_option_index($wpdb)) lla1_fail('V1_OPTION_INDEX_UNVERIFIED');
    $json=json_encode($next,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    $sql=$wpdb->prepare(
        "UPDATE `wpstg0_options` SET option_value=%s WHERE option_name='ll_delivery_sync_state_v1' "
        ."AND BINARY option_value=BINARY %s AND IS_USED_LOCK(%s)=CONNECTION_ID()",
        $json,$prior['raw'],llsd_mutex_name()
    );
    if (!is_string($sql) || !llsd_mutex_held()) lla1_fail('V1_MUTEX_NOT_HELD');
    $affected=$wpdb->query($sql);
    if ($wpdb->last_error || $affected !== 1) lla1_fail('V1_CAS_NOT_CONFIRMED');
    $after=llsd_state();
    if (!llsd_mutex_held() || ($after['raw']??null)!==$json)
        lla1_fail('V1_RESULT_UNKNOWN');
}

function lla1_can_manage(): bool {
    return current_user_can('manage_options') && current_user_can('manage_woocommerce');
}
function lla1_code(Throwable $e): string {
    return $e instanceof DomainException && preg_match('/\A[A-Z0-9_]{1,60}\z/D',$e->getMessage())
        ? $e->getMessage() : 'V1_RECOVERY_ERROR';
}
function lla1_page(): void {
    if (!lla1_can_manage()) wp_die('ACCESS_DENIED','', ['response'=>403]);
    echo '<div class="wrap"><h1>Завершение v1 — только test</h1>';
    try {
        lla1_ready();
        $prior=llsd_state();
        $s=$prior['state']??null;
        $phase=is_array($s)?($s['phase']??'UNKNOWN'):'UNKNOWN';
        $empty=is_array($s)&&array_key_exists('inflight',$s)&&$s['inflight']===null;
        echo '<p>PHASE: '.esc_html(is_string($phase)?$phase:'UNKNOWN')
            .'; INFLIGHT_EXPLICIT_NULL: '.($empty?'YES':'NO').'</p>';
        if ($phase==='FAILED' && $empty && ($s['stage']??null)==='STOPPED') {
            echo '<p>V1_STOPPED. Hold остаётся активным. Не запускать обновление.</p>';
        } elseif ($phase==='UPDATING' && $empty && is_string($prior['raw']??null)) {
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
            echo '<input type="hidden" name="action" value="lla1_v1_abandon">';
            echo '<input type="hidden" name="snapshot" value="'.esc_attr(hash('sha256',$prior['raw'])).'">';
            wp_nonce_field('lla1_v1_abandon');
            echo '<label><input type="checkbox" name="conflicts_excluded" value="yes" required> '
                .'Старые вкладки обновления закрыты; никто не запускает старый цикл из других источников; '
                .'операция отдельно допущена для test.</label>';
            echo '<p><button class="button button-primary" type="submit">Завершить v1 один раз</button></p></form>';
        } else {
            echo '<p>HOLD: состояние не позволяет завершение.</p>';
        }
    } catch (Throwable $e) { echo '<p>HOLD: '.esc_html(lla1_code($e)).'</p>'; }
    echo '</div>';
}

function lla1_post(): void {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !lla1_can_manage())
        wp_die('ACCESS_DENIED','',['response'=>403]);
    check_admin_referer('lla1_v1_abandon');
    $digest=$_POST['snapshot']??null;
    if (($_POST['conflicts_excluded']??null)!=='yes' || !is_string($digest))
        wp_die('V1_CONFLICT_EXCLUSION_REQUIRED','',['response'=>409]);
    try {
        lla1_ready();
        if (!llsd_mutex()) lla1_fail('V1_MUTEX_BUSY');
        try {
            lla1_ready();
            lla1_commit_locked($GLOBALS['wpdb'],llsd_state(),$digest,bin2hex(random_bytes(32)));
        } finally { llsd_admin_release(); }
    } catch (Throwable $e) { wp_die(esc_html(lla1_code($e)),'HOLD',['response'=>409,'back_link'=>true]); }
    wp_safe_redirect(admin_url('tools.php?page=lla1-v1-recovery'),303);
    exit;
}

// Hooks only on exact staging; no DB write or execution of the recovery on load.
if (!lla1_scope()) return;
foreach (['llsd_begin','llsd_step','five_post_force_renew_points'] as $action)
    add_action('wp_ajax_'.$action,'lla1_block_legacy',PHP_INT_MIN);
add_action('admin_menu',static function(){
    if (lla1_can_manage()) add_management_page('Завершение v1','Завершение v1','manage_options','lla1-v1-recovery','lla1_page');
});
add_action('admin_post_lla1_v1_abandon','lla1_post');
