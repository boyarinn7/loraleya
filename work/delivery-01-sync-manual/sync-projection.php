<?php
/** Version-scoped semantic projection of fields used by R3 and the native
 * 5Post calculator. Does not read/write the database or modify vendor code. */
require_once __DIR__.'/sync-manifest.php';

function llsd_text($v) {
    if (!is_string($v)||strlen($v)>8192||!preg_match('//u',$v)) llsd_fail('FIELD_TEXT');
    return $v;
}
function llsd_uint($v) {
    if (is_int($v)) { if ($v<0||$v>2147483647) llsd_fail('FIELD_INT'); return $v; }
    if (!is_string($v)||!preg_match('/\A[0-9]{1,10}\z/D',$v)||((float)$v)>2147483647) llsd_fail('FIELD_INT');
    return (int)$v;
}
function llsd_flag($v) {
    if ($v===true||$v===1||$v==='1') return 1;
    if ($v===false||$v===0||$v==='0') return 0;
    llsd_fail('FIELD_FLAG');
}
function llsd_amount($v) {
    if ($v===null) return null;
    if ((!is_int($v)&&!is_float($v)&&!is_string($v))||!is_numeric($v)||!is_finite((float)$v)) llsd_fail('FIELD_AMOUNT');
    return (float)$v;
}
function llsd_native_text($v,$address=false) {
    $v=llsd_text($v);
    // The 1.0.12 writer sanitizes addresses differently from identifier fields.
    // Apply the semantic projection to the SOURCE only; do not strip differences
    // from the actual DB row. Exact storage behavior remains a staging QA gate.
    if ($address) $v=str_replace(['"','|','\\'],'',$v);
    return str_replace(["\r","\n"],'',addslashes($v));
}
function llsd_rates_projection($rates) {
    if (!llsd_list($rates)||!$rates) llsd_fail('FIELD_RATES');
    $out=[];
    foreach ($rates as $r) {
        if (!is_array($r)) llsd_fail('FIELD_RATE');
        $zone=$r['zone']??null;
        if (!is_string($zone)&&!is_int($zone)) llsd_fail('FIELD_ZONE');
        $zone=(string)$zone;
        if (!preg_match('/\A[0-9]{1,5}\z/D',$zone)) llsd_fail('FIELD_ZONE');
        $type=llsd_text($r['rateType']??null);$currency=llsd_text($r['rateCurrency']??null);
        if ($type===''||$currency==='') llsd_fail('FIELD_RATE');
        $x=['zone'=>$zone,'rateType'=>$type,'rateCurrency'=>$currency];
        foreach (['rateValue','rateExtraValue','vat','rateValueWithVat','rateExtraValueWithVat'] as $k) $x[$k]=llsd_amount($r[$k]??null);
        $out[]=$x;
    }
    return $out;
}
// The native writer uses %f (six decimal places) and MySQL FLOAT.
// DB queries promote FLOAT to DOUBLE to avoid display rounding.
function llsd_coordinate($v,$max,$source=false) {
    if ((!is_int($v)&&!is_float($v)&&!is_string($v))||!is_numeric($v)||!is_finite((float)$v)||abs((float)$v)>$max) llsd_fail('FIELD_COORDINATE');
    $n=(float)$v;if($source)$n=(float)sprintf('%.6F',$n);
    return bin2hex(pack('G',$n==0.0?0.0:$n));
}
function llsd_hours($v) {
    if (!llsd_list($v)) llsd_fail('FIELD_HOURS');
    $out=[];
    foreach($v as $h) {
        if(!is_array($h)||llsd_list($h))llsd_fail('FIELD_HOURS');
        $x=[];
        foreach(['day','opensAt','closesAt','timezone','timezoneOffset'] as $k){
            $field=$h[$k]??null;
            $x[$k]=$field===null?null:llsd_text($field);
        }
        $out[]=$x;
    }
    return $out;
}
function llsd_source_projection($p) {
    if (!is_array($p)) llsd_fail('POINT_INVALID');
    $a=$p['address']??[];$c=$p['cellLimits']??[];
    if (!is_array($a)||!is_array($c)) llsd_fail('FIELD_OBJECT');
    $r=['id'=>llsd_uuid($p['id']??null)];
    $r['full_address']=llsd_native_text($p['fullAddress']??'',true);
    foreach (['country'=>'country','city'=>'city','city_type'=>'cityType','region'=>'region','region_type'=>'regionType','zip_code'=>'zipCode','street'=>'street','house'=>'house','building'=>'building'] as $db=>$api)
        $r['address_'.$db]=llsd_native_text($a[$api]??'',true);
    foreach(['name'=>'name','partner_name'=>'partnerName','type'=>'type','timezone'=>'timezone','phone'=>'phone'] as $db=>$api)
        $r[$db]=llsd_native_text($p[$api]??'');
    $r['additional']=llsd_native_text($p['additional']??'',true);
    $r['metro_station']=llsd_native_text($a['metroStation']??'',true);
    $w=$p['lastMileWarehouse']??[];if(!is_array($w))llsd_fail('FIELD_OBJECT');
    $r['last_mile_warehouse_id']=llsd_native_text($w['id']??'',true);
    $r['last_mile_warehouse_name']=llsd_native_text($w['name']??'',true);
    $r['latitude']=llsd_coordinate($a['lat']??0,90,true);
    $r['longitude']=llsd_coordinate($a['lng']??0,180,true);
    $r['work_hours']=llsd_hours($p['workHours']??[]);
    $r['return_allowed']=llsd_flag($p['returnAllowed']??false);
    $r['locality_fias_code']=llsd_native_text($p['localityFiasCode']??'');
    $r['ext_status']=llsd_native_text($p['extStatus']??'');
    $dims=[];foreach (['maxCellWidth','maxCellHeight','maxCellLength'] as $k) $dims[]=llsd_uint($c[$k]??0);
    rsort($dims,SORT_NUMERIC);[$r['max_cell_width'],$r['max_cell_height'],$r['max_cell_length']]=$dims;
    $r['max_weight']=llsd_uint($c['maxWeight']??0);
    foreach (['cash','card','loyalty'] as $k) $r[$k.'_allowed']=llsd_flag($p[$k.'Allowed']??false);
    $sl=$p['deliverySL']??[];if (!llsd_list($sl)||($sl!==[]&&!is_array($sl[0]))) llsd_fail('FIELD_SL');
    $r['delivery_sl']=llsd_uint($sl[0]['Sl']??0);
    $r['rates']=llsd_rates_projection($p['rate']??null);
    return $r;
}
function llsd_db_projection($p) {
    if (!is_array($p)||llsd_flag($p['is_active']??null)!==1) llsd_fail('DB_ROW_NOT_ACTIVE');
    $r=['id'=>llsd_uuid($p['id']??null)];
    foreach (['full_address','address_country','address_city','address_city_type','address_region','address_region_type','locality_fias_code','ext_status','address_zip_code','address_street','address_house','address_building','name','partner_name','type','timezone','phone','additional','metro_station','last_mile_warehouse_id','last_mile_warehouse_name'] as $k)
        $r[$k]=llsd_text($p[$k]??null);
    foreach (['max_cell_width','max_cell_height','max_cell_length','max_weight','delivery_sl'] as $k) $r[$k]=llsd_uint($p[$k]??null);
    foreach (['cash','card','loyalty'] as $k) $r[$k.'_allowed']=llsd_flag($p[$k.'_allowed']??null);
    $r['latitude']=llsd_coordinate($p['latitude']??null,90);
    $r['longitude']=llsd_coordinate($p['longitude']??null,180);
    $r['work_hours']=llsd_hours(json_decode(llsd_text($p['work_hours']??null),true,64,JSON_THROW_ON_ERROR));
    $r['return_allowed']=llsd_flag($p['return_allowed']??null);
    $r['rates']=llsd_rates_projection(json_decode(llsd_text($p['rates']??null),true,64,JSON_THROW_ON_ERROR));
    return $r;
}
