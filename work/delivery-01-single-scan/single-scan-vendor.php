<?php
/** 5Post 1.0.12 writer mapping, based on the Configurator's source review.
 * Reuses the existing semantic projection. No hooks, SQL or network.
 * Full rates and workHours are retained; dates are actual UTC write times.
 * Exact string storage and schema remain an actual staging acceptance gate.
 */
require_once __DIR__.'/single-scan-core.php';
require_once __DIR__.'/../delivery-01-sync-manual/sync-projection.php';

function lls1_vendor_columns(): array {
    return ['id','full_address','address_country','address_city','address_city_type',
        'address_region','address_region_type','address_zip_code','address_street','address_house',
        'address_building','name','partner_name','type','timezone','phone','additional',
        'metro_station','last_mile_warehouse_id','last_mile_warehouse_name','latitude','longitude',
        'work_hours','return_allowed','locality_fias_code','ext_status','max_cell_width',
        'max_cell_height','max_cell_length','max_weight','cash_allowed','card_allowed',
        'loyalty_allowed','delivery_sl','rates','gabs_hash','is_active','date_sync'];
}
function lls1_vendor_json($v): string {
    if(!llsd_list($v)) llsd_fail('VENDOR_JSON');
    $s=json_encode($v,JSON_THROW_ON_ERROR);
    if(strlen($s)>65535) llsd_fail('VENDOR_JSON_SIZE');
    return $s;
}
function lls1_vendor_row($p,int $now): array {
    if($now<=0||!is_array($p)) llsd_fail('VENDOR_ROW');
    $rates=$p['rate']??null;
    if($rates===null||$rates===[]) llsd_fail('VENDOR_NO_RATES');
    $r=llsd_source_projection($p);
    // Convert canonical single-precision coordinates back to their exact numeric
    // value. This is equivalent to native six-decimal rounding then FLOAT.
    foreach(['latitude','longitude'] as $k)$r[$k]=unpack('G',hex2bin($r[$k]))[1];
    $r['rates']=lls1_vendor_json($rates);
    $r['work_hours']=lls1_vendor_json($p['workHours']??[]);
    $r['gabs_hash']=0;$r['is_active']=1;$r['date_sync']=gmdate('Y-m-d H:i:s',$now);
    $out=[];foreach(lls1_vendor_columns() as $c){if(!array_key_exists($c,$r))llsd_fail('VENDOR_COLUMN');$out[$c]=$r[$c];}
    return $out;
}
function lls1_vendor_projection($row): array {
    $p=llsd_db_projection($row);
    // Keep every original JSON field, not just the previously selected fields.
    foreach(['rates','work_hours'] as $k) {
        if(!is_string($row[$k]??null)||strlen($row[$k])>65535)llsd_fail('VENDOR_JSON_SIZE');
        $v=json_decode($row[$k],true,64,JSON_THROW_ON_ERROR);
        if(!llsd_list($v))llsd_fail('VENDOR_JSON');
        $p[$k.'_full']=$v;
    }
    $p['gabs_hash']=llsd_uint($row['gabs_hash']??null);
    $p['is_active']=1;
    return $p;
}
function lls1_vendor_source($point): array {
    // The timestamp is deliberately excluded from the effective projection.
    return lls1_vendor_projection(lls1_vendor_row($point,1));
}
function lls1_vendor_tariff_names($rates): array {
    llsd_rates_projection($rates);
    $names=[];
    foreach($rates as $rate){
        $n=$rate['rateType'];
        if(!is_string($n)||$n===''||strlen($n)>255||trim($n)!==$n||preg_match('/[\x00-\x1f\x7f]/',$n))llsd_fail('VENDOR_TARIFF_NAME');
        $names[$n]=true;
    }
    return array_keys($names);
}
