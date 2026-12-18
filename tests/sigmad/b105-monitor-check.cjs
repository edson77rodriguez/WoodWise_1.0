const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const ui=fs.readFileSync('resources/views/analysis/partials/b10-estimates-ui.blade.php','utf8');
const ctx={els:{inspectorEstimates:null},document:{getElementById:()=>null}};
vm.createContext(ctx);vm.runInContext(ui+'\nglobalThis.monitor=B105Monitor;',ctx);const m=ctx.monitor;
let n=0;function check(name,fn){fn();n++;console.log('OK '+name);}
check('duración real',()=>{assert.equal(m.duration(102),'1 min 42 s');assert.equal(m.duration(null),'—');});
check('guardado verificado prevalece',()=>assert.equal(m.mode({state:'pending'},true).label,'Guardado'));
check('registro aún no verificado',()=>assert.equal(m.mode({state:'completed',record_present:true},false).label,'Registro disponible'));
check('completado sin registro',()=>assert.equal(m.mode({state:'completed'},false).label,'Verificar resultado'));
check('pendiente prolongado',()=>assert.match(m.mode({state:'pending',waiting_long:true},false).note,/Espera prolongada/));
check('reintento diferido',()=>assert.equal(m.mode({state:'pending',delayed:true},false).label,'Reintento programado'));
check('reserva vencida',()=>assert.match(m.mode({state:'running',lease_expired:true},false).note,/venció/));
check('fallo y estado desconocido',()=>{assert.equal(m.mode({state:'failed'},false).label,'No completada');assert.equal(m.mode({state:'weird'},false).label,'Estado desconocido');});
check('sin pulso no significa apagado',()=>assert.match(m.worker(null).detail,/no se acredita/));
check('pulso reciente no certifica cron',()=>assert.match(m.worker({age_seconds:5,phase:'started'}).detail,/No certifica/));
check('pulso antiguo',()=>assert.equal(m.worker({age_seconds:300}).label,'Sin señal reciente'));
check('error saneado',()=>assert.equal(m.error('<script>'),'') );
check('GET sin reenvío ni recarga automática',()=>{assert.match(ui,/method:'GET',credentials:'same-origin'/);assert.match(ui,/setInterval\(\(\)=>load\(\),15000\)/);assert.match(ui,/if\(checkApi\)url.searchParams.set\('probe','1'\)/);assert.equal((ui.match(/location\.reload\(/g)||[]).length,1);});
console.log('B105_MONITOR_JS_OK '+n+'/13');
