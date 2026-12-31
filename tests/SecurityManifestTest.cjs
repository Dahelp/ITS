const fs=require('node:fs'),cp=require('node:child_process'),crypto=require('node:crypto'),assert=require('node:assert/strict');
const m=JSON.parse(fs.readFileSync('.github/security-ecommerce/manifest.json'));
const args=['-c','safe.directory='+process.cwd().replaceAll('\\','/')];
for(const[file,v]of Object.entries(m.files)){
 const exists=cp.spawnSync('git',[...args,'cat-file','-e',m.base_revision+':'+file]);
 if(exists.status===0){assert.notEqual(v.before,null,'existing baseline file must not be treated as new: '+file);const data=cp.execFileSync('git',[...args,'show',m.base_revision+':'+file],{maxBuffer:32*1024*1024}).toString('utf8').replaceAll('\r\n','\n');assert.equal(crypto.createHash('sha256').update(data).digest('hex'),v.before,file);}
 else {assert.equal(exists.status,128);assert.equal(v.before,null);}
}
assert.notEqual(m.files['public/js/pdfmake.js'].before,null);
console.log('PASS: baseline existence and complete SHA256 for every release file, including assets over 1 MiB');
