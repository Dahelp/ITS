const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const root=path.resolve(__dirname,'../..'),dest=process.env.NAVIGATION_PACKAGE_DIR||'/tmp/cart-search-package';
const manifest=JSON.parse(fs.readFileSync(path.join(__dirname,'manifest.json')));
const expected=['public/js/ecommerce.js','public/js/main.js'];
if(JSON.stringify(Object.keys(manifest.files).sort())!==JSON.stringify(expected))throw Error('Unexpected release scope');
fs.mkdirSync(dest,{mode:0o700});
for(const file of expected){const body=fs.readFileSync(path.join(root,file),'utf8').replaceAll('\r\n','\n');if(crypto.createHash('sha256').update(body).digest('hex')!==manifest.files[file].after)throw Error('Source drift: '+file);fs.mkdirSync(path.dirname(path.join(dest,file)),{recursive:true,mode:0o700});fs.writeFileSync(path.join(dest,file),body,{mode:0o600});}
manifest.revision=process.env.GITHUB_SHA||'local-candidate';
fs.writeFileSync(path.join(dest,'manifest.json'),JSON.stringify(manifest,null,2),{mode:0o600});
fs.copyFileSync(path.join(__dirname,'install.php'),path.join(dest,'install.php'));
console.log('Packaged only ecommerce.js and main.js');
