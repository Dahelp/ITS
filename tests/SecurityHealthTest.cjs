const assert=require('node:assert/strict'),fs=require('node:fs');
const {check}=require('../.github/security-ecommerce/health-check.cjs');
(async()=>{
 let calls=0;const pause=async()=>{};
 await check(async(url,options)=>{calls++;assert.equal(options.method,'HEAD');assert.equal(options.redirect,'error');assert.equal(new URL(url).hostname,'its-center.ru');return{status:200};},pause);assert.equal(calls,3);
 await assert.rejects(check(async()=>({status:500}),pause),/health check failed/);
 await assert.rejects(check(async()=>{throw Error('network');},pause),/health check failed/);
 let first=true;await check(async()=>{if(first){first=false;return{status:503};}return{status:200};},pause);
 const workflow=fs.readFileSync('.github/workflows/deploy-beget.yml','utf8');const bounded=workflow.split('      - name: Audit or publish bounded security and ecommerce release')[1].split('      - name: Save security')[0];
 assert(bounded.includes('if ! node .github/security-ecommerce/health-check.cjs'));assert(bounded.includes("${{ secrets.BEGET_PATH }}' '$release'"));assert(bounded.includes('status=1'));
 assert(fs.readFileSync('.github/security-ecommerce/package.php','utf8').includes("__DIR__.'/rollback.php'"));
 console.log('PASS: public HEAD only, bounded URLs, retry, failure/network rejection and automatic rollback wiring');
})().catch(e=>{console.error(e);process.exitCode=1;});
