const fs=require('node:fs'),crypto=require('node:crypto'),cp=require('node:child_process');
const root=process.cwd(),safe=['-c','safe.directory='+root.replaceAll('\\','/')];
const git=args=>cp.execFileSync('git',[...safe,...args],{encoding:'utf8'}).trim();
const existing=fs.existsSync('.github/security-ecommerce/manifest.json')?JSON.parse(fs.readFileSync('.github/security-ecommerce/manifest.json')):null;
const base=process.argv[2]||existing?.base_revision||'HEAD';
const paths=[...new Set((git(['diff','--name-only',base])+'\n'+git(['ls-files','--others','--exclude-standard'])).split('\n'))].filter(p=>/^(app\/|public\/(?:js\/|adminlte\/my\.js$)|composer\.(json|lock)$)/.test(p)).sort();
if(!paths.length||!paths.includes('composer.lock'))throw Error('Explicit reviewed dependency release changes are required');
const hash=s=>crypto.createHash('sha256').update(s).digest('hex');
const manifest={base_revision:git(['rev-parse',base]),revision:'candidate',files:{}};
for(const file of paths){const exists=cp.spawnSync('git',[...safe,'cat-file','-e',base+':'+file]);if(exists.error||![0,128].includes(exists.status))throw Error('Cannot inspect baseline file: '+file);let before=null;if(exists.status===0){const old=cp.spawnSync('git',[...safe,'show',base+':'+file],{maxBuffer:32*1024*1024});if(old.error||old.status!==0)throw Error('Cannot read full baseline file: '+file);before=hash(old.stdout.toString('utf8').replaceAll('\r\n','\n'));}const after=fs.readFileSync(file,'utf8').replaceAll('\r\n','\n');manifest.files[file]={before,after:hash(after)};}
fs.writeFileSync('.github/security-ecommerce/manifest.json',JSON.stringify(manifest,null,2)+'\n');console.log('Manifest application files: '+paths.length);
