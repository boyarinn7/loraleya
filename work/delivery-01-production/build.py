"""Reproducible production candidate. Run from a checkout containing BASE.json sources."""
from pathlib import Path
import hashlib,json,zipfile,io,re
D=Path(__file__).resolve().parent
base=json.loads((D/'BASE.json').read_text())
def sha(b):return hashlib.sha256(b).hexdigest()
def cut(s,a,b,new):
    start=s.index(a); end=s.index(b,start+len(a))
    return s[:start]+new+s[end:]
def prod(n,s):
    if n.startswith('lora-delivery-'):
        s="<?php\ndefined('LLP_BOUND') || exit;\n"+s.split("'wpstg0_') return;",1)[1]
    if n=='single-scan-wordpress.php':
        s=cut(s,'function lls1_wp_scope','function lls1_wp_lock_name',"""function lls1_wp_scope(): bool {return llp_scope();}
""")
        s=cut(s,'function lls1_wp_cron_safe','function lls1_wp_settings',"""function lls1_wp_cron_safe(): bool {global $wp_filter;
    $name='five_post_every_minute_event';
    $callbacks=$wp_filter[$name]->callbacks??[];
    return count($callbacks)===1&&count($callbacks[PHP_INT_MIN]??[])===1&&has_action($name,'llp_stop_native_refresh')===PHP_INT_MIN;}
""")
        s=s.replace("!function_exists('lora5_guard_allowed')","function_exists('lora5_guard_allowed')")
        s=cut(s,"    $guard=WPMU_PLUGIN_DIR","    $v=\\WordPress","")
        s=s.replace("STAGING_GUARD_MODE","PRODUCTION_API_MODE")
        s=s.replace("$action==='setup'){","$action==='setup'){\n            llsd_fail('USE_PRIVATE_MIGRATION');")
        s=cut(s,"            // Explicit setup only","        if($action==='status')","        }\n")
        s=s.replace("    $settings=lls1_wp_settings();$db=lls1_wp_db();$lock=lls1_wp_lock_name();","    if($action!=='status'&&!llp_enabled('directory'))llsd_fail('DIRECTORY_HOLD');\n    $settings=lls1_wp_settings();$db=lls1_wp_db();$lock=lls1_wp_lock_name();")
    if n=='single-scan-candidate.php':s=s.replace("($prefix!=='lls1test_'&&$size!==1000)","$size!==1000")
    if n=='single-scan-dispatch.php':
        s=s.replace("'decision'=>$decision];","'decision'=>$decision,'revision'=>$revision];")
        s=cut(s,'function lls1_dispatch_early()', 'function lls1_dispatch_is_order_route','')
        s=cut(s,'function lls1_dispatch_http_hold(', 'function lls1_dispatch_nonce_script()', "require_once __DIR__.'/bridge.php';\n")
        s=s.replace("    add_action('admin_head','lls1_dispatch_test_stop');","")
        s=s.replace("return lls1_dispatch_context(wc_get_order($form['order_id']),$raw);","return lls1_dispatch_context(llp_order($form['order_id']),$raw);")
    if n=='single-scan-dispatch-inputs.php':
        s=s.replace(",'https://api-preprod-omni.x5.ru/api/v3/orders'","")
    if n=='single-scan-checkout.php':
        s=cut(s,'function lls1_checkout_context()', '    if($failed||', (D/'checkout-release.inc').read_text())
        s=cut(s,'            register_shutdown_function(static function()use($db)', '        }\n        $r=$db->execute_query', '')
        s=s.replace('if($db instanceof mysqli){try{$db->rollback();}catch(Throwable $ignored){}}return null;', 'llp_checkout_release();return null;')
        s=s.replace("if($failed||!lls1_wp_scope()", "if($failed||!llp_enabled('sales')||!lls1_wp_scope()")
        s=s.replace("!llp_enabled('sales')||!lls1_wp_scope()", "(!llp_enabled('sales')&&!(PHP_SAPI==='cli'&&defined('LLP_JOB')&&LLP_JOB==='proof'))||!lls1_wp_scope()")
    if n=='single-scan-notice.php':
        s=s.replace(",'SIMULATED'","")
        s=cut(s,'function lls1_notice_tick()', 'function lls1_notice_status()', '')
        s=s[:s.index('function lls1_notice_register()')]+"function lls1_notice_register(): void {}\n"
        s=s.replace("'STAGING_SUPPRESSED'","'CHECK_PRIVATE_JOB'")
    if n=='single-scan-admin.php':
        s=s.replace('el("setup").disabled=busy||state!==null;', 'el("setup").hidden=true;')
    if n=='single-scan-yookassa.php':
        s=s.replace("YOOKASSA_VERSION!=='2.17.3'", "YOOKASSA_VERSION!=='2.18.0'")
        s=s.replace('        $before=llsd_fingerprint($ctx);','        $before=llsd_fingerprint($ctx);\n        llp_checkout_release();')
        s=s.replace("||$wpdb->prefix==='wpstg0_'","||!llp_scope()")
        s=s.replace(',?callable $fixture=null','').replace("        if($fixture!==null&&(PHP_SAPI!=='cli'||defined('ABSPATH')))return $manual;",'').replace("($fixture??'lls1_yk_wp_receipt')(","lls1_yk_wp_receipt(")
    s=s.replace("!in_array($prefix,['wpstg0_','lls1test_'],true)","$prefix!==LLP_PREFIX")
    s=s.replace("'|wpstg0_'","'|'.LLP_PREFIX").replace("'wpstg0_'","LLP_PREFIX")
    s=s.replace("'SELECT tname FROM wpstg0_fivepost_tarifs WHERE tarif_id=?'", "'SELECT tname FROM '.LLP_PREFIX.'fivepost_tarifs WHERE tarif_id=?'")
    s=s.replace("FROM wpstg0_", 'FROM ".LLP_PREFIX."')
    assert all(x not in s for x in ('wpstg0_', 'lls1test_', 'loraleya.ru/test','LLS1_A4_SIMULATION')),n
    s=re.sub(r'\A<\?php\s*/\*\*.*?\*/','<?php',s,count=1,flags=re.S)
    s=s.replace(' * Actual staging sender remains unconditionally denied.','').replace(' * HTTP hook. On a real site no result can lift STAGING_SEND_DISABLED.','')
    return s
