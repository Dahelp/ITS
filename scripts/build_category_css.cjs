/* Category-only stylesheet. Keep all breakpoints and interactive states from
 * shared templates/JS, rather than pruning against one initial viewport. */
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),zlib=require('node:zlib');
const names=new Set(['show','active','collapsing','collapsed','fade','modal-open','modal-backdrop','dropdown-menu-end','focus','disabled','is-invalid','is-valid','was-validated','text-inner','text-accent','advantages-inner','mt-4']);
const files=[];
function walk(dir){for(const e of fs.readdirSync(dir,{withFileTypes:true})){const p=path.join(dir,e.name);if(e.isDirectory())walk(p);else if(/\.(php|js)$/.test(p))files.push(p);}}
for(const dir of ['app/views/itscenter/Category','app/views/itscenter/Catalog','app/views/itscenter/partials','app/widgets/product'])walk(dir);
files.push('app/views/itscenter/layouts/watches.php','app/models/Breadcrumbs.php','vendor/ishop/core/libs/Pagination.php');
walk('app/helpers');
for(const name of ['main','native-widgets','guest-favorites','catalog-facets','catalog-controls','lead-forms','stock-notify','checkout-progress','typeahead.bundle'])files.push('public/js/'+name+'.js');
for(const file of files)for(const token of fs.readFileSync(file,'utf8').matchAll(/[a-zA-Z_][\w-]*/g))names.add(token[0]);
// Classes injected by Bootstrap; numeric product suffixes are handled below.
for(const n of ['tooltip','tooltip-arrow','tooltip-inner','bs-tooltip-auto','bs-tooltip-top','popover','popover-arrow','popover-header','popover-body'])names.add(n);
const source=fs.readFileSync('public/css/site.bundle.min.css','utf8');let kept=0,dropped=0;
function use(s){if(s.includes('\\'))return true;return [...s.matchAll(/\.([a-zA-Z_-][\w-]*)/g)].every(m=>names.has(m[1])||/^(korzina|vkorzine|wishlist|comparison)-\d+$/.test(m[1]));}
function selectors(s){let depth=0,start=0,out=[];for(let i=0;i<s.length;i++){if(s[i]==='('||s[i]==='[')depth++;if(s[i]===')'||s[i]===']')depth--;if(s[i]===','&&!depth){out.push(s.slice(start,i));start=i+1;}}out.push(s.slice(start));return out;}
function subset(s){let out='',start=0,quote='',comment=false,paren=0;for(let i=0;i<s.length;i++){const c=s[i],n=s[i+1];if(comment){if(c==='*'&&n==='/'){comment=false;i++;}continue;}if(quote){if(c==='\\'){i++;continue;}if(c===quote)quote='';continue;}if(c==='/'&&n==='*'){comment=true;i++;continue;}if(c==='"'||c==="'"){quote=c;continue;}if(c==='(')paren++;if(c===')')paren--;if(paren)continue;
if(c===';'){out+=s.slice(start,i+1);start=i+1;continue;}if(c!=='{')continue;const header=s.slice(start,i).replace(/\/\*[\s\S]*?\*\//g,'').trim();let depth=1,j=i+1,q='',com=false;for(;j<s.length;j++){const x=s[j],y=s[j+1];if(com){if(x==='*'&&y==='/'){com=false;j++;}continue;}if(q){if(x==='\\'){j++;continue;}if(x===q)q='';continue;}if(x==='/'&&y==='*'){com=true;j++;continue;}if(x==='"'||x==="'"){q=x;continue;}if(x==='{')depth++;if(x==='}'&&!--depth)break;}
if(depth)throw Error('Unbalanced CSS');const body=s.slice(i+1,j);if(/^@(media|supports|layer|container|document)\b/i.test(header)){const nested=subset(body);if(nested.trim())out+=header+'{'+nested+'}';}else if(header.startsWith('@')){out+=header+'{'+body+'}';}else{const list=selectors(header).filter(use);if(list.length){out+=list.join(',')+'{'+body+'}';kept++;}else dropped++;}i=j;start=j+1;}return out;}
const sourceHash=raw=>crypto.createHash('sha256').update(raw.toString().replace(/\r\n/g,'\n')).digest('hex');
let css=subset(source);const sources={'site.bundle.min.css':sourceHash(source)};
// These page-specific styles follow the global stylesheet in the original order.
for(const name of ['catalog-facets','catalog-controls','checkout-account','stock-notify']){const raw=fs.readFileSync('public/css/'+name+'.css');sources[name+'.css']=sourceHash(raw);css+='\n'+raw;}
const tool=process.env.CSS_TOOLCHAIN_DIR||'../tmp/css-toolchain/node_modules';
const {transform}=require(tool+'/lightningcss');
const licenses=(source.match(/\/\*[\s\S]*?\*\//g)||[]).filter(s=>/copyright|license/i.test(s));
const output=Buffer.concat([Buffer.from(licenses.join('\n')+'\n'),transform({filename:'category.min.css',code:Buffer.from(css),minify:true}).code]);
fs.writeFileSync('public/css/category.min.css',output);
const report={sources,output_sha256:crypto.createHash('sha256').update(output).digest('hex'),content_classes:[...names].sort(),inputs:files,source_bytes:Buffer.byteLength(source),bytes:output.length,gzip_bytes:zlib.gzipSync(output).length,kept,dropped};
fs.writeFileSync('public/css/category.min.json',JSON.stringify(report,null,2)+'\n');console.log(JSON.stringify(report));
