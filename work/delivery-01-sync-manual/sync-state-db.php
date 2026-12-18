<?php
/** SB-D04 draft, dedicated state row via an isolated WordPress options table.
 * No registration, table creation, site writes, or calls at include time. */
require_once __DIR__.'/sync-cycle.php';
const LLSD_STATE_KEY='ll_delivery_sync_state_v1';

function llsd_db_table($wpdb) {
    $t=$wpdb->options??null;
    if (!is_string($t)||!preg_match('/\A[A-Za-z0-9_]+\z/D',$t)) llsd_fail('STATE_TABLE_INVALID');
    return '`'.$t.'`';
}
/* Intentionally bypass get_option()/object cache for this one state row. */
function llsd_db_read($wpdb) {
    $table=llsd_db_table($wpdb);
    $raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM $table WHERE option_name=%s",LLSD_STATE_KEY));
    if ($wpdb->last_error) llsd_fail('STATE_READ_ERROR');
    if ($raw===null) return ['raw'=>null,'state'=>null];
    if (!is_string($raw)) llsd_fail('STATE_ENTRY_INVALID');
    $decoded=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($decoded)||($decoded['schema']??null)!==1||!llsd_token($decoded['revision']??null)) llsd_fail('STATE_ENTRY_INVALID');
    return ['raw'=>$raw,'state'=>$decoded];
}
/* Atomic compare-and-swap against the exact row bytes. The standard unique
 * option_name constraint must be confirmed on each target before integration.
 * No automatic stale-lock timeout and no retry that bypasses ownership. */
function llsd_db_cas($wpdb,$prior,$next,$revision) {
    if (!is_array($prior)||!array_key_exists('raw',$prior)||!is_array($next)||($next['schema']??null)!==1||!llsd_token($revision)
        ||$revision===($prior['state']['revision']??null)) llsd_fail('STATE_WRITE_INVALID');
    $table=llsd_db_table($wpdb);$next['revision']=$revision;
    $json=json_encode($next,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    if ($prior['raw']===null) {
        // Unique key rejects a second first-writer; checked result must be 1.
        $sql=$wpdb->prepare("INSERT IGNORE INTO $table (option_name,option_value,autoload) VALUES (%s,%s,%s)",LLSD_STATE_KEY,$json,'no');
    } elseif (is_string($prior['raw'])) {
        $sql=$wpdb->prepare("UPDATE $table SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s",$json,LLSD_STATE_KEY,$prior['raw']);
    } else llsd_fail('STATE_WRITE_INVALID');
    $changed=$wpdb->query($sql);
    if ($wpdb->last_error||$changed!==1) return false;
    // Detect truncation or a malformed write before a caller is allowed to act.
    $read=llsd_db_read($wpdb);
    return $read['raw']===$json;
}
