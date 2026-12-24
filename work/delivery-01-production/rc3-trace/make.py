from pathlib import Path
import sys,json,re
here=Path(__file__).resolve().parent
sys.path.insert(0,str(here.parent/'rc3'))
import delta
from delta import once,build,sha,checkout,loader
def generate():
    base=build.assemble()
    base.update(delta.delta(base))
    c=base[checkout].decode()
    g=base[loader].decode()
    if sha(base[checkout])!='f0e0a7c1ea69b63ed75d0e32f97c73f7cd8355b7d320fc674bae4bd39d94959a' or sha(base[loader])!='8eb5099d4fd329257608d315db6a68162d71b695a00909525e3c15f1c146bb5f':raise ValueError('not installed RC3')
    codes=sorted(set(re.findall(r"llsd_fail\('([A-Z0-9_]+)'\)",c+''.join(v.decode() for k,v in base.items() if k.endswith('.php') and k.startswith('private/release/')))))
    obs=(here/'observer.inc').read_text().replace('/*LOCAL_CODES*/',','.join(map(repr,codes)))
    g=once(g,'// Remains active',obs+'// Remains active')
    g=once(g,"    foreach($rates as $rate)if($rate->get_method_id()", """    if(isset($GLOBALS['llp_diag']))try{
        $GLOBALS['llp_diag']['sales']=(llp_config()['sales']??null)===true;
        $GLOBALS['llp_diag']['scope']=defined('LLP_PREFIX')&&llp_scope();
        $GLOBALS['llp_diag']['adapter']=function_exists('llra_active')&&llra_active();
    }catch(Throwable $ignored){}
    foreach($rates as $rate)if($rate->get_method_id()""")
    c=once(c,"    if($failed||","    $stage='entry';\n    if($failed||")
    c=once(c,"defined('LLSD_ROLLBACK_HOLD'))return null;", """defined('LLSD_ROLLBACK_HOLD')){if(!$failed&&isset($GLOBALS['llp_diag']))llp_diag_failure('entry');return null;}""")
    for start,name in [('$db=lls1_wp_db();','db'),('llp_review_lock($db);','lock'),("$r=$db->execute_query('SELECT IS_USED_LOCK", 'ownership'),('$settings=lls1_wp_settings();','settings'),('lls1_wp_old_stopped($db);','legacy'),('$raw=$wpdb->get_var','state'),('$policy=lls1_wp_policy_for_source','policy'),("$p=$s['published'];",'fingerprint'),("$db->query('SET TRANSACTION",'transaction'),('(new Lls1AtomicPublisher','live')]:
        c=once(c,start,"$stage='"+name+"';"+start)
    c=once(c,"if(!$policy['allow'])return null;", """if(!$policy['allow']){
            if(isset($GLOBALS['llp_diag']))llp_diag_failure(($s['published']['source']??null)===$settings['binding']?'policy':'source');
            return null;
        }""")
    c=once(c,'$proved=$identity;',"""$proved=$identity;
            if(isset($GLOBALS['llp_diag']))llp_diag_event('verified@'.llp_diag_ms());""")
    c=once(c,'catch(Throwable $e){$failed=true;',"""catch(Throwable $e){if(isset($GLOBALS['llp_diag']))llp_diag_failure($stage,$e);$failed=true;""")
    g=once(g,sha(base[checkout]),sha(c.encode()))
    out={checkout:c.encode(),loader:g.encode()}
    out['TRACE.json']=(json.dumps({k:{'before':sha(base[k]),'after':sha(v)} for k,v in out.items()},indent=2)+'\n').encode()
    return out
if __name__=='__main__':
    dest=Path(sys.argv[1])
    raw=build.pack(generate())
    dest.write_bytes(raw)
    dest.with_suffix('.sha256').write_text(sha(raw)+'  '+dest.name+'\n')
    print(sha(raw),dest.name)
