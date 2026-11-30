/** Read-only storefront regression: real carousels + DOM-only review fixtures. */
import fs from 'node:fs';import path from 'node:path';import assert from 'node:assert/strict';import {pathToFileURL} from 'node:url';
const base=process.argv[2]||'http://localhost:8134';
assert(['http://localhost:8134','https://its-center.ru'].includes(base));
const modules=process.env.PERFORMANCE_TOOLCHAIN_DIR||['tools/performance/node_modules','tmp/lcp-cli/tool/node_modules'].find(p=>fs.existsSync(path.join(p,'puppeteer-core')));
const {default:puppeteer}=await import(pathToFileURL(path.resolve(modules,'puppeteer-core/lib/puppeteer/puppeteer-core.js')));
assert(process.env.CHROME_PATH);const browser=await puppeteer.launch({executablePath:process.env.CHROME_PATH,headless:true});
const label=base.startsWith('https')?'production':'local',dir='tmp/native-widgets/'+label;fs.mkdirSync(dir,{recursive:true});
const routes=['/product/6-50-10-12pr-ttf-qh207-134a5-superguider-shina-dlya-vilochnogo-pogruzchika','/','/category/industrialnye-shiny'];const results=[];
try{for(const width of [412,1440]){for(const route of routes){
 const page=await browser.newPage();await page.setViewport({width,height:900,isMobile:width===412,hasTouch:width===412});
 const errors=[],requests=[];page.on('pageerror',e=>errors.push(e.message));page.on('request',r=>requests.push(r.url()));
 await page.setCookie({name:'cookie_accepted',value:'1',url:base});
 const response=await page.goto(base+route,{waitUntil:'networkidle0',timeout:45000});assert.equal(response.status(),200);
 await page.waitForFunction(()=>document.readyState==='complete');
 assert(!requests.some(u=>/swiper-bundle|fancybox.*\.(?:js|css)/.test(u)),'Old library fetched');
 // The existing production product header extends 7px at 1440px; forbid any increase.
 const excess=await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth);assert(excess<=(width===1440?8:0),'New page overflow '+route+': '+excess);
 const carousels=await page.$$('.native-carousel');if(!carousels.length)console.log('DIAGNOSTIC',route,errors,await page.evaluate(()=>({widgets:typeof ITSNativeWidgets,targets:document.querySelectorAll('.catalog-related-slider').length,scripts:Array.from(document.scripts).filter(s=>s.src).map(s=>s.src)})));assert(carousels.length>0,'No native carousel '+route);
 const layouts=[];
 for(const el of carousels){
  await el.evaluate(e=>e.scrollIntoView({block:'center'}));
  const layout=await el.evaluate(e=>{const slide=e.querySelector('.swiper-slide'),track=e.querySelector('.swiper-wrapper');return {id:e.id,width:e.clientWidth,total:e.scrollWidth,slide:slide.getBoundingClientRect().width,gap:parseFloat(getComputedStyle(track).gap),snap:getComputedStyle(e).scrollSnapType,columns:getComputedStyle(e).getPropertyValue('--snap-columns').trim()};});
  assert(layout.snap.includes('x'));assert(layout.slide>150);assert(layout.slide<=layout.width+2);layouts.push(layout);
  await el.evaluate(e=>{e.focus();e.scrollLeft=0;});await page.keyboard.press('ArrowRight');
  if(layout.total>layout.width+2){await page.waitForFunction(id=>document.getElementById(id).scrollLeft>20,{},layout.id);await page.keyboard.press('End');await page.waitForFunction(id=>{const e=document.getElementById(id);return Math.abs(e.scrollWidth-e.clientWidth-e.scrollLeft)<3;},{},layout.id);}
   await el.evaluate(e=>e.focus({preventScroll:true}));await page.keyboard.press('Home');await page.waitForFunction(id=>document.getElementById(id).scrollLeft<2,{timeout:3000},layout.id).catch(async e=>{console.log('HOME',route,width,layout,await el.evaluate(el=>({scroll:el.scrollLeft,active:document.activeElement?.outerHTML.slice(0,150)})));throw e;});
  if(layout.total>layout.width+2&&width===1440){
   await el.evaluate(e=>e.scrollIntoView({block:'center',behavior:'instant'}));const rect=await el.boundingBox();
   await page.mouse.move(rect.x+rect.width*.7,rect.y+80);await page.mouse.down();await page.mouse.move(rect.x+rect.width*.3,rect.y+80,{steps:10});await page.mouse.up();
   await page.waitForFunction(id=>document.getElementById(id).scrollLeft>20,{},layout.id);assert(page.url().startsWith(base+route),'Drag followed product link');
  }
  if(layout.total>layout.width+2&&width===412){
   await el.evaluate(e=>{e.scrollIntoView({block:'center',behavior:'instant'});e.scrollTo({left:0,behavior:'instant'});});const rect=await el.boundingBox(),cdp=await page.createCDPSession();
   await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x:rect.x+rect.width*.8,y:rect.y+80}]});
   for(let step=1;step<=8;step++){await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:rect.x+rect.width*(.8-step*.07),y:rect.y+80}]});await new Promise(r=>setTimeout(r,30));}
   await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});await cdp.detach();await page.waitForFunction(id=>document.getElementById(id).scrollLeft>20,{timeout:3000},layout.id).catch(async e=>{console.log('TOUCH',route,layout.id,rect,await el.evaluate(e=>({scroll:e.scrollLeft,rect:e.getBoundingClientRect().toJSON()})));throw e;});
  }
 }
 await carousels[0].evaluate(e=>e.scrollIntoView({block:'center',behavior:'instant'}));await page.screenshot({path:dir+'/'+(route==='/'?'home':route.startsWith('/product')?'product':'category')+'-carousel-'+width+'.png'});
 if(route.startsWith('/product')){
  await page.evaluate(()=>{const src=document.querySelector('.pg-photo img').src;for(let i=0;i<3;i++){const a=document.createElement('a');a.href=src;a.dataset.fancybox=i===2?'other':'qa';a.id='qa-photo-'+i;a.textContent='Фото '+i;a.style.cssText='position:fixed;top:45%;left:'+(10+i*25)+'%;z-index:2147483647;background:white;padding:12px';const img=new Image();img.alt='Тест '+i;img.src=src;img.width=30;a.append(img);document.body.append(a);}});
  await page.click('#qa-photo-1');await page.waitForSelector('.native-lightbox[open]');
  assert((await page.$eval('.native-lightbox__caption',e=>e.textContent)).startsWith('2 / 2'));
  await page.keyboard.press('ArrowRight');assert((await page.$eval('.native-lightbox__caption',e=>e.textContent)).startsWith('1 / 2'));
  await page.click('[data-native-next]');assert((await page.$eval('.native-lightbox__caption',e=>e.textContent)).startsWith('2 / 2'));
  await page.click('[data-native-zoom]');assert.equal(await page.$eval('[data-native-zoom]',e=>e.getAttribute('aria-pressed')),'true');await page.click('[data-native-zoom]');
  await page.keyboard.press('Tab');assert(await page.evaluate(()=>document.querySelector('.native-lightbox').contains(document.activeElement)),'Focus escaped modal');
  await page.screenshot({path:dir+'/review-dialog-'+width+'.png'});
  await page.keyboard.press('Escape');await page.waitForFunction(()=>document.body.style.overflow!=='hidden');assert.equal(await page.evaluate(()=>document.activeElement.id),'qa-photo-1');assert.equal(await page.evaluate(()=>document.body.style.overflow),'');
  await page.click('#qa-photo-2');assert((await page.$eval('.native-lightbox__caption',e=>e.textContent)).startsWith('1 / 1'));assert(await page.$eval('[data-native-next]',e=>e.hidden));
  await page.click('[data-native-close]');await page.waitForFunction(()=>document.body.style.overflow!=='hidden');
  // Short carousel and repeated initialization must neither leave active buttons nor duplicate listeners.
  await page.evaluate(()=>{const section=document.createElement('section');section.className='recomend-1';section.id='qa-short';section.innerHTML='<div class="swiper3"><div class="swiper-wrapper"><div class="swiper-slide">One</div></div></div><div class="swiper-button-next-3"></div><div class="swiper-button-prev-3"></div>';document.body.append(section);ITSNativeWidgets.init();ITSNativeWidgets.init();});
  await page.waitForFunction(()=>document.querySelector('#qa-short .swiper-button-next-3').hidden);
  await page.evaluate(()=>{ITSNativeWidgets.destroy(document.querySelector('#qa-short'));document.querySelector('#qa-short').remove();});
 }
 if(route.startsWith('/category')){
  const sorter=await page.$('select[name="sort"][form="catalog-facet-panel"]');assert(sorter,'Catalog sort missing');
  const value=await sorter.evaluate(e=>Array.from(e.options).find(o=>o.value&&o.value!==e.value)?.value);assert(value);
  await page.evaluate(()=>{window.__qaOriginalContent=document.querySelector('.content');});await sorter.select(value);
  await page.waitForFunction(()=>document.querySelector('.content')!==window.__qaOriginalContent&&location.search.includes('sort='),{timeout:20000});
  await page.waitForSelector('.catalog-related-slider.native-carousel');assert(await page.$eval('.catalog-related-slider',e=>getComputedStyle(e.querySelector('.swiper-wrapper')).display==='flex'));
 }
 assert.deepEqual(errors,[]);results.push({width,route,carousels:layouts,requests:requests.length,errors});await page.close();
 }}
 const out={base,at:new Date().toISOString(),results};fs.writeFileSync(dir+'/checks.json',JSON.stringify(out,null,2));console.log(JSON.stringify(out,null,2));
}finally{await browser.close();}


