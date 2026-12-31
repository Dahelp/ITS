const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const source=fs.readFileSync('public/js/ecommerce.js','utf8'),key='its-ecommerce-navigation-v1';
function page({storage=new Map(),path='/product/fixture',cookie='cookie_accepted=true',sdk=true,clock=1000000,navType='navigate',blocked=false}={}){
 const handlers={},events={},calls=[],timers=[];
 const document={cookie,readyState:'loading',addEventListener:(k,fn)=>(handlers[k]??=[]).push(fn),querySelector:()=>null,querySelectorAll:()=>[],getElementById:()=>null};
 const window={location:{pathname:path,origin:'https://its-center.ru'},performance:{getEntriesByType:()=>[{type:navType}]},addEventListener:(k,fn)=>(events[k]??=[]).push(fn),setTimeout:fn=>{timers.push(fn);return timers.length;}};
 if(sdk)window.ym=(...args)=>calls.push(args);
 const sessionStorage={getItem:k=>{if(blocked)throw Error('blocked');return storage.get(k)||null;},removeItem:k=>{if(blocked)throw Error('blocked');storage.delete(k);},setItem:(k,v)=>{if(blocked)throw Error('blocked');storage.set(k,v);}};
 class Clock extends Date{static now(){return clock;}}
 vm.runInNewContext(source,{window,document,sessionStorage,URL,Date:Clock,MutationObserver:class{observe(){}},Set,WeakSet,Number,Array,JSON});
 return{api:window.ITSEcommerce,window,document,calls,storage,handlers,events,timers,start:()=>handlers.DOMContentLoaded[0](),tick:()=>timers.shift()?.()};
}
let from=page();assert(from.api.navigationGoal('SEARCH_SUBMIT','/search/?s=synthetic-private-query'));
assert.equal(from.calls.length,0,'source does not call reachGoal');assert(!from.storage.get(key).includes('synthetic-private-query'),'query is not stored');
const at=page({storage:from.storage,path:'/search/'});at.start();assert.equal(at.calls.length,1);assert.deepEqual(at.calls[0],[87229051,'reachGoal','SEARCH_SUBMIT']);assert(!at.storage.has(key),'consume before sending');at.start();assert.equal(at.calls.length,1,'repeated scan does not repeat');
assert.equal(page({storage:at.storage,path:'/search/',navType:'reload'}).calls.length,0);
from=page();from.start();from.api.navigationGoal('CART_OPEN','/cart/view');const mark=from.storage.get(key);from.api.navigationGoal('CART_OPEN','/cart/view');assert.equal(from.storage.get(key),mark,'double click shares mark');
let arrival=page({storage:from.storage,path:'/cart/view'});arrival.start();assert.equal(arrival.calls.length,1);
from.events.pageshow[0]({persisted:true});from.api.navigationGoal('CART_OPEN','/cart/view');arrival=page({storage:from.storage,path:'/cart/view/'});arrival.start();assert.equal(arrival.calls.length,1,'independent reopen after Back is counted');
for(const name of ['CART_OPEN','SEARCH_SUBMIT']){
 const target=name==='CART_OPEN'?'/cart/view':'/search';
 for(const options of [{path:'/wrong'},{path:target,clock:1030001},{path:target,clock:999999},{path:target,cookie:''},{path:target,cookie:'cookie_accepted=true; analytics_consent=denied'},{path:target,navType:'reload'},{path:target,navType:'back_forward'}]){
  const storage=new Map([[key,JSON.stringify({goal:name,path:target,at:1000000})]]);const p=page({storage,...options});p.start();assert.equal(p.calls.length,0,JSON.stringify(options));assert(!storage.has(key),'invalid/refused mark deleted');
 }
}
for(const cookie of ['','cookie_accepted=false','cookie_accepted=true; analytics_consent=0']){const p=page({cookie});assert.equal(p.api.navigationGoal('CART_OPEN','/cart/view'),false);assert.equal(p.storage.size,0);}
let p=page();p.window.ITS_ECOMMERCE_DISABLED=true;assert.equal(p.api.navigationGoal('SEARCH_SUBMIT','/search/?s=fixture'),false);assert.equal(p.storage.size,0);
for(const [name,url]of [['EVIL','/search'],['SEARCH_SUBMIT','https://other.invalid/search'],['CART_OPEN','/cart/add'],['SEARCH_SUBMIT','/product/fixture']])assert.equal(page().api.navigationGoal(name,url),false);
for(const raw of ['{','null',JSON.stringify({goal:'OTHER',path:'/search',at:1000000}),JSON.stringify({goal:'SEARCH_SUBMIT',path:'/search',at:'1000000'})]){p=page({storage:new Map([[key,raw]]),path:'/search'});assert.doesNotThrow(()=>p.start());assert.equal(p.calls.length,0);assert(!p.storage.has(key));}
p=page({blocked:true});assert.doesNotThrow(()=>p.start());assert.equal(p.api.navigationGoal('CART_OPEN','/cart/view'),false);
from=page();from.api.navigationGoal('CART_OPEN','/cart/view');p=page({storage:from.storage,path:'/cart/view',sdk:false});p.start();assert(!p.storage.has(key));assert.equal(p.calls.length,0);p.window.ym=(...a)=>p.calls.push(a);p.tick();assert.equal(p.calls.length,1);p.tick();assert.equal(p.calls.length,1,'late SDK receives one call');
from=page();from.api.navigationGoal('CART_OPEN','/cart/view');p=page({storage:from.storage,path:'/cart/view',sdk:false});p.start();p.document.cookie='cookie_accepted=false';p.window.ym=(...a)=>p.calls.push(a);p.tick();assert.equal(p.calls.length,0,'revoked while waiting');
from=page();from.api.navigationGoal('CART_OPEN','/cart/view');p=page({storage:from.storage,path:'/cart/view'});p.window.ym=()=>{throw Error('SDK unavailable');};assert.doesNotThrow(()=>p.start());assert(!p.storage.has(key),'SDK failure does not reissue mark');
console.log('PASS: navigation handoff, single claim, duplicates/reopen, privacy, route/TTL/history, consent/disable, late SDK, blocked storage and SDK failure');
