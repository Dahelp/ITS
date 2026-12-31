// Isolated localhost analytics sink. Real application JS and real navigation; no production traffic.
import fs from 'node:fs';import path from 'node:path';import http from 'node:http';import assert from 'node:assert/strict';import {pathToFileURL} from 'node:url';
const root=process.cwd();const{default:puppeteer}=await import(pathToFileURL(process.env.PUPPETEER_CORE_PATH||path.resolve(root,'../../../tmp/lcp-cli/tool/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js')));
const assets=['jquery-3.8.0.min.js','bootstrap.bundle.min.js','typeahead.bundle.js','guest-favorites.js','ecommerce.js','main.js','product-late-assets.js'];
let quantity=0,sequence=0;
const server=http.createServer((req,res)=>{
 const u=new URL(req.url,'http://127.0.0.1');
 if(u.pathname.startsWith('/js/')){const name=u.pathname.slice(4);if(!assets.includes(name)){res.writeHead(404);res.end();return;}res.setHeader('Content-Type','application/javascript');res.end(fs.readFileSync(path.join(root,'public/js',name)));return;}
 if(u.pathname==='/search/typeahead'){res.setHeader('Content-Type','application/json');res.end(JSON.stringify({keywords:[],products:u.searchParams.get('query')==='choose'?[{id:1,alias:'fixture',name:'Fixture'}]:[]}));return;}
 if(/^\/cart\/(add|quantity|delete)$/.test(u.pathname)){
  const before=quantity;quantity=u.pathname==='/cart/add'?quantity+1:(u.pathname==='/cart/delete'?0:Number(u.searchParams.get('qty')));
  const row={id:'1',name:'Fixture',price:4500,quantity:Math.abs(quantity-before)};const action=quantity>before?'add':'remove';
  res.setHeader('Content-Type','text/html');res.end('<script type="application/json" class="js-ecommerce-operation">'+JSON.stringify({id:'fixture-'+(++sequence),events:quantity!==before?{[action]:[row]}:{}})+'</script><div class="cart-state" hidden><span class="cart-state-qty">'+quantity+'</span><span class="cart-state-sum">'+quantity*4500+'</span><table><tbody>'+(quantity?'<tr data-product-id="1" data-cart-key="1" data-qty="'+quantity+'" data-max="5"><td class="qty-item">'+quantity+'</td></tr>':'')+'</tbody></table></div>');return;
 }
 const base='http://127.0.0.1:'+server.address().port;
 const late=u.searchParams.has('late');
 const core=assets.slice(0,6).filter(x=>x!=='ecommerce.js');
 const scripts=late?'<script defer src="/js/ecommerce.js"></script><script type="application/json" id="product-core-assets">'+JSON.stringify(core.map(x=>'/js/'+x))+'</script><script defer src="/js/product-late-assets.js"></script>':assets.slice(0,6).map(x=>'<script defer src="/js/'+x+'"></script>').join('');
 const html=`<!doctype html><meta charset="utf-8"><title>Fixture</title><style>body{margin:8px}a,button,input{margin:6px;min-height:28px}#cartFeedback{position:fixed;bottom:0;background:white;z-index:9999}</style><script>window.APP_CONFIG={path:${JSON.stringify(base)},hasSession:false,ymId:0,course:1};window.APP_PATH=window.APP_CONFIG.path;window.alert=function(){};window.confirm=function(){return true};window.ym=function(counter,method,name){if(method==='reachGoal'){var calls=JSON.parse(sessionStorage.getItem('fixture-goals')||'[]');calls.push([counter,method,name]);sessionStorage.setItem('fixture-goals',JSON.stringify(calls));}};</script>${scripts}<header id="headerShell"><a class="js-open-cart" id="header-cart" href="/cart/view"><i id="cart-icon">Cart</i><span id="cart-total">${quantity}</span></a><button id="getCart">Legacy</button><button id="cart-api" onclick="window['getCart']();return false">API</button><form class="header-search__form" action="/search" method="get" onsubmit="return false"><input id="typeahead" name="s"><button type="button" class="header-search__submit">Search</button></form></header><main><a id="plain-cart" href="/cart/view">Plain cart</a><a id="local-anchor" href="#fixture">Same page</a><a id="other-page" href="/product/fixture">Other page</a><article class="product-card" data-ecommerce-product='{"id":"1","name":"Fixture","price":4500}'><input name="quantity" value="1" type="number" min="1" max="5"><button class="add-to-cart-link" data-id="1" data-max="5">Add</button><button class="vkorzine-1 js-open-cart" style="display:none">In cart</button><div class="js-store-controls" data-product-id="1" data-key="1" data-qty="${quantity}" data-max="5"><button class="js-store-minus">Minus</button><input class="js-store-quantity" value="${quantity}" max="5"><button class="js-store-plus">Plus</button></div></article></main>`;
 res.setHeader('Content-Type','text/html;charset=utf-8');if(u.pathname==='/cart/view')setTimeout(()=>res.end(html),120);else res.end(html);
});
await new Promise(r=>server.listen(0,'127.0.0.1',r));const base='http://127.0.0.1:'+server.address().port;
let browser;const report=[];
try{
 browser=await puppeteer.launch({executablePath:process.env.CHROME_PATH||'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true,args:['--disable-background-networking','--disable-sync','--no-first-run']});
 for(const width of [1280,412]){
  const context=await browser.createBrowserContext();await context.setCookie({name:'cookie_accepted',value:'true',url:base});const page=await context.newPage();await page.setViewport({width,height:900,isMobile:width===412});const errors=[];page.on('pageerror',e=>errors.push(e.message));await page.setRequestInterception(true);page.on('request',r=>r.url().startsWith(base)||r.url().startsWith('data:')?r.continue():r.abort());
  const calls=()=>page.evaluate(()=>JSON.parse(sessionStorage.getItem('fixture-goals')||'[]'));
  const ready=()=>page.waitForFunction(()=>window.ITSEcommerce&&typeof window.getCart==='function'&&window.jQuery?.fn.typeahead&&document.readyState!=='loading');
  const load=async(route='/product/fixture')=>{await page.goto(base+route,{waitUntil:'domcontentloaded'});await ready();};
  const check=async(label,action,name,count=1,navigate=true)=>{const before=(await calls()).length;if(navigate)await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),action()]);else await action();await ready();await new Promise(r=>setTimeout(r,160));const added=(await calls()).slice(before);assert.equal(added.length,count,label+': '+JSON.stringify(added));if(name)assert(added.every(x=>x[2]===name),label);report.push({width,scenario:label,expected:count,actual:added.length,goal:name||null});};
  await load();await check('empty header nested icon',()=>page.click('#cart-icon'),'CART_OPEN');
  await check('refresh',()=>page.reload({waitUntil:'domcontentloaded'}),null,0,false);
  await check('same-page hash is not cart open',()=>page.click('#local-anchor'),null,0);
  await check('direct cart URL',()=>load('/cart/view'),null,0,false);
  await load();await check('header Enter',async()=>{await page.focus('#header-cart');await page.keyboard.press('Enter');},'CART_OPEN');
  const n=(await calls()).length;await page.goBack({waitUntil:'domcontentloaded'});await ready();assert.equal((await calls()).length,n,'Back adds no goal');await check('reopen after Back',()=>page.click('#header-cart'),'CART_OPEN');
  await load();await check('ordinary cart link',()=>page.click('#plain-cart'),'CART_OPEN');
  await load();await check('legacy #getCart',()=>page.click('#getCart'),'CART_OPEN');
  await load();await check('getCart API through user click',()=>page.click('#cart-api'),'CART_OPEN');
  await load();await check('double click one transition',()=>page.click('#cart-icon',{clickCount:2,delay:5}),'CART_OPEN');
  await load('/product/fixture?late=1');await check('deferred product assets',()=>page.click('#cart-icon'),'CART_OPEN');
  for(const [label,query,enter]of [['search button','QH207',false],['search Enter','QH207',true],['empty result search','fixture-no-results',false],['second independent search','QH207',false]]){
   await load();await page.type('#typeahead',query);await page.keyboard.press('Escape');await check(label,()=>enter?page.keyboard.press('Enter'):page.click('.header-search__submit'),'SEARCH_SUBMIT');
  }
  await load();await page.type('#typeahead','QH207');await check('native form submit event',()=>page.$eval('.header-search__form',f=>f.requestSubmit()),'SEARCH_SUBMIT');
  await load();await page.type('#typeahead','QH207');await check('double search one transition',()=>page.click('.header-search__submit',{clickCount:2,delay:1}),'SEARCH_SUBMIT');
  await load();await page.type('#typeahead','   ');await check('spaces rejected',()=>page.click('.header-search__submit'),null,0,false);
  await load();await page.type('#typeahead','choose');await page.waitForSelector('.tt-suggestion',{visible:true});await check('suggestion opens product',()=>page.click('.tt-suggestion'),null,0);
  quantity=0;await load();await check('add does not open cart',async()=>{await page.click('.add-to-cart-link');await page.waitForFunction(()=>window.dataLayer?.some(x=>x.ecommerce?.add));},null,0,false);
  await check('quantity increase does not open cart',async()=>{await page.click('.js-store-plus');await new Promise(r=>setTimeout(r,150));},null,0,false);
  await check('quantity decrease does not open cart',async()=>{await page.click('.js-store-minus');await new Promise(r=>setTimeout(r,150));},null,0,false);
  assert(await page.evaluate(()=>window.dataLayer.some(x=>x.ecommerce?.remove)),'remove ecommerce retained');
  await check('nonempty cart header Enter',async()=>{await page.focus('#header-cart');await page.keyboard.press('Enter');},'CART_OPEN');
  await page.goBack({waitUntil:'domcontentloaded'});await ready();
  await check('delete final item does not open cart',async()=>{await page.click('.js-store-minus');await new Promise(r=>setTimeout(r,150));},null,0,false);
  await check('feedback cart link',()=>page.click('#cartFeedback a'),'CART_OPEN');
  for(const [label,cookie,disabled]of [['no consent','',false],['revoked','cookie_accepted=true; analytics_consent=denied',false],['disabled','cookie_accepted=true',true]]){
   await context.deleteCookie({name:'cookie_accepted',value:'',domain:'127.0.0.1',path:'/'},{name:'analytics_consent',value:'',domain:'127.0.0.1',path:'/'});if(cookie.includes('cookie_accepted=true'))await context.setCookie({name:'cookie_accepted',value:'true',url:base});if(cookie.includes('denied'))await context.setCookie({name:'analytics_consent',value:'denied',url:base});
   const id=await page.evaluateOnNewDocument(value=>{window.ITS_ECOMMERCE_DISABLED=value;},disabled);
   await load();await check(label+' cart',()=>page.click('#header-cart'),null,0);
   await load();await page.type('#typeahead','QH207');await check(label+' search',()=>page.click('.header-search__submit'),null,0);
   await page.removeScriptToEvaluateOnNewDocument(id.identifier);
  }
  assert.deepEqual(errors,[],'no application JS errors');await context.close();
 }
 fs.writeFileSync('../../cart-search-browser.json',JSON.stringify({passed:true,scope:'localhost synthetic analytics only',cases:report},null,2));console.log('PASS: '+report.length+' desktop/mobile browser scenarios; application JS, actual navigation/search/typeahead/cart, no duplicate goals or JS errors');
}finally{if(browser)await browser.close();await new Promise(r=>server.close(r));}
