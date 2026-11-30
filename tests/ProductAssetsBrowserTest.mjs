import fs from 'node:fs';import path from 'node:path';import assert from 'node:assert/strict';
import {fileURLToPath,pathToFileURL} from 'node:url';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
process.chdir(root);
const toolchain=process.env.PERFORMANCE_TOOLCHAIN_DIR||[path.join(root,'tools/performance/node_modules'),path.join(root,'tmp/lcp-cli/tool/node_modules')].find(p=>fs.existsSync(path.join(p,'lighthouse')));
if(!toolchain)throw Error('Install tools/performance dependencies');
const {launch}=await import(pathToFileURL(path.join(toolchain,'chrome-launcher/dist/index.js')).href);
const {default:puppeteer}=await import(pathToFileURL(path.join(toolchain,'puppeteer-core/lib/puppeteer/puppeteer-core.js')).href);
const base=process.argv[2]||'http://localhost:8134';
if(!['http://localhost:8134','https://its-center.ru'].includes(base))throw Error('Unsupported target');
const chromePath=process.env.CHROME_PATH;if(!chromePath)throw Error('Set CHROME_PATH');
const chrome=await launch({chromePath,chromeFlags:['--headless','--no-first-run','--no-default-browser-check','--disable-extensions']});
let browser;try{
 browser=await puppeteer.connect({browserURL:'http://127.0.0.1:'+chrome.port,defaultViewport:{width:412,height:823,isMobile:true,deviceScaleFactor:1.75}});
 const page=await browser.newPage();await page.bringToFront();const requests=[],errors=[];page.on('request',r=>requests.push(r.url()));page.on('pageerror',e=>errors.push(e.message));
 await page.goto(base+'/product/6-50-10-12pr-ttf-qh207-134a5-superguider-shina-dlya-vilochnogo-pogruzchika',{waitUntil:'networkidle0',timeout:45000});
 assert(!requests.some(u=>/select2\.full|jquery\.flexslider|swiper-bundle|fancybox.*\.js/.test(u)),'Offscreen/unused libraries loaded during navigation');
 const timing=await page.evaluate(()=>{const fcp=performance.getEntriesByName('first-contentful-paint')[0]?.startTime;const css=performance.getEntriesByType('resource').find(x=>x.name.includes('site.bundle.min.css'));const jq=performance.getEntriesByType('resource').find(x=>x.name.includes('jquery-1.11'));return {fcp,cssStart:css?.startTime,jqueryStart:jq?.startTime,photo:document.querySelector('.pg-photo img').complete,overflow:document.documentElement.scrollWidth>document.documentElement.clientWidth};});
 assert(timing.photo);assert(!requests.some(u=>u.includes('/fonts/Roboto/')),'Roboto still requested');assert(timing.cssStart>=timing.fcp,'Full CSS fetched before paint');assert(timing.jqueryStart>=timing.fcp,'Core fetched before paint');assert(!timing.overflow,'Mobile horizontal overflow');
 assert(!requests.some(u=>u.includes('/images/banner-1.webp')),'Collapsed B2B image downloaded early');
 await page.click('.category-b2b__btn');await page.waitForFunction(()=>document.querySelector('.category-b2b__btn').getAttribute('aria-expanded')==='true');
 await page.waitForFunction(()=>document.querySelector('#b2bCategoryBlock img').complete&&document.querySelector('#b2bCategoryBlock img').naturalWidth>0);
 await page.click('.category-b2b__btn');
 await page.click('.pg-photo');await page.waitForSelector('.pg-viewer[open]',{visible:true});await page.click('[data-pg-close]');await page.waitForSelector('.pg-viewer[open]',{hidden:true});
 await page.click('[data-bs-target="#pills-opisanie"]');await page.waitForFunction(()=>document.querySelector('[data-bs-target="#pills-opisanie"]').getAttribute('aria-selected')==='true');
 if(base.startsWith('http://localhost')){
  await page.click('#wishlist-1119');await page.waitForFunction(()=>document.querySelector('#wishlist-1119').classList.contains('is-active'));await page.click('#wishlist-1119');await page.waitForFunction(()=>!document.querySelector('#wishlist-1119').classList.contains('is-active'));
 }
 await page.evaluate(()=>document.querySelector('.swiper1').scrollIntoView());await page.waitForSelector('.swiper1.native-carousel');
 const snap=await page.$eval('.swiper1',el=>({snap:getComputedStyle(el).scrollSnapType,width:el.clientWidth,total:el.scrollWidth}));assert(snap.snap.includes('x'));assert(snap.total>snap.width);
 await page.$eval('.swiper1',el=>{el.focus();el.scrollLeft=0;});await page.keyboard.press('ArrowRight');await page.waitForFunction(()=>document.querySelector('.swiper1').scrollLeft>100);
 await page.keyboard.press('Home');await page.waitForFunction(()=>document.querySelector('.swiper1').scrollLeft<2);
 await page.$eval('.swiper-button-next-1',el=>el.click());await page.waitForFunction(()=>document.querySelector('.swiper1').scrollLeft>100);
 assert(!requests.some(u=>u.includes('swiper-bundle')));
 // DOM-only fixture exercises the review lightbox without creating a review or changing server data.
 await page.evaluate(()=>{const a=document.createElement('a');a.id='qa-review-photo';a.href=document.querySelector('.pg-photo img').src;a.dataset.fancybox='qa-review';a.textContent='QA photo';a.style.cssText='position:fixed;top:45%;left:30%;z-index:2147483647;padding:12px;background:white;color:black';document.body.prepend(a);});
 await page.click('#qa-review-photo');await page.waitForSelector('.native-lightbox[open]',{visible:true,timeout:15000}).catch(async e=>{console.log('Lightbox diagnostic',page.url(),errors,requests.filter(u=>u.includes('fancybox')));throw e;});await page.keyboard.press('Escape');await page.waitForSelector('.native-lightbox[open]',{hidden:true});
 assert(!requests.some(u=>/fancybox.*\.js/.test(u)));assert(!requests.some(u=>u.includes('cdn.jsdelivr.net')));assert.deepEqual(errors,[]);
 // Replay a first-screen click exactly once while core requests are deliberately slow.
 const early=await browser.newPage();await early.bringToFront();await early.setRequestInterception(true);
 early.on('request',request=>{if(/\/(?:jquery-1\.11|bootstrap\.bundle|typeahead\.bundle|guest-favorites|main\.js)/.test(request.url()))setTimeout(()=>request.continue(),500);else request.continue();});
 await early.goto(base+'/product/6-50-10-12pr-ttf-qh207-134a5-superguider-shina-dlya-vilochnogo-pogruzchika',{waitUntil:'domcontentloaded'});
 await early.evaluate(()=>{const button=document.querySelector('[data-bs-target="#pills-opisanie"]');window.__qaDelivered=0;document.addEventListener('click',e=>{if(e.target===button)window.__qaDelivered++;},true);button.click();button.click();});
 await early.waitForFunction(()=>document.querySelector('[data-bs-target="#pills-opisanie"]').getAttribute('aria-selected')==='true');
 assert.equal(await early.evaluate(()=>window.__qaDelivered),1,'Early intent replayed more than once');await early.close();
 const noJS=await browser.newPage();await noJS.bringToFront();await noJS.setJavaScriptEnabled(false);
 await noJS.goto(base+'/product/6-50-10-12pr-ttf-qh207-134a5-superguider-shina-dlya-vilochnogo-pogruzchika',{waitUntil:'networkidle0'});
 assert(await noJS.evaluate(()=>document.querySelector('.pg-photo img').complete&&Array.from(document.styleSheets).some(s=>s.href&&s.href.includes('site.bundle'))),'No-JS CSS fallback failed');await noJS.close();
 const result={base,timing,checks:['no initial unused libraries','CSS/core after paint','collapsed image on demand','gallery','tabs','review lightbox fixture','native scroll snap and keyboard/buttons','early click replay once','no-JS fallback','no Roboto requests','no JS errors'],requests:requests.length};
 fs.writeFileSync('tmp/lcp-cli/ui-'+(base.startsWith('https')?'production':'local')+'.json',JSON.stringify(result,null,2));console.log(JSON.stringify(result,null,2));
}finally{if(browser)await browser.disconnect();await chrome.kill();}
