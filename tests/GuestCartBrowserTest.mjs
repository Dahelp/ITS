import fs from 'node:fs';import path from 'node:path';import assert from 'node:assert/strict';import {pathToFileURL} from 'node:url';
const base=process.argv[2]||'http://localhost';assert(['http://localhost','https://its-center.ru'].includes(base));
const modules=process.env.PERFORMANCE_TOOLCHAIN_DIR||['tools/performance/node_modules','tmp/lcp-cli/tool/node_modules'].find(p=>fs.existsSync(path.join(p,'puppeteer-core')));
const {default:puppeteer}=await import(pathToFileURL(path.resolve(modules,'puppeteer-core/lib/puppeteer/puppeteer-core.js')));
const browser=await puppeteer.launch({executablePath:process.env.CHROME_PATH,headless:true,args:base.startsWith('http:')?['--no-proxy-server']:[]});
const label=base.startsWith('https')?'production':'local',dir='tmp/cart-guest-fix';fs.mkdirSync(dir,{recursive:true});let page,context,cartTouched=false;
try{
 context=await browser.createBrowserContext();await context.setCookie({name:'cookie_accepted',value:'1',url:base});page=await context.newPage();await page.setViewport({width:412,height:823,isMobile:true});
 const errors=[],cartRequests=[],navigations=[];page.on('pageerror',e=>errors.push(e.message));page.on('requestfailed',r=>{if(r.url().includes('/cart/'))console.log('FAILED',r.url(),r.failure()?.errorText);});page.on('request',r=>{if(new URL(r.url()).pathname==='/cart/show')cartRequests.push(r.url());});
 const category='/category/shiny-dlya-minipogruzchikov',store='/category/industrialnye-shiny';
 async function visit(route){const response=await page.goto(base+route,{waitUntil:'networkidle0',timeout:60000});assert.equal(response.status(),200);const h=response.headers();const snapshot={route,cache:h['x-page-cache'],control:h['cache-control'],sets_cookie:!!h['set-cookie'],hasSession:await page.evaluate(()=>APP_CONFIG.hasSession)};navigations.push(snapshot);return snapshot;}
 async function hasPHP(){return(await context.cookies()).some(c=>c.name==='PHPSESSID');}
 let nav=await visit(category);assert.equal(nav.hasSession,false);assert(!nav.sets_cookie&&!await hasPHP());assert.equal(cartRequests.length,0);
 nav=await visit(store);assert.equal(nav.hasSession,false);assert(!await hasPHP());assert.equal(cartRequests.length,0);
 // Emulate an old cached script: the server must remain stateless as well.
 console.log('Guest preflight',page.url(),navigations);
 const stale=await page.evaluate(async()=>{const r=await fetch('/cart/show?ctx=product&silent=true',{headers:{'X-Requested-With':'XMLHttpRequest'}});return{status:r.status,cache:r.headers.get('x-page-cache'),control:r.headers.get('cache-control'),body:await r.text()};});
 assert.equal(stale.status,200);assert(stale.body.includes('cart-state-qty">0<'));assert(!await hasPHP());
 nav=await visit(store);assert.equal(nav.cache,'HIT');assert.equal(nav.hasSession,false);assert(!nav.control.includes('no-store'));
 await page.setViewport({width:1280,height:900});
 const item=await page.evaluate(()=>{const a=Array.from(document.querySelectorAll('.product-card a.add-to-cart-link[data-id]')).find(e=>Number(e.dataset.max)>=2&&e.getBoundingClientRect().width>0);if(!a)return null;a.id='qa-cart-add';return{id:a.dataset.id,max:a.dataset.max};});assert(item,'No normal in-stock product for reversible cart test');
 const added=page.waitForResponse(r=>new URL(r.url()).pathname==='/cart/add');cartTouched=true;await page.click('#qa-cart-add');assert.equal((await added).status(),200);
 await page.waitForFunction(()=>parseInt(document.querySelector('#cart-total').textContent,10)===1);assert(await hasPHP());
 nav=await visit(category);assert.equal(nav.hasSession,true);assert.equal(nav.cache,'BYPASS');assert(nav.control.includes('private')&&nav.control.includes('no-store'));
 await page.waitForFunction(()=>parseInt(document.querySelector('#cart-total').textContent,10)===1);assert(cartRequests.length>=2,'Existing-session cart not synchronized');
 nav=await visit(store);await page.waitForSelector('.js-store-controls[data-product-id="'+item.id+'"]');
 const controls='.js-store-controls[data-product-id="'+item.id+'"]';await page.waitForFunction(selector=>!document.querySelector(selector+' .js-store-plus').disabled,{},controls);
 await page.$eval(controls,e=>e.scrollIntoView({block:'center',behavior:'instant'}));
 await page.screenshot({path:dir+'/quantity-before-'+label+'.png'});
 const qtyResponse=page.waitForResponse(r=>new URL(r.url()).pathname==='/cart/quantity',{timeout:10000});await page.click(controls+' .js-store-plus');
 const qr=await qtyResponse;console.log('Quantity response',qr.status(),(await qr.text()).match(/cart-state-qty[^>]*>([^<]*)/)?.[1]);
 await page.waitForFunction(()=>parseInt(document.querySelector('#cart-total').textContent,10)===2,{timeout:5000}).catch(async e=>{await page.screenshot({path:dir+'/quantity-failure-'+label+'.png'});console.log('QTY DIAGNOSTIC',item,errors,await page.$eval(controls,e=>e.outerHTML),await page.$eval('#cart-total',e=>e.outerHTML));throw e;});
 await page.waitForFunction(selector=>!document.querySelector(selector+' .js-store-minus').disabled,{},controls);await page.click(controls+' .js-store-minus');await page.waitForFunction(()=>parseInt(document.querySelector('#cart-total').textContent,10)===1);
 nav=await visit('/cart/view');assert.equal(nav.cache,'BYPASS');assert(nav.control.includes('no-store'));assert(await page.$('#cartTableWrap'));
 // Only this isolated anonymous cart is cleared; no checkout/order submission.
 const cleared=await page.evaluate(async()=>{const r=await fetch('/cart/clear?ctx=product',{headers:{'X-Requested-With':'XMLHttpRequest'}});return{status:r.status,body:await r.text()};});assert.equal(cleared.status,200);
 nav=await visit(store);await page.waitForFunction(()=>parseInt(document.querySelector('#cart-total').textContent,10)===0);
 const fresh=await browser.createBrowserContext();await fresh.setCookie({name:'cookie_accepted',value:'1',url:base});const clean=await fresh.newPage();const freshResponse=await clean.goto(base+store,{waitUntil:'networkidle0'});assert.equal(freshResponse.headers()['x-page-cache'],'HIT');assert.equal(await clean.evaluate(()=>APP_CONFIG.hasSession),false);assert(!(await fresh.cookies()).some(c=>c.name==='PHPSESSID'));assert.equal(await clean.$eval('#cart-total',e=>parseInt(e.textContent,10)),0);await fresh.close();
 assert.deepEqual(errors,[]);const out={base,checks:['no guest autoload','no guest PHPSESSID across pages','legacy silent read stateless','public repeat HIT','add creates session','existing cart restored across pages','quantity plus/minus','private cart no-store','isolated clear','fresh guest cache not poisoned'],navigations,cartRequests,errors};fs.writeFileSync(dir+'/browser-'+label+'.json',JSON.stringify(out,null,2));console.log(JSON.stringify(out,null,2));
}finally{if(cartTouched&&page&&!page.isClosed()){try{await page.evaluate(async()=>{await fetch('/cart/clear?ctx=product',{headers:{'X-Requested-With':'XMLHttpRequest'}});});}catch{}}if(context)await context.close();await browser.close();}
