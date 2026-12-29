import assert from 'node:assert/strict';
import fs from 'node:fs';

const source=fs.readFileSync(new URL('../app.js',import.meta.url),'utf8');
const binding=source.slice(source.indexOf('function bindOverdueChequeSelection'), source.indexOf('accountingPage=function(){\n const cheques=accountingCheques(),filters'));
const selectAll={}, boxes=[0,1,2].map(index=>({dataset:{overdueCheque:String(index)},checked:false})), remove={}, count={};
const toolbar={isConnected:true,querySelector:key=>({'#selectAllOverdueCheques':selectAll,'#removeOverdueCheques':remove,'#overdueSelectedCount':count}[key])};
const view={querySelector:()=>toolbar,querySelectorAll:()=>boxes};
let confirmed=false, requests=[], renders=0;
const run=Function('view','confirm','apiRequest','accountingPage','showToast',`let chequeArchive=[];const remoteMode=true;${binding};return bindOverdueChequeSelection;`)(
  view,()=>confirmed,async (path,options)=>{requests.push({path,...JSON.parse(options.body)});return {archive:[],removed:requests.at(-1).cheques.length};},()=>renders++,()=>{}
);
const cheques=[{id:11,chequeNumber:'C11',dueDate:'2026-11-30'},{id:22,chequeNumber:'C22',dueDate:'2026-11-22'},{id:33,chequeNumber:'C33',dueDate:'2026-11-21'}];
run(cheques);
assert.equal(remove.disabled,true);
boxes[0].checked=true;
boxes[0].onchange();
assert.equal(count.textContent,'1 selecionado');
assert.equal(selectAll.indeterminate,true);
await remove.onclick();
assert.equal(requests.length,0,'cancelar não envia o pedido');
confirmed=true;
await remove.onclick();
assert.deepEqual(requests[0],{path:'cheque-archive.php',cheques:[{stockId:'11',number:'C11',dueDate:'2026-11-30'}]});
selectAll.checked=true;
selectAll.onchange();
assert.equal(count.textContent,'3 selecionados');
assert.equal(selectAll.indeterminate,false);
await remove.onclick();
assert.equal(requests[1].cheques.length,3);
selectAll.checked=false;
selectAll.onchange();
assert.equal(remove.disabled,true);
assert.equal(renders,2);
console.log('Seleção individual, em lote, cancelamento e limpeza: OK');
