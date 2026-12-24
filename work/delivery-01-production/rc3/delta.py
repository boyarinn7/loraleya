"""Generate a four-file upgrade from the exact published RC2 tree."""
from pathlib import Path
import sys,json,zipfile,io
here=Path(__file__).resolve().parent
sys.path.insert(0,str(here.parent))
import build
sha=build.sha
base='e2bd9954955aacb888ffd7d3cb1735dcd9764502'
loader='mu-plugins/00-lora-5post-production.php'
adapter='private/release/delivery-01-single-scan/lora-delivery-locality-adapter.php'
checkout='private/release/delivery-01-single-scan/single-scan-checkout.php'
manifest='private/release/delivery-01-sync-manual/sync-manifest.php'
def once(s,old,new):
    if s.count(old)!=1:raise ValueError(old)
    return s.replace(old,new)
def delta(rc2):
    if sha(rc2['MANIFEST.json'])!='859cb3d6588b022a3c2bd6eeacfa3bc844e3a79910f3d9588f88bc827eccd4bf':raise ValueError('Wrong RC2 inputs')
    s=rc2[manifest].decode()
    s=build.cut(s,'function llsd_fingerprint(', 'function llsd_manifest_new(', (here/'precision.inc').read_text())
    out={manifest:s.encode()}
    s=rc2[adapter].decode()
    sig='function llr2loc_identity($row) {'
    s=once(s,sig,(here/'moscow.inc').read_text()+sig)
    key="    return llr2loc_normal($out['address_city'])"
    s=once(s,key,"""    if(llr2loc_moscow($out)){
        $out['address_city']=$out['address_region']='Москва';
        $out['address_city_type']=$out['address_region_type']='город';
        $out['locality_fias_code']=strtolower($out['locality_fias_code']);
    }
"""+key)
    s=once(s,'$wanted=llr2loc_normal($input);',"$wanted=llr2loc_moscow_name($input)?'москва':llr2loc_normal($input);")
    s=once(s,'$q=llr2loc_normal($input);',"$q=llr2loc_moscow_name($input)?'москва':llr2loc_normal($input);")
    s=once(s,"    $result['suggestions']=array_values(array_filter(array_map('llr2loc_identity',$rows)));","""    $result['suggestions']=[];
    foreach($rows as $row){
        $a=llr2loc_identity($row);
        if($a!==null&&!in_array($a,$result['suggestions'],true))$result['suggestions'][]=$a;
    }""")
    key='    return llr2loc_identity($a)!==null &&'
    s=once(s,key,"""    $checked=llr2loc_identity($a);
    if($checked&&llr2loc_moscow($checked))return llr2loc_moscow_name($city)&&in_array(llr2loc_normal($state),['москва','москва город'],true);
"""+key)
    s=once(s,"    $q=$rate->get_meta_data()['_llra_confirmed']??null;", "    $q=llra_stored_quote($rate->get_meta_data()['_llra_confirmed']??null);")
    s=once(s,"    $fragments['#llra-review-receipt']=", """    $confirmed=$ready&&llodg_verify($data);
    $price=$confirmed?(string)(int)WC()->cart->get_shipping_total():'';
    $fragments['#llra-review-receipt']=""")
    s=once(s, """hidden data-llra-epoch="'.""", """hidden data-llra-price="'.$price.'" data-llra-confirmed="'.($confirmed?'1':'0').'" data-llra-epoch="'.""")
    s=once(s,"if(row&&row.dataset.lluiStatus==='confirmed')msg.textContent='Регион: '+selected.region+'.';", """if(receipt.dataset.llraConfirmed==='1'){
  msg.textContent='Регион: '+selected.region+'.';
  if(!row||row.dataset.lluiStatus!=='confirmed')msg.textContent+=receipt.dataset.llraPrice==='0'?' Доставка бесплатно.':' Доставка '+receipt.dataset.llraPrice+' ₽.';
 }""")
    out[adapter]=(s+"\n"+(here/'rate.inc').read_text()+"\n"+(here/'payment.inc').read_text()).encode()
    s=rc2[checkout].decode()
    s=once(s,"$q=$rate->get_meta_data()['_llra_confirmed']??null;", "$q=llra_stored_quote($rate->get_meta_data()['_llra_confirmed']??null);")
    s=once(s,"($m['_llra_confirmed']['lls1_context']??null)===$context", "(llra_stored_quote($m['_llra_confirmed']??null)['lls1_context']??null)===$context")
    s=once(s,'$db=lls1_wp_db();lls1_wp_get_lock($db,lls1_wp_publication_lock());','$db=lls1_wp_db();llp_review_lock($db);')
    out[checkout]=(s+"\n"+(here/'review-lock.inc').read_text()).encode()
    guard=rc2[loader].decode()
    for path,b in out.items():
        guard=once(guard,sha(rc2[path]),sha(b))
    out[loader]=guard.encode()
    out['DELTA.json']=(json.dumps({'from':base,'order':list(out),'files':{p:{'before':sha(rc2[p]),'after':sha(b)} for p,b in out.items()}},indent=2)+'\n').encode()
    out['RC3.md']=(here/'RC3.md').read_bytes()
    return out
if __name__=='__main__':
    dest=Path(sys.argv[1])
    old=build.assemble()
    changed=delta(old)
    packed=build.pack(changed)
    if packed!=build.pack(delta(build.assemble())):raise ValueError('inconsistent build')
    with zipfile.ZipFile(io.BytesIO(packed)) as z:
        if any(z.read(p)!=b for p,b in changed.items()):raise ValueError('archive')
    dest.write_bytes(packed)
    dest.with_suffix('.sha256').write_text(sha(packed)+'  '+dest.name+'\n')
    print(sha(packed),dest.name)
