const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),cp=require('node:child_process'),crypto=require('node:crypto'),assert=require('node:assert/strict');
const root=fs.mkdtempSync(path.join(os.tmpdir(),'its-rollback-')),site=path.join(root,'site'),old=path.join(root,'security-ecommerce-1-1'),rescue=path.join(root,'recovery');const hash=s=>crypto.createHash('sha256').update(s).digest('hex');
function put(p,s){fs.mkdirSync(path.dirname(p),{recursive:true});fs.writeFileSync(p,s);}
try{
 put(path.join(site,'app/source.php'),'new');put(path.join(site,'public/js/ecommerce.js'),'new-script');put(path.join(site,'vendor/new'),'new-vendor');put(path.join(old,'backup/vendor/original'),'old-vendor');put(path.join(old,'backup/files/app/source.php'),'old');
 put(path.join(old,'receipt.json'),JSON.stringify({mode:'publish',revision:'fixture'}));put(path.join(old,'manifest.json'),JSON.stringify({files:{'app/source.php':{before:hash('old'),after:hash('new')},'public/js/ecommerce.js':{before:null,after:hash('new-script')}}}));
 put(path.join(rescue,'rollback.php'),fs.readFileSync('.github/security-ecommerce/rollback.php'));
 const r=cp.spawnSync('php',[path.join(rescue,'rollback.php'),'site','security-ecommerce-1-1'],{encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(fs.readFileSync(path.join(site,'app/source.php'),'utf8'),'old');assert(!fs.existsSync(path.join(site,'public/js/ecommerce.js')));assert.equal(fs.readFileSync(path.join(site,'vendor/original'),'utf8'),'old-vendor');
 const replay=cp.spawnSync('php',[path.join(rescue,'rollback.php'),'site','security-ecommerce-1-1']);assert.notEqual(replay.status,0);
 console.log('PASS: independent emergency rollback restores original application/vendor, removes only added files and refuses replay');
}finally{const actual=fs.realpathSync(root);assert(actual.startsWith(fs.realpathSync(os.tmpdir())+path.sep));fs.rmSync(actual,{recursive:true,force:true});}
