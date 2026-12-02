const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),zlib=require('node:zlib'),subset=require('./css_subset.cjs');
const names=new Set(['show','active','collapsing','collapsed','fade','modal-open','modal-backdrop','modal-static','dropdown-menu-end','focus','disabled','is-invalid','is-valid','was-validated','text-inner','text-accent','advantages-inner','mt-4','tooltip','tooltip-arrow','tooltip-inner','popover','popover-arrow','popover-header','popover-body']);const files=[];
for(const name of ['nav','nav-item','nav-link','nav-tabs','nav-pills','nav-fill','nav-justified','cont-lf','cont-rht','text','align-middle','table-light','table-responsive','table-responsive-sm','table-responsive-md','table-responsive-lg','table-responsive-xl','table-responsive-xxl'])names.add(name);
function walk(dir){for(const e of fs.readdirSync(dir,{withFileTypes:true})){const p=path.join(dir,e.name);if(e.isDirectory())walk(p);else if(/\.(php|js)$/.test(p))files.push(p.replace(/\\/g,'/'));}}
for(const name of ['Cross','Technics','Pages','News','Services','Articles','Promo','Main','partials'])walk('app/views/itscenter/'+name);
for(const name of ['product','complete','menu'])walk('app/widgets/'+name);walk('app/helpers');files.push('app/views/itscenter/layouts/watches.php','app/models/Breadcrumbs.php','vendor/ishop/core/libs/Pagination.php');
for(const name of ['main','native-widgets','guest-favorites','lead-forms','stock-notify','checkout-progress','typeahead.bundle','jquery.flexslider','kp_template','home','recently-viewed'])files.push('public/js/'+name+'.js');
const sources={},hash=b=>crypto.createHash('sha256').update(b.toString().replace(/\r\n/g,'\n')).digest('hex');
// Ignore empty lines, but retain operators/string content so dynamic state
// changes require a rebuild even if they reuse the same identifier words.
for(const file of files){const raw=fs.readFileSync(file),tokens=[...new Set([...raw.toString().matchAll(/[a-zA-Z_][\w-]*/g)].map(m=>m[0]))].sort();sources[file]={kind:'source',hash:hash(raw.toString().replace(/\r\n/g,'\n').replace(/^[ \t]*\n/gm,''))};for(const token of tokens)names.add(token);}
const source=fs.readFileSync('public/css/site.bundle.min.css','utf8');sources['public/css/site.bundle.min.css']=hash(source);
const implicit=n=>/^flex-|^bs-(?:tooltip|popover)-/.test(n);
// Editor content uses the generic `text` class. Retain every original rule
// targeting it, including qualified rules, rather than falsely falling back
// because an unrelated widget also uses the same class name.
let css=subset(source,s=>s.includes('\\')||/:(?:not|is|where|has)\(/.test(s)||/\.text(?![\w-])/.test(s)||[...s.matchAll(/\.([a-zA-Z_-][\w-]*)/g)].every(m=>names.has(m[1])||implicit(m[1])));
for(const n of ['checkout-account','stock-notify']){const p='public/css/'+n+'.css',raw=fs.readFileSync(p);sources[p]=hash(raw);css+='\n'+raw;}
const {transform}=require(process.env.CSS_TOOLCHAIN_DIR?path.resolve(process.env.CSS_TOOLCHAIN_DIR,'lightningcss'):'../tmp/css-toolchain/node_modules/lightningcss');
const licenses=(source.match(/\/\*[\s\S]*?\*\//g)||[]).filter(s=>/copyright|license/i.test(s));const output=Buffer.concat([Buffer.from(licenses.join('\n')+'\n'),transform({filename:'public.min.css',code:Buffer.from(css),minify:true}).code]);
const sourceClasses=new Set([...source.matchAll(/\.([a-zA-Z_-][\w-]*)/g)].map(m=>m[1])),outputClasses=new Set([...output.toString().matchAll(/\.([a-zA-Z_-][\w-]*)/g)].map(m=>m[1]));
const meta={sources,output_sha256:crypto.createHash('sha256').update(output).digest('hex'),excluded_classes:[...sourceClasses].filter(n=>!outputClasses.has(n)).sort(),source_bytes:Buffer.byteLength(source),bytes:output.length,gzip_bytes:zlib.gzipSync(output).length};fs.writeFileSync('public/css/public.min.css',output);fs.writeFileSync('public/css/public.min.json',JSON.stringify(meta,null,2)+'\n');console.log(JSON.stringify({bytes:meta.bytes,gzip:meta.gzip_bytes,excluded:meta.excluded_classes.length,inputs:Object.keys(sources).length}));
