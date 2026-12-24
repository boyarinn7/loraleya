from pathlib import Path
import sys,json
here=Path(__file__).resolve().parent
sys.path.insert(0,str(here.parent/'rc3'))
import delta
from delta import once,build,sha,checkout,loader,adapter
def generate():
    base=delta.delta(build.assemble())
    expected=['f0e0a7c1ea69b63ed75d0e32f97c73f7cd8355b7d320fc674bae4bd39d94959a',
              '979d7a194ea2c8d508badd884c031fcff176a4ce1cb204436d99b939d0a00af5',
              '8eb5099d4fd329257608d315db6a68162d71b695a00909525e3c15f1c146bb5f']
    if [sha(base[k]) for k in (checkout,adapter,loader)]!=expected:raise ValueError('not restored RC3')
    c=base[checkout].decode()
    c=c[:c.index('// Only a classic recalculation')]+(here/'review.inc').read_text()
    c=once(c,'function lls1_checkout_context(bool $release=false)', 'function lls1_checkout_context(bool $release=false,bool $reserveOnly=false)')
    c=once(c,"        $r=$db->execute_query('SELECT IS_USED_LOCK", """        if($reserveOnly)return null;
        $r=$db->execute_query('SELECT IS_USED_LOCK""")
    s=base[adapter].decode()
    s=once(s,'</style>',""".llra-pending .woocommerce-checkout-payment,.llra-pending .order-total,.llra-pending .woocommerce-shipping-methods .amount{display:none!important}
</style>""")
    s=once(s,'function beginReview(){', (here/'retry.js').read_text()+'function beginReview(){')
    s=once(s,' if(!active()||!selected)return;', """ stopRetry();
 if(!active()){cancelRetry();return;}
 retryButton.hidden=true;""")
    s=once(s,'function invalidate(){','function invalidate(){\n cancelRetry();')
    s=once(s,' wasActive=false;cancel();',' cancelRetry();wasActive=false;cancel();')
    s=once(s,"on('updated_checkout',()=>{", """on('updated_checkout',(_,data)=>{
 if(data&&typeof data.llra_retry==='string'){retryReview(data.llra_retry);return;}
 const fresh=byId('llra-review-receipt');
 if(active()&&pending&&fresh?.dataset.llraEpoch!==epoch.value)return;
 cancelRetry();""")
    g=base[loader].decode()
    out={checkout:c.encode(),adapter:s.encode()}
    for k,v in out.items():g=once(g,sha(base[k]),sha(v))
    out[loader]=g.encode()
    out['REVIEW.json']=(json.dumps({k:{'before':sha(base[k]),'after':sha(v)} for k,v in out.items()},indent=2)+'\n').encode()
    return out
if __name__=='__main__':
    dest=Path(sys.argv[1])
    raw=build.pack(generate())
    dest.write_bytes(raw)
    dest.with_suffix('.sha256').write_text(sha(raw)+'  '+dest.name+'\n')
    print(sha(raw),dest.name)
