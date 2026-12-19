<?php
require_once __DIR__.'/single-scan-vendor.php';
$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
function reject($f,$code){try{$f();}catch(DomainException $e){ck($e->getMessage()===$code,$code);return;}throw new RuntimeException('expected '.$code);}
$t=1800000000;
$id='12345678-0000-0000-0000-000000000001';
$rate=['zone'=>'3','rateType'=>'HUB Moscow','rateCurrency'=>'RUB','rateValue'=>250,'rateExtraValue'=>10,'vat'=>22,'rateValueWithVat'=>305,'rateExtraValueWithVat'=>12.2,'extraField'=>'preserve'];
$hours=[['day'=>'MONDAY','opensAt'=>'09:00','closesAt'=>'21:00','extra'=>'preserve']];
$p=['id'=>$id,'fullAddress'=>'Казань, "магазин"','address'=>['city'=>'Казань','region'=>'Татарстан','lat'=>55.12345678,'lng'=>49.12345678],
    'cellLimits'=>['maxCellWidth'=>300,'maxCellHeight'=>500,'maxCellLength'=>400,'maxWeight'=>15000000],
    'rate'=>[$rate],'workHours'=>$hours,'extStatus'=>'ACTIVE','cardAllowed'=>true];
$r=lls1_vendor_row($p,$t);
ck(array_keys($r)===lls1_vendor_columns(),'exact columns');
ck($r['gabs_hash']===0&&$r['is_active']===1,'native flags');
ck($r['max_weight']===15000000&&$r['max_cell_width']===500&&$r['max_cell_height']===400&&$r['max_cell_length']===300,'units and sorted dimensions');
ck($r['full_address']==='Казань, магазин','address cleanup');
ck(json_decode($r['rates'],true)===[$rate]&&json_decode($r['work_hours'],true)===$hours,'full JSON');
ck($r['date_sync']===gmdate('Y-m-d H:i:s',$t),'actual timestamp');
$proof=lls1_vendor_source($p);
ck($proof===lls1_vendor_projection($r),'source matches row');
ck($proof===lls1_vendor_projection(lls1_vendor_row($p,$t+86400)),'date-independent');
$other=$rate;$other['extraField']='changed';
ck(llsd_fingerprint($proof)!==llsd_fingerprint(lls1_vendor_projection(array_replace($r,['rates'=>json_encode([$other])]))),'detect full JSON change');
ck(lls1_vendor_tariff_names([$rate,$rate])===['HUB Moscow'],'unique tariff names');
reject(fn()=>lls1_vendor_row(array_replace($p,['rate'=>[]]),$t),'VENDOR_NO_RATES');
reject(fn()=>lls1_vendor_tariff_names([array_replace($rate,['rateType'=>"bad\nname"])]),'VENDOR_TARIFF_NAME');
echo "$n VENDOR PASS\n";
