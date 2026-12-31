const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/js/ecommerce.js','utf8');
function setup(cookie='cookie_accepted=true', options={}) {
  const handlers={}, goals=[], observers=[];
  const document={cookie,readyState:'loading',addEventListener:(type,fn)=>{(handlers[type]??=[]).push(fn);},querySelector:()=>null,querySelectorAll:()=>[],getElementById:()=>null};
  const window={location:{pathname:options.path||'/catalog',origin:'https://example.invalid'},ym:(...args)=>goals.push(args),console:{warn:()=>{}},setTimeout:()=>{}};
  class Intersection {constructor(fn){this.fn=fn;this.active=new Set();observers.push(this);}observe(node){this.active.add(node);}unobserve(node){this.active.delete(node);}}
  window.IntersectionObserver=Intersection;
  const storage=options.storage||new Map();
  const sessionStorage={getItem:k=>storage.get(k)||null,setItem:(k,v)=>storage.set(k,v),removeItem:k=>storage.delete(k)};
  class Parser {parseFromString(html){return {querySelectorAll:()=>[{textContent:html}]};}}
  vm.runInNewContext(source,{window,document,DOMParser:Parser,sessionStorage,IntersectionObserver:Intersection,MutationObserver:class{observe(){}},Set,WeakSet,Number,Array,JSON,Date});
  return {window,document,handlers,goals,observers,storage,api:window.ITSEcommerce};
}
const p={id:'SKU',name:'Synthetic',price:4500,quantity:2,email:'private@example.invalid',token:'secret'};
let t=setup();
assert(t.api.emit('add',[p]));
assert.equal(t.window.dataLayer[0].ecommerce.add.products[0].quantity,2);
assert(!JSON.stringify(t.window.dataLayer).includes('private'));
assert(!JSON.stringify(t.window.dataLayer).includes('secret'));
const queue=t.window.dataLayer;
t.api.emit('remove',[p]);assert.equal(t.window.dataLayer,queue,'late tag retains queue');
for (const cookie of ['','cookie_accepted=false','cookie_accepted=true; analytics_consent=denied']) {
  const denied=setup(cookie); assert.equal(denied.api.emit('add',[p]),false); denied.api.goal('CONTACT_PHONE');
  assert.equal(denied.window.dataLayer,undefined);assert.equal(denied.goals.length,0);
}
t.window.ITS_ECOMMERCE_DISABLED=true;assert.equal(t.api.emit('add',[p]),false);delete t.window.ITS_ECOMMERCE_DISABLED;
for(const bad of [{...p,quantity:-1},{...p,quantity:1.5},{...p,price:undefined},{...p,price:NaN}]) assert.equal(t.api.emit('add',[bad]),false);
const op=JSON.stringify({id:'operation-1',events:{add:[p]}});
t.api.operation(op);const count=t.window.dataLayer.length;t.api.operation(op);assert.equal(t.window.dataLayer.length,count);
t.api.operation('invalid JSON');assert.equal(t.window.dataLayer.length,count);
const many=Array.from({length:200},(_,i)=>({...p,id:String(i),name:'x'.repeat(150),list:'Каталог',position:i+1}));
t.api.emit('impressions',many);
const packets=t.window.dataLayer.filter(x=>x.ecommerce.impressions);
assert(packets.length>1);assert.equal(packets.flatMap(x=>x.ecommerce.impressions).length,200);
assert(packets.every(x=>JSON.stringify(x).length<=8192));
assert(t.api.emit('purchase',[p],{id:'SYNTHETIC',revenue:9300}));
assert.equal(t.api.emit('purchase',many,{id:'TOO-LARGE',revenue:9300}),false);
assert.equal(t.api.emit('purchase',[p],{id:'BAD',revenue:NaN}),false);
t.api.goalOnce('CHECKOUT_START');t.api.goalOnce('CHECKOUT_START');assert.equal(t.goals.length,1);
t.window.dataLayer={};assert.doesNotThrow(()=>t.api.emit('add',[p]));
// Rendering, visibility, navigation handoff and direct entry.
function card(rows){let raw=JSON.stringify(rows);const node={getAttribute:()=>raw,setAttribute:(k,v)=>raw=v,closest:()=>({querySelectorAll:()=>[node]})};return node;}
t=setup();const tile=card([p,{...p,id:'SKU-2'}]);
t.document.querySelectorAll=()=>[tile];t.handlers.DOMContentLoaded[0]();
assert.equal(t.window.dataLayer,undefined,'off-screen products not counted');
t.observers[0].fn([{target:tile,isIntersecting:true}]);
assert.equal(t.window.dataLayer[0].ecommerce.impressions.length,2,'complete uses component SKUs');
assert.equal(t.observers[0].active.has(tile),false,'visible tile unobserved to prevent scroll repeats');
const link={pathname:'/complete/fixture',origin:'https://example.invalid',target:'',closest:()=>tile,getAttribute:()=>'/complete/fixture'};
t.handlers.click[0]({target:{closest:s=>s==='a[href]'?link:null}});
const arrival=setup('cookie_accepted=true',{path:link.pathname,storage:t.storage});
arrival.document.getElementById=id=>id==='ecommerce-detail'?{textContent:JSON.stringify([p,{...p,id:'SKU-2'}])}:null;
arrival.handlers.DOMContentLoaded[0]();
assert.equal(arrival.window.dataLayer.length,2);assert(arrival.window.dataLayer[0].ecommerce.click);assert(arrival.window.dataLayer[1].ecommerce.detail);
const direct=setup();direct.document.getElementById=id=>id==='ecommerce-detail'?{textContent:JSON.stringify(p)}:null;direct.handlers.DOMContentLoaded[0]();assert.equal(direct.window.dataLayer.length,1);assert(direct.window.dataLayer[0].ecommerce.detail);
console.log('PASS: consent/refusal, delayed tag queue, privacy, numeric validation, operation replay, list chunking, whole purchase limit, goals and unavailable analytics');
