// Same FIAS alone is insufficient: the directory also reports Сосенкое п with this ID.
function llr2loc_moscow_name($s) {
    return in_array(llr2loc_normal($s),['москва','москва г','москва город'],true);
}
function llr2loc_moscow($a) {
    if(strtolower($a['locality_fias_code'])!=='0c5b2444-70a0-4932-980c-b4dc0d3f02b5'
        ||!llr2loc_moscow_name($a['address_city'])
        ||!in_array(llr2loc_normal($a['address_region']),['москва','москва город'],true))return false;
    foreach(['address_city_type','address_region_type'] as $k)
        if(!in_array(llr2loc_normal($a[$k]),['','г','г.','город'],true))return false;
    return true;
}
