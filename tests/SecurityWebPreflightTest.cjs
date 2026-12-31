const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),cp=require('node:child_process'),crypto=require('node:crypto'),assert=require('node:assert/strict');
const root=fs.mkdtempSync(path.join(os.tmpdir(),'its-web-preflight-')),loader=path.join(root,'autoload.php'),template=path.resolve('.github/security-ecommerce/web-preflight-template.php');
const token='a'.repeat(64),hash=crypto.createHash('sha256').update(token).digest('hex');
function run({auth=token,method='GET',expired=false,target=loader}={}){
 const encoded=Buffer.from(JSON.stringify({auth,method,target,template,hash,expiry:Math.floor(Date.now()/1000)+(expired?-30:120)})).toString('base64');
 const code=`$v=json_decode(base64_decode('${encoded}'),true);define('RELEASE_CHECK_EXPIRY',$v['expiry']);define('RELEASE_CHECK_HASH',$v['hash']);define('RELEASE_CHECK_AUTOLOAD',$v['target']);$_SERVER=['REQUEST_METHOD'=>$v['method'],'HTTP_X_RELEASE_CHECK'=>$v['auth']];include $v['template'];`;
 return cp.spawnSync('php',['-r',code],{encoding:'utf8'});
}
try{
 const fixture='<?php namespace ishop {class Registry{}} namespace RedBeanPHP {class R{}} namespace {class Swift_Message{}} namespace Symfony\\Component\\Mailer {class Mailer{}} namespace Dompdf {class Dompdf{}} namespace PhpOffice\\PhpSpreadsheet {class Spreadsheet{}}';
 fs.writeFileSync(loader,fixture);
 for(const options of [{auth:''},{auth:'b'.repeat(64)},{auth:[]},{method:'POST'},{expired:true}]){const r=run(options);assert.equal(r.status,0,r.stderr);assert.equal(r.stdout,'','unauthorized/expired request discloses nothing');}
 let r=run();assert.equal(r.status,0,r.stderr);assert.equal(JSON.parse(r.stdout).passed,true);
 r=run({target:path.join(root,'missing.php')});assert.equal(JSON.parse(r.stdout).kind,'autoload-unreadable');
 fs.writeFileSync(loader,'<?php throw new RuntimeException("synthetic confidential detail");');r=run();assert.equal(JSON.parse(r.stdout).kind,'loader-error');assert(!r.stdout.includes('confidential'));
 fs.writeFileSync(loader,'<?php trigger_error("synthetic confidential warning");');r=run();assert.equal(JSON.parse(r.stdout).kind,'loader-warning');assert(!r.stdout.includes('confidential'));
 const workflow=fs.readFileSync('.github/workflows/deploy-beget.yml','utf8');assert(workflow.includes('SECURITY_WEB_CHECK=1 php8.2'));
 const installer=fs.readFileSync('.github/security-ecommerce/install.php','utf8');assert(installer.indexOf('releaseWebPreflight($site,$stage)')<installer.indexOf('// Recheck immediately before the first live write.'));
 console.log('PASS: web loader gate, no token/wrong token/type/method/expiry refusal, safe errors and pre-write wiring');
}finally{const actual=fs.realpathSync(root);assert(actual.startsWith(fs.realpathSync(os.tmpdir())+path.sep));fs.rmSync(actual,{recursive:true,force:true});}
