<?php
/** Plugin Name: LoraLeya locality core (R2 development, staging only) */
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
    $rows=$wpdb->get_results($wpdb->prepare("SELECT $fields,id,is_active,ext_status,date_sync FROM `{$wpdb->base_prefix}fivepost_pickup_points` WHERE id=%s AND is_active=1 AND ext_status='ACTIVE' LIMIT 2",strtolower($uuid)),ARRAY_A);
    if ($wpdb->last_error||!is_array($rows)||count($rows)!==1) return null;
    return llr2loc_same($rows[0],$expected)?$rows[0]:null;
}
// Deliberately no AJAX endpoints or checkout hooks until the adapter integration is complete.
