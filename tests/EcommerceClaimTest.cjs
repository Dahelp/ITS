const {spawnSync,spawn} = require('node:child_process');
const assert = require('node:assert/strict');
const file = 'tests/EcommerceClaimTest.php';
function run(args) {const r=spawnSync('php',[file,...args],{encoding:'utf8'});assert.equal(r.status,0,r.stderr);return r.stdout;}
for(const mode of ['get','missing','foreign','denied','no-consent','valid','repeat']) process.stdout.write(run([mode]));
const {sid,token}=JSON.parse(run(['prepare']));
function claim() {return new Promise((resolve,reject)=>{const p=spawn('php',[file,'shared',sid,token]);let out='',err='';p.stdout.on('data',x=>out+=x);p.stderr.on('data',x=>err+=x);p.on('close',code=>{if(code)reject(new Error(err));else resolve(JSON.parse(out));});});}
(async()=>{try {const results=await Promise.all([claim(),claim()]);assert.deepEqual(results.map(x=>x.status).sort(),[200,204]);assert.equal(results.filter(x=>x.body.includes('SYNTHETIC')).length,1);console.log('PASS: simultaneous tabs receive exactly one server claim');}finally{run(['cleanup',sid,token]);}})().catch(e=>{console.error(e);process.exitCode=1;});
