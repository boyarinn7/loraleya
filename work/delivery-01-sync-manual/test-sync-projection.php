<?php
require __DIR__.'/sync-projection.php';
$n=0;function check($ok,$label){global $n;if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(1);}++$n;echo "PASS $label\n";}
function rejects($fn,$code,$label){try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$label);return;}check(false,$label);}
$id='00000000-0000-0000-0000-000000000001';
$rate=['zone'=>3,'rateType'=>'HUB Moscow','rateCurrency'=>'RUB','rateValue'=>250,'rateExtraValue'=>10,'vat'=>22,'rateValueWithVat'=>305,'rateExtraValueWithVat'=>12.2];
$p=['id'=>$id,'fullAddress'=>'Казань, "магазин"','address'=>['country'=>'Россия','city'=>'Казань','cityType'=>'г','region'=>'Татарстан','regionType'=>'Респ'],
    'localityFiasCode'=>'FIAS','extStatus'=>'ACTIVE','cellLimits'=>['maxCellWidth'=>300,'maxCellHeight'=>400,'maxCellLength'=>500,'maxWeight'=>15000000],
    'cashAllowed'=>false,'cardAllowed'=>true,'loyaltyAllowed'=>false,'deliverySL'=>[['Sl'=>4]],'rate'=>[$rate]];
$db=['id'=>$id,'full_address'=>'Казань, магазин','address_country'=>'Россия','address_city'=>'Казань','address_city_type'=>'г','address_region'=>'Татарстан','address_region_type'=>'Респ',
 'locality_fias_code'=>'FIAS','ext_status'=>'ACTIVE','max_cell_width'=>'500','max_cell_height'=>'400','max_cell_length'=>'300','max_weight'=>'15000000',
 'cash_allowed'=>'0','card_allowed'=>'1','loyalty_allowed'=>'0','delivery_sl'=>'4','is_active'=>'1','rates'=>json_encode([$rate])];
$hours=[['day'=>'MONDAY','opensAt'=>'09:00','closesAt'=>'21:00','timezone'=>'Europe/Moscow','timezoneOffset'=>'+03:00']];
$p['address']['lat']=55.12345678;$p['address']['lng']=49.12345678;$p['workHours']=$hours;
$p['type']='POSTAMAT';$p['name']='Point';$p['returnAllowed']=true;
$db+=array_fill_keys(['address_zip_code','address_street','address_house','address_building','partner_name','timezone','phone','additional','metro_station','last_mile_warehouse_id','last_mile_warehouse_name'],'');
$db+=['type'=>'POSTAMAT','name'=>'Point','return_allowed'=>'1','latitude'=>unpack('G',pack('G',55.123457))[1],'longitude'=>unpack('G',pack('G',49.123457))[1],'work_hours'=>json_encode($hours)];
$expected=llsd_fingerprint(llsd_source_projection($p));
check($expected===llsd_fingerprint(llsd_db_projection($db)),'source and database semantic fields agree');
foreach (['address_region'=>'Москва','locality_fias_code'=>'OTHER','max_cell_width'=>'499','max_weight'=>'14999999','ext_status'=>'INACTIVE','full_address'=>'wrong','cash_allowed'=>'1','delivery_sl'=>'5','latitude'=>55.124,'longitude'=>49.124,'type'=>'OTHER','name'=>'Other','return_allowed'=>'0','address_street'=>'Other','last_mile_warehouse_id'=>'Other'] as $k=>$v) {
    check($expected!==llsd_fingerprint(llsd_db_projection(array_replace($db,[$k=>$v]))),'detect changed '.$k);
}
$bad=$rate;$bad['zone']=4;check($expected!==llsd_fingerprint(llsd_db_projection(array_replace($db,['rates'=>json_encode([$bad])]))),'detect changed zone');
$bad=$rate;$bad['rateValueWithVat']=304;check($expected!==llsd_fingerprint(llsd_db_projection(array_replace($db,['rates'=>json_encode([$bad])]))),'detect changed VAT-inclusive rate');
rejects(fn()=>llsd_db_projection(array_replace($db,['is_active'=>'0'])),'DB_ROW_NOT_ACTIVE','inactive DB row excluded');
rejects(fn()=>llsd_source_projection(array_replace($p,['rate'=>[['zone'=>[]]]])),'FIELD_ZONE','malformed zone fails closed');
rejects(fn()=>llsd_db_projection(array_replace($db,['max_weight'=>'-1'])),'FIELD_INT','invalid weight fails closed');
$changed=$hours;$changed[0]['closesAt']='20:00';
check($expected!==llsd_fingerprint(llsd_db_projection(array_replace($db,['work_hours'=>json_encode($changed)]))),'detect changed work hours');
rejects(fn()=>llsd_db_projection(array_replace($db,['latitude'=>'91'])),'FIELD_COORDINATE','invalid latitude denied');
rejects(fn()=>llsd_db_projection(array_replace($db,['work_hours'=>'[123]'])),'FIELD_HOURS','invalid work hours denied');
echo "TOTAL $n PASS\n";
