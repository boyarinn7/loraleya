<?php
/** SB-D04 draft: bounded page/DB evidence, not a WordPress plugin or success authority. */

function llsd_fail($code) { throw new DomainException($code); }
function llsd_uuid($id) {
    if (!is_string($id) || !preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/iD',$id)) llsd_fail('UUID_INVALID');
    return strtolower($id);
}
function llsd_list($a) { return is_array($a) && ($a===[] || array_keys($a)===range(0,count($a)-1)); }
function llsd_canonical($value) {
    if (is_array($value)) {
        if (!llsd_list($value)) ksort($value,SORT_STRING);
        foreach ($value as &$item) $item=llsd_canonical($item);
        unset($item); return $value;
    }
    if (is_null($value)||is_bool($value)||is_string($value)||is_int($value)||(is_float($value)&&is_finite($value))) return $value;
    llsd_fail('PROJECTION_INVALID');
}
function llsd_fingerprint($value) {
    return hash('sha256',json_encode(llsd_canonical($value),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION));
}
function llsd_manifest_new($page_size,$started) {
    if (!is_int($page_size)||$page_size<1||$page_size>1000||!is_int($started)||$started<=0) llsd_fail('MANIFEST_CONFIG');
    return ['schema'=>1,'started'=>$started,'page_size'=>$page_size,'next'=>0,'total_pages'=>null,
        'total_elements'=>null,'seen'=>[],'expected'=>[],'last'=>false];
}

/* $page is decoded from the actual response; $project is the vetted semantic
 * mapper for the installed vendor version. No raw bearer, API key, or body is
 * retained. Provider snapshot consistency must be established separately. */
function llsd_manifest_page($m,$requested,$page,$project) {
    if (!is_array($m)||($m['schema']??null)!==1||!is_array($page)||!is_callable($project)
        ||!is_int($requested)||$requested!==$m['next']||$m['last']) llsd_fail('PAGE_SEQUENCE');
    foreach (['number','totalPages','totalElements','numberOfElements'] as $k)
        if (!is_int($page[$k]??null)||$page[$k]<0) llsd_fail('PAGE_FIELDS');
    $size=$m['page_size'];$total=$page['totalElements'];$pages=$page['totalPages'];
    // Empty/unbounded directories cannot establish availability in this release.
    if ($total<1||$total>250000||$pages!==intdiv($total+$size-1,$size)||$requested>=$pages
        ||$page['number']!==$requested||($page['first']??null)!==($requested===0)
        ||($page['last']??null)!==($requested===$pages-1)) llsd_fail('PAGE_BOUNDARY');
    if (($m['total_pages']!==null&&$m['total_pages']!==$pages)||($m['total_elements']!==null&&$m['total_elements']!==$total)) llsd_fail('PAGE_TOTAL_CHANGED');
    $content=$page['content']??null;$count=min($size,$total-$requested*$size);
    if (!llsd_list($content)||count($content)!==$count||$page['numberOfElements']!==$count) llsd_fail('PAGE_COUNT');
    foreach ($content as $point) {
        if (!is_array($point)) llsd_fail('POINT_INVALID');
        $id=llsd_uuid($point['id']??null);
        if (isset($m['seen'][$id])) llsd_fail('POINT_DUPLICATE');
        $m['seen'][$id]=llsd_fingerprint($point);
        // Vendor skips entries with no rates. Still include them in the source
        // UUID inventory; they must not be left as active rows in the DB.
        $rates=$point['rate']??null;
        if ($rates===null||$rates===[]) continue;
        if (!llsd_list($rates)) llsd_fail('POINT_RATES_INVALID');
        $expected=$project($point);
        if (!is_array($expected)||$expected===[]||llsd_uuid($expected['id']??null)!==$id) llsd_fail('PROJECT_INVALID');
        $m['expected'][$id]=llsd_fingerprint($expected);
    }
    $m['total_pages']=$pages;$m['total_elements']=$total;
    $m['next']=$requested+1;$m['last']=$page['last'];
    return $m;
}
function llsd_manifest_ready($m) {
    return is_array($m)&&($m['schema']??null)===1&&($m['last']??null)===true
        &&$m['next']===$m['total_pages']&&count($m['seen'])===$m['total_elements']&&count($m['expected'])>0;
}

/* $rows must cover ALL is_active=1 rows, not just ext_status=ACTIVE.
 * Runtime normalizes DB fields into the same projection and converts each
 * date_sync using a verified timezone. No source/DB data is modified here. */
function llsd_manifest_db_evidence($m,$rows,$ended) {
    if (!llsd_manifest_ready($m)||!is_iterable($rows)||!is_int($ended)||$ended<$m['started']) llsd_fail('CYCLE_INCOMPLETE');
    $seen=[];
    foreach ($rows as $row) {
        if (!is_array($row)||!is_array($row['projection']??null)) llsd_fail('DB_ROW_INVALID');
        $id=llsd_uuid($row['projection']['id']??null);$sync=$row['date_sync_utc']??null;
        if (isset($seen[$id])||!isset($m['expected'][$id])) llsd_fail('DB_EXTRA_OR_DUPLICATE');
        if (!is_int($sync)||$sync<$m['started']||$sync>$ended) llsd_fail('DB_SYNC_DATE');
        if (!hash_equals($m['expected'][$id],llsd_fingerprint($row['projection']))) llsd_fail('DB_FIELDS_MISMATCH');
        $seen[$id]=true;
    }
    if (count($seen)!==count($m['expected'])) llsd_fail('DB_MISSING');
    return ['pages'=>$m['total_pages'],'source_count'=>$m['total_elements'],'active_count'=>count($seen),
        'source_digest'=>llsd_fingerprint($m['seen']),'active_digest'=>llsd_fingerprint($m['expected']),
        'pages_and_db_match'=>true];
}
