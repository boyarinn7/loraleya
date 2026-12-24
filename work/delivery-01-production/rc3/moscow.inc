// Only the two city spellings in the federal city. Retain the FIAS ID in
// every comparison. Never map a Moscow Oblast locality to Moscow city.
function llr2loc_moscow_name($s) {
    return in_array(llr2loc_normal($s),['москва','москва город'],true);
}
function llr2loc_moscow($a) {
    $id=strtolower($a['locality_fias_code']);
    if(!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$id)
        ||$id==='00000000-0000-0000-0000-000000000000'
        ||!llr2loc_moscow_name($a['address_city'])||!llr2loc_moscow_name($a['address_region']))return false;
    foreach(['address_city_type','address_region_type'] as $k)
        if(!in_array(llr2loc_normal($a[$k]),['','г','г.','город'],true))return false;
    return true;
}
