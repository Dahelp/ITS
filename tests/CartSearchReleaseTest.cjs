const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),cp=require('node:child_process'),crypto=require('node:crypto'),assert=require('node:assert/strict');
const root=process.cwd(),temp=fs.mkdtempSync(path.join(os.tmpdir(),'its-cart-search-')),site=path.join(temp,'site'),pkg=path.join(temp,'cart-search-1-1');
const manifest=JSON.parse(fs.readFileSync('.github/cart-search/manifest.json'));
const hash=file=>crypto.createHash('sha256').update(fs.readFileSync(file)).digest('hex');
const run=(file,args=[])=>cp.spawnSync('php',[file,...args],{encoding:'utf8'});
const gitArgs=['-c','safe.directory='+root.replaceAll('\\','/'),'-c','safe.directory='+path.resolve(root,'../../..').replaceAll('\\','/')];
const {validate}=require('../.github/cart-search/validate-mode.cjs');
for(const mode of ['audit','publish','rollback'])assert.doesNotThrow(()=>validate({security_ecommerce_mode:'navigation_'+mode,verify_only:false}));
for(const change of [{verify_only:true},{lead_forms_only:true},{security_ecommerce_mode:'publish'},{performance_mode:'audit'}])assert.throws(()=>validate({security_ecommerce_mode:'navigation_publish',...change}));
const workflow=fs.readFileSync('.github/workflows/deploy-beget.yml','utf8');assert(workflow.includes("&& !startsWith(inputs.security_ecommerce_mode, 'navigation_')"));const job=workflow.split('\n  navigation_goals:')[1];assert(job.includes('environment: production'));assert(job.includes('NAVIGATION_HTTP_VERIFY=1 php8.2'));assert(!job.includes('rsync'));assert(!job.includes('composer install'));assert(job.indexOf('require-current-master.cjs')<job.indexOf('secrets.PRODUCTION_SSH_KEY'));
try{
 fs.mkdirSync(path.join(site,'tmp'),{recursive:true});fs.mkdirSync(path.join(site,'public/js'),{recursive:true});fs.mkdirSync(path.join(site,'app/services'),{recursive:true});
 fs.copyFileSync('app/services/HtmlPageCache.php',path.join(site,'app/services/HtmlPageCache.php'));
 for(const [file,v]of Object.entries(manifest.files)){const before=cp.execFileSync('git',[...gitArgs,'show',manifest.base_revision+':'+file],{maxBuffer:32*1024*1024});fs.writeFileSync(path.join(site,file),before);assert.equal(crypto.createHash('sha256').update(before.toString().replaceAll('\r\n','\n')).digest('hex'),v.before);}
 fs.writeFileSync(path.join(site,'public/js/unrelated.js'),'user change');
 const built=cp.spawnSync(process.execPath,['.github/cart-search/package.cjs'],{encoding:'utf8',env:{...process.env,NAVIGATION_PACKAGE_DIR:pkg}});assert.equal(built.status,0,built.stderr);
 const originals=Object.fromEntries(Object.keys(manifest.files).map(f=>[f,hash(path.join(site,f))]));
 let result=run(path.join(pkg,'install.php'),[site,'audit']);assert.equal(result.status,0,result.stderr+result.stdout);assert.equal(JSON.parse(fs.readFileSync(path.join(pkg,'report.json'))).writes,0);for(const[f,h]of Object.entries(originals))assert.equal(hash(path.join(site,f)),h);
 fs.appendFileSync(path.join(site,'public/js/main.js'),'\n/* user drift */');result=run(path.join(pkg,'install.php'),[site,'publish']);assert.notEqual(result.status,0);assert(fs.readFileSync(path.join(site,'public/js/main.js'),'utf8').includes('user drift'));
 const old=cp.execFileSync('git',[...gitArgs,'show',manifest.base_revision+':public/js/main.js'],{maxBuffer:32*1024*1024});fs.writeFileSync(path.join(site,'public/js/main.js'),old);
 fs.writeFileSync(path.join(site,'tmp/html-page-cache'),'late failure obstruction');result=run(path.join(pkg,'install.php'),[site,'publish']);assert.notEqual(result.status,0);const failure=JSON.parse(fs.readFileSync(path.join(pkg,'report.json')));assert(failure.files_rollback_complete&&failure.files_restored===2);for(const[f,h]of Object.entries(originals))assert.equal(hash(path.join(site,f)),h);
 fs.unlinkSync(path.join(site,'tmp/html-page-cache'));result=run(path.join(pkg,'install.php'),[site,'publish']);assert.equal(result.status,0,result.stderr+result.stdout);for(const[f,v]of Object.entries(manifest.files))assert.equal(hash(path.join(site,f)),v.after);
 assert.equal(fs.readFileSync(path.join(site,'public/js/unrelated.js'),'utf8'),'user change');result=run(path.join(pkg,'install.php'),[site,'publish']);assert.notEqual(result.status,0,'replay refused');
 const recovery=path.join(temp,'cart-search-2-1');fs.mkdirSync(recovery);fs.copyFileSync('.github/cart-search/install.php',path.join(recovery,'install.php'));
 result=run(path.join(recovery,'install.php'),[site,'rollback']);assert.equal(result.status,0,result.stderr+result.stdout);for(const[f,h]of Object.entries(originals))assert.equal(hash(path.join(site,f)),h);assert(!fs.existsSync(path.join(site,'tmp/.cart-search-release.json')));
 result=run(path.join(recovery,'install.php'),[site,'rollback']);assert.notEqual(result.status,0,'rollback replay refused');
 console.log('PASS: isolated workflow, fixed two-file package, audit/no writes, drift refusal, actual late rollback, publish, preserve unrelated asset, replay refusal and explicit rollback');
}finally{const actual=fs.realpathSync(temp);assert(actual.startsWith(fs.realpathSync(os.tmpdir())+path.sep));fs.rmSync(actual,{recursive:true,force:true});}
