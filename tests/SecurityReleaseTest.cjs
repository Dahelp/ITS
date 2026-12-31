const fs=require('node:fs'),os=require('node:os'),path=require('node:path'),cp=require('node:child_process'),assert=require('node:assert/strict'),crypto=require('node:crypto');
const root=process.cwd(),temp=fs.mkdtempSync(path.join(os.tmpdir(),'its-security-release-')),site=path.join(temp,'site'),pkg=path.join(temp,'package');
const manifest=JSON.parse(fs.readFileSync('.github/security-ecommerce/manifest.json'));
const hash=p=>crypto.createHash('sha256').update(fs.readFileSync(p)).digest('hex');
const safe=['-c','safe.directory='+root.replaceAll('\\','/')];
function php(args,env={}){return cp.spawnSync('php',args,{encoding:'utf8',env:{...process.env,...env},maxBuffer:1024*1024*5});}
const {validate}=require('../.github/security-ecommerce/validate-mode.cjs');validate({security_ecommerce_mode:'audit',verify_only:false});assert.throws(()=>validate({security_ecommerce_mode:'publish',lead_forms_only:true}));
const workflow=fs.readFileSync('.github/workflows/deploy-beget.yml','utf8');assert(workflow.includes("if: inputs.security_ecommerce_mode != 'rollback' && inputs.security_ecommerce_mode != 'diagnose'"));const blocks=workflow.split('\n  rollback_security_ecommerce:')[0].split(/\n      - name: /).slice(1);let afterSsh=false;
for(const b of blocks){if(b.startsWith('Check SSH connection')){afterSsh=true;continue;}if(!afterSsh||b.startsWith('Audit or publish bounded security and ecommerce release')||b.startsWith('Save security and ecommerce release report'))continue;assert(b.includes("inputs.security_ecommerce_mode != 'audit' && inputs.security_ecommerce_mode != 'publish'"),b.split('\n')[0]);}
try{
 fs.mkdirSync(path.join(site,'tmp'),{recursive:true});for(const [file,v]of Object.entries(manifest.files)){if(v.before===null)continue;const content=cp.execFileSync('git',[...safe,'show',manifest.base_revision+':'+file],{maxBuffer:32*1024*1024});fs.mkdirSync(path.dirname(path.join(site,file)),{recursive:true});fs.writeFileSync(path.join(site,file),content);}
 const cacheSource='app/services/HtmlPageCache.php';fs.mkdirSync(path.dirname(path.join(site,cacheSource)),{recursive:true});fs.writeFileSync(path.join(site,cacheSource),cp.execFileSync('git',[...safe,'show',manifest.base_revision+':'+cacheSource]));
 const originalVendor=path.resolve(root,'../../..','vendor');fs.cpSync(originalVendor,path.join(site,'vendor'),{recursive:true,dereference:false,filter:src=>!['config.php','auth.json','.env'].includes(path.basename(src))});
 const preservedConfig=path.join(site,'vendor','datatables.net','editor-php','config.php');fs.writeFileSync(preservedConfig,'<?php /* synthetic private configuration: preserve exact bytes */');
 const preservedPatch=path.join(site,'vendor','gabordemooij','redbean','RedBeanPHP','Repository.php');fs.appendFileSync(preservedPatch,'\n/* synthetic existing compatibility patch */\n');const patchHash=hash(preservedPatch),configHash=hash(preservedConfig);
 fs.mkdirSync(path.join(site,'vendor','site-custom'),{recursive:true});fs.writeFileSync(path.join(site,'vendor','site-custom','preserve.txt'),'unchanged custom asset');
 const core=path.join(site,'vendor','ishop','core','Router.php'),coreHash=hash(core);
 const build=php(['.github/security-ecommerce/package.php'],{SECURITY_PACKAGE_DIR:pkg});assert.equal(build.status,0,build.stderr);process.stdout.write(build.stdout);
 const before=Object.fromEntries(Object.entries(manifest.files).filter(([,v])=>v.before!==null).map(([f])=>[f,hash(path.join(site,f))]));
 let result=php([path.join(pkg,'install.php'),site,'audit']);assert.equal(result.status,0,result.stderr+result.stdout);assert.equal(JSON.parse(fs.readFileSync(path.join(pkg,'report.json'))).writes,0);for(const[f,h]of Object.entries(before))assert.equal(hash(path.join(site,f)),h);
 result=php([path.join(pkg,'install.php'),'site','audit']);assert.equal(result.status,0,'home-relative root: '+result.stderr+result.stdout);for(const[f,h]of Object.entries(before))assert.equal(hash(path.join(site,f)),h);
 // Force a late failure after vendor/application installation to exercise actual rollback.
 fs.mkdirSync(path.join(site,'tmp'),{recursive:true});fs.writeFileSync(path.join(site,'tmp','html-page-cache'),'fixture obstruction');
 result=php([path.join(pkg,'install.php'),site,'publish']);assert.notEqual(result.status,0,'late failure expected');const failure=JSON.parse(fs.readFileSync(path.join(pkg,'report.json')));assert(failure.vendor_restored&&failure.rolled_back>0,JSON.stringify(failure));for(const[f,h]of Object.entries(before))assert.equal(hash(path.join(site,f)),h,'rollback '+f);for(const[f,v]of Object.entries(manifest.files))if(v.before===null)assert(!fs.existsSync(path.join(site,f)),'new file rollback '+f);
 fs.unlinkSync(path.join(site,'tmp','html-page-cache'));
 result=php([path.join(pkg,'install.php'),site,'publish']);assert.equal(result.status,0,result.stderr+result.stdout);const receipt=JSON.parse(fs.readFileSync(path.join(pkg,'receipt.json')));assert(receipt.writes>0&&receipt.backup_retained);
 for(const[f,v]of Object.entries(manifest.files))assert.equal(hash(path.join(site,f)),v.after,'installed '+f);
 assert.equal(hash(core),coreHash,'custom core preserved');assert(fs.existsSync(path.join(site,'vendor','site-custom','preserve.txt')),'unmanaged vendor file preserved');assert(!fs.existsSync(path.join(site,'vendor','swiftmailer','swiftmailer')),'retired vulnerable library removed');
 assert.equal(hash(preservedPatch),patchHash,'unchanged library patch preserved');assert.equal(hash(preservedConfig),configHash,'unchanged library configuration preserved');
 assert(!fs.readdirSync(path.join(site,'tmp')).some(p=>p.startsWith('.security-ecommerce-stage-')),'private stage cleaned');assert(receipt.staging_inside_site,'stage inherits site filesystem context');
 result=php([path.join(pkg,'install.php'),site,'publish']);assert.notEqual(result.status,0,'replay refused');
 fs.writeFileSync('../../release-rehearsal.json',JSON.stringify({passed:true,applicationFiles:Object.keys(manifest.files).length,checks:['workflow isolation','manifest hashes','read-only audit','actual late rollback','publish','preserved core/custom files','replay refusal']},null,2));
 console.log('PASS: workflow isolation, manifest hashes, read-only audit, actual late rollback, publish, preserved core/custom files and replay refusal');
}finally{const resolved=fs.realpathSync(temp);assert(resolved.startsWith(fs.realpathSync(os.tmpdir())+path.sep));fs.rmSync(resolved,{recursive:true,force:true});}
