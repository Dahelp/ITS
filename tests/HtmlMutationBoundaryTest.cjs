const fs=require('node:fs'),path=require('node:path'),cp=require('node:child_process'),readline=require('node:readline'),assert=require('node:assert/strict');
const root=process.cwd(),dir=path.join(root,'tmp','mutation-boundary-'+Date.now()),php=process.env.PHP_BINARY||'C:/xampp82/php/php.exe';fs.mkdirSync(dir,{recursive:true});
function reader(folder,stamp){const r=cp.spawnSync(php,['tests/fixtures/html-mutation-reader.php',folder,...(stamp?[stamp]:[])],{encoding:'utf8',windowsHide:true});assert.equal(r.status,0,r.stderr);return JSON.parse(r.stdout);}
function worker(folder,mode){const child=cp.spawn(php,['tests/fixtures/html-mutation-worker.php',folder,mode],{windowsHide:true});let errors='';child.stderr.on('data',s=>errors+=s);const lines=readline.createInterface({input:child.stdout})[Symbol.asyncIterator]();return{child,step:async()=>{const r=await lines.next();assert(!r.done,errors);return JSON.parse(r.value).stage;},next:()=>child.stdin.write('\n'),done:()=>new Promise((resolve,reject)=>child.on('exit',code=>code?reject(Error(errors)):resolve()))};}
(async()=>{
 const old=worker(dir+'/legacy','legacy');assert.equal(await old.step(),'legacy-wait');let r=reader(dir+'/legacy');assert(!r.stored&&!r.hit,'Legacy job must reproduce the long lock even after SQL has completed');const exited=old.done();old.next();await exited;
 const w=worker(dir+'/scoped','scoped');let previousStamp;
 for(const [stage,price,blocked]of [['autocommit-200',200,false],['autocommit-250',250,false],['transaction-open',250,true],['committed',300,false],['transaction-error-open',300,true],['rolled-back',300,false],['autocommit-error',400,false]]){
  assert.equal(await w.step(),stage);r=reader(dir+'/scoped',previousStamp);assert.equal(r.price,price,stage+' committed price');assert.equal(r.stored,!blocked,stage+' cache write');assert.equal(!!r.hit,!blocked,stage+' cache HIT');assert.equal(r.old_accepted,false,stage+' stale renderer');
  if(!blocked){assert.equal(r.previous,null,stage+' previous epoch discarded');assert(r.hit.includes('Price '+price));const warm=reader(dir+'/scoped');assert.equal(warm.previous,r.hit,'Independent reader gets warm HIT while worker remains alive');previousStamp=r.stamp;}
  if(stage==='autocommit-error'){const done=w.done();w.next();await done;}else w.next();
 }
 console.log('PASS: legacy long lock reproduced; scoped autocommit permits cross-process HITs during waits; repeated writes, commit, rollback, errors and stale renderers protected');
})().catch(e=>{console.error(e);process.exitCode=1;});