def assemble():
    out={}
    for path,h in base['files'].items():
        raw=(D.parents[1]/path).read_bytes()
        if hashlib.sha1(b'blob '+str(len(raw)).encode()+b'\0'+raw).hexdigest()!=h:raise ValueError(path)
        n=Path(path).name
        if n=='a4-notice-cli.php':continue
        rel='delivery-01-sync-manual/' if n.startswith('sync-') else 'delivery-01-single-scan/'
        out[rel+n]=prod(n,raw.decode()).encode()
    out['delivery-01-single-scan/bridge.php']=(D/'bridge.php').read_bytes()
    out['migration.php']=(D/'migration.php').read_bytes()
    hashes={name:sha(content) for name,content in sorted(out.items())}
    loader=(D/'loader.php.in').read_text().replace('/*HASHES*/',',\n'.join("    '%s'=>'%s'"%(k,v) for k,v in hashes.items()))
    guard=(D/'store-api.php').read_text()
    loader=loader.replace('/*STORE_GUARD*/',guard[guard.index("if(!function_exists('llp_store_api_guard'))"):])
    f={'private/release/'+k:v for k,v in out.items()}
    f['mu-plugins/00-lora-5post-guard.php']=guard.encode()
    f['mu-plugins/00-lora-5post-production.php']=loader.encode()
    for name in ['job.php','profile.example.json','notice.sh']:
        f['private/'+name]=(D/name).read_bytes()
    f['BASE.json']=(D/'BASE.json').read_bytes()
    f['INSTALL.md']=(D/'INSTALL.md').read_bytes()
    f['MANIFEST.json']=(json.dumps({'base':base['commit'],'status':'REVIEW_ONLY_PRODUCTION_HOLD','files':{n:sha(b) for n,b in sorted(f.items())}},indent=2)+'\n').encode()
    return f
def pack(f):
    b=io.BytesIO()
    with zipfile.ZipFile(b,'w') as z:
        for n,v in sorted(f.items()):
            i=zipfile.ZipInfo(n,(2026,12,23,0,0,0));i.compress_type=zipfile.ZIP_DEFLATED;i.external_attr=0o100600<<16
            z.writestr(i,v)
    return b.getvalue()
if __name__=='__main__':
    import sys
    f=assemble();z=pack(f)
    if z!=pack(assemble()):raise ValueError('Non reproducible')
    with zipfile.ZipFile(io.BytesIO(z)) as a:
        if any(a.read(n)!=b for n,b in f.items()):raise ValueError('Archive mismatch')
    p=Path(sys.argv[1]);p.write_bytes(z)
    p.with_suffix('.sha256').write_text(sha(z)+'  '+p.name+'\n')
    print(len(f)-1,'files + manifest',sha(z))
