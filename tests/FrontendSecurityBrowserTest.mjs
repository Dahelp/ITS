// Synthetic localhost-only fixture. All cart responses are fabricated; no store, Metrika or mail access.
import fs from 'node:fs';import path from 'node:path';import os from 'node:os';import http from 'node:http';import assert from 'node:assert/strict';import {pathToFileURL} from 'node:url';
const root=process.cwd(),modulePath=process.env.PUPPETEER_CORE_PATH||path.resolve(root,'../../../tmp/lcp-cli/tool/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js');
const {default:puppeteer}=await import(pathToFileURL(modulePath));
let rejectCart=false,sequence=0;
const scripts=['jquery-3.8.0.min.js','bootstrap.bundle.min.js','typeahead.bundle.js','guest-favorites.js','ecommerce.js','main.js'];
const server=http.createServer((req,res)=>{
 const url=new URL(req.url,'http://127.0.0.1');
 if(url.pathname.startsWith('/js/')){const name=url.pathname.slice(4);if(!scripts.concat(['pdfmake.js','vfs_fonts.js']).includes(name)){res.writeHead(404);res.end();return;}res.setHeader('Content-Type','application/javascript');res.end(fs.readFileSync(path.join(root,'public/js',name)));return;}
 if(url.pathname==='/cart/add'){
  const product={id:'1',name:'Synthetic fixture',price:4500,quantity:1};const op={id:'fixture-'+(++sequence),events:rejectCart?{}:{add:[product]}};
  res.setHeader('Content-Type','text/html');res.end('<script type="application/json" class="js-ecommerce-operation">'+JSON.stringify(op)+'</script><div class="cart-state" hidden><span class="cart-state-qty">'+(rejectCart?0:1)+'</span><span class="cart-state-sum">4500</span>'+(rejectCart?'<span class="cart-feedback">Fixture rejected</span>':'')+'<table><tbody>'+(rejectCart?'':'<tr data-product-id="1" data-cart-key="1" data-qty="1" data-max="5"><td class="qty-item">1</td></tr>')+'</tbody></table></div>');return;
 }
 if(!['/product/fixture','/category/fixture'].includes(url.pathname)){res.writeHead(404);res.end();return;}
 const origin='http://127.0.0.1:'+server.address().port;
 res.setHeader('Content-Type','text/html;charset=utf-8');res.end(`<!doctype html><meta charset="utf-8"><title>Synthetic security fixture</title><script>window.APP_CONFIG={path:${JSON.stringify(origin)},hasSession:false,ymId:0,course:1};window.APP_PATH=window.APP_CONFIG.path;window.ym=function(){};window.alert=function(){};window.confirm=function(){return true;};</script>${scripts.map(s=>'<script defer src="/js/'+s+'"></script>').join('')}<script type="application/json" id="ecommerce-detail">{"id":"1","name":"Synthetic fixture","price":4500}</script><main><div class="row product-one"><article class="product-card" style="width:250px;height:250px" data-ecommerce-product='{"id":"1","name":"Synthetic fixture","price":4500}'><a href="/product/fixture">Fixture</a><input type="number" name="quantity" value="1" min="1" max="5"><button class="add-to-cart-link" data-id="1" data-max="5">Add fixture</button></article></div></main>`);
});
await new Promise(r=>server.listen(0,'127.0.0.1',r));const base='http://127.0.0.1:'+server.address().port;
let browser;const report=[];
try{
 browser=await puppeteer.launch({executablePath:process.env.CHROME_PATH||'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true,args:['--no-proxy-server','--disable-background-networking','--disable-default-apps','--disable-sync','--no-first-run']});
 for(const viewport of [{width:1280,height:900},{width:412,height:823,isMobile:true}]){
  const context=await browser.createBrowserContext();await context.setCookie({name:'cookie_accepted',value:'true',url:base});const page=await context.newPage();await page.setViewport(viewport);const errors=[];page.on('pageerror',e=>errors.push(e.message));await page.setRequestInterception(true);page.on('request',req=>req.url().startsWith(base)||req.url().startsWith('data:')?req.continue():req.abort());
  rejectCart=false;await page.goto(base+'/product/fixture',{waitUntil:'networkidle0'});await page.waitForFunction(()=>window.ITSEcommerce&&window.dataLayer?.some(x=>x.ecommerce?.detail));
  assert.equal(await page.evaluate(()=>$.fn.jquery),'3.8.0');
  assert.equal(await page.evaluate(()=>{$.extend(true,{},JSON.parse('{"__proto__":{"fixturePolluted":true}}'));return ({}).fixturePolluted;}),undefined);
  await page.click('.add-to-cart-link');await page.waitForFunction(()=>dataLayer.some(x=>x.ecommerce?.add));
  assert.equal(await page.evaluate(()=>dataLayer.filter(x=>x.ecommerce?.add).length),1);
  rejectCart=true;await page.waitForFunction(()=>!document.querySelector('.add-to-cart-link').disabled);await page.click('.add-to-cart-link');await new Promise(r=>setTimeout(r,200));assert.equal(await page.evaluate(()=>dataLayer.filter(x=>x.ecommerce?.add).length),1,'HTTP 200 refusal must not add event');
  await page.addScriptTag({url:base+'/js/pdfmake.js'});await page.addScriptTag({url:base+'/js/vfs_fonts.js'});
  const bytes=await page.evaluate(()=>new Promise((resolve,reject)=>{try{pdfMake.createPdf({content:[{text:'Тестовый PDF'},{table:{body:[['SKU','Qty'],['Fixture','2']]}}]}).getBlob(blob=>resolve(blob.size));}catch(e){reject(e);}}));assert(bytes>500,'real browser PDF');assert.deepEqual(errors,[]);
  report.push({width:viewport.width,errors:errors.length,confirmedAdd:1,refusedAdd:0,pdfBytes:bytes});await context.close();
 }
 fs.writeFileSync('../../frontend-browser-report.json',JSON.stringify(report,null,2));console.log('PASS: Chrome desktop/mobile, jQuery/typeahead/main cart, consent/ecommerce, HTTP 200 refusal and real browser PDF; synthetic localhost only');
}finally{if(browser)await browser.close();await new Promise(r=>server.close(r));}
