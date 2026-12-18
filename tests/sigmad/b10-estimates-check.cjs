const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const map=fs.readFileSync('resources/views/analysis/map.blade.php','utf8');
const forms=fs.readFileSync('resources/views/analysis/partials/b08-requests.blade.php','utf8');
const ui=fs.readFileSync('resources/views/analysis/partials/b10-estimates-ui.blade.php','utf8');
let n=0;function check(name,fn){fn();n++;console.log('OK '+name);}
function setup({width=1440,collapsed=false,flash=false,hash='',panelExists=true}={}){
 const node=()=>({events:{},addEventListener(k,f){this.events[k]=f},click(){this.events.click?.()}});
 const quick=node(),link=node(),result=node(),refresh=node(),calls=[];
 const panel=panelExists?{dataset:{openOnLoad:flash?'1':'0'},querySelectorAll(){return [result]}}:null;
 const els={inspectorEstimates:panel,rightPanel:{},workspace:{classList:{contains:()=>collapsed}},collapseInspector:{click:()=>calls.push('expand')}};
 const window={innerWidth:width,history:{replaceState:(...args)=>calls.push(args[2])},location:{hash,pathname:'/map',search:'?a=1',reload:()=>calls.push('reload')}};
 const document={getElementById:id=>({'b104-estimate-open':quick,'b104-refresh':refresh}[id]||null),querySelectorAll:()=>[link]};
 vm.runInNewContext(ui,{els,window,document,openDrawer:()=>calls.push('drawer'),activateInspectorTab:t=>calls.push(t)});
 return {quick,link,result,refresh,calls};
}
check('single existing request partial',()=>assert.equal((map.match(/@include\('analysis.partials.b08-requests'/g)||[]).length,1));
check('authenticated POST contract unchanged',()=>{assert.match(forms,/method="POST" action="\{\{ route\('analysis.b08.request'/);assert.match(forms,/@csrf/);assert.match(forms,/name="mode" value="\{\{ \$mode \}\}"/);assert.match(forms,/name="consent" value="1" required/);});
check('both modes and explicit consent',()=>{assert.match(forms,/ESCENARIO_HIPOTETICO/);assert.match(forms,/ESTRICTO/);assert.match(forms,/Autorizo el escenario hipotético/);});
check('request guard and state branches',()=>{assert.match(forms,/\$b104CanRequest = !empty\(\$b08Requests\['available'\]\) && empty\(\$b08\['error'\]\)/);assert.match(forms,/@if\(\$saved\)/);assert.match(forms,/in_array\(\$state,\['pending','running'\],true\)/);assert.match(forms,/\$state==='completed'/);});
check('desktop shortcut',()=>{const x=setup();x.quick.click();assert.deepEqual(x.calls,['estimates']);});
check('collapsed inspector opens',()=>{const x=setup({collapsed:true});x.quick.click();assert.deepEqual(x.calls,['expand','estimates']);});
check('mobile drawer opens',()=>{const x=setup({width:390});x.quick.click();assert.deepEqual(x.calls,['drawer','estimates']);});
check('analysis shortcut',()=>{const x=setup();x.link.click();x.result.click();assert.deepEqual(x.calls,['estimates','analysis']);});
check('flash opens estimates',()=>{assert.deepEqual(setup({flash:true}).calls,['estimates']);});
check('refresh preserves panel',()=>{const x=setup();x.refresh.click();assert.deepEqual(x.calls,['#estimaciones','reload']);assert.deepEqual(setup({hash:'#estimaciones'}).calls,['/map?a=1','estimates']);});
check('old maps without estimates panel',()=>{const x=setup({panelExists:false});x.quick.click();assert.deepEqual(x.calls,[]);});
console.log('B10_ESTIMATES_OK '+n+'/11');
