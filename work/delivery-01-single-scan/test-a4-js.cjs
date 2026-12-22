const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync(__dirname+'/single-scan-dispatch.php','utf8');
const script=source.split("<<<'HTML'\n<script>\n")[1].split('</script>')[0];
let click,filter,stopped=false,prevented=false;
const location=new URL('https://loraleya.ru/test/wp-admin/');
const document={addEventListener:(event,fn,capture)=>{assert.equal(event,'click');assert.ok(capture);click=fn}};
const window={jQuery:{ajaxPrefilter:fn=>filter=fn},alert:()=>{}};
vm.runInNewContext(script,{window,document,URL,URLSearchParams,location});
click({target:{closest:q=>q==='#send-order'},preventDefault:()=>prevented=true,stopImmediatePropagation:()=>stopped=true});
assert.ok(stopped&&prevented);
const root='/wp-admin/admin-ajax.php',test='/test'+root;
function blocked(url,data){
    let result=false;
    filter({url},{data},{abort:()=>result=true});
    return result;
}
assert.ok(blocked(root,{action:'five_post_send_order'}));
assert.ok(blocked(test,'action=five_post_send_order'));
assert.ok(blocked(root,'action=five_post_cancel_order'));
assert.ok(!blocked(test,'action=lls1_confirm_order'));
assert.ok(!blocked(root,'action=unrelated'));
assert.ok(!blocked(test,'action=five_post_get_order_status'));
if(process.argv[2]){
    const native=fs.readFileSync(process.argv[2],'utf8');
    const handler=native.split("on('click', '#send-order', function() {")[1].split("on('click', '#cancel-order'")[0];
    const url=handler.match(/url: '([^']+)'/)[1],action=handler.match(/action: '([^']+)'/)[1];
    assert.equal(url,root);assert.ok(blocked(url,{action}));
    console.log('Native 1.0.12 send URL and action blocked in mock');
}
console.log('A4 JS PASS');
