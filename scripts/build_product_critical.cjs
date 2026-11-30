// Conservative critical CSS: all classes from product/shared HTML and templates, all breakpoints.
// Full stylesheet still loads; never use this subset as the site's only CSS.
const fs=require('fs'),path=require('path'),zlib=require('zlib'),crypto=require('crypto');
const names=new Set(JSON.parse(fs.readFileSync('tools/css/product-critical-classes.json','utf8')));
const files=[];
function walk(dir){for(const e of fs.readdirSync(dir,{withFileTypes:true})){const p=path.join(dir,e.name);if(e.isDirectory())walk(p);else if(/\.php$/.test(e.name))files.push(p);}}
walk('app/views/itscenter/Product');walk('app/views/itscenter/partials');walk('app/widgets/product');
for(const p of files){const s=fs.readFileSync(p,'utf8').replace(/<\?php[\s\S]*?\?>|<\?=[\s\S]*?\?>/g,' ');for(const m of s.matchAll(/class\s*=\s*["']([^"']*)["']/g))for(const t of m[1].split(/\s+/))if(/^[a-zA-Z_-][\w-]*$/.test(t))names.add(t);}
fs.writeFileSync('tools/css/product-critical-classes.json',JSON.stringify([...names].sort(),null,2)+'\n');
const source=fs.readFileSync('public/css/site.bundle.min.css','utf8');
let kept=0,dropped=0;
function use(selector){if(selector.includes('\\'))return true;return selector.split(',').some(part=>[...part.matchAll(/\.([a-zA-Z_-][\w-]*)/g)].every(m=>names.has(m[1])));}
function subset(s){let out='',start=0,quote='',comment=false,paren=0;for(let i=0;i<s.length;i++){const c=s[i],n=s[i+1];if(comment){if(c==='*'&&n==='/'){comment=false;i++;}continue}if(quote){if(c==='\\'){i++;continue}if(c===quote)quote='';continue}if(c==='/'&&n==='*'){comment=true;i++;continue}if(c==='"'||c==="'"){quote=c;continue}if(c==='(')paren++;if(c===')')paren--;if(paren)continue;
if(c===';'){out+=s.slice(start,i+1);start=i+1;continue}if(c!=='{')continue;const header=s.slice(start,i).replace(/\/\*[\s\S]*?\*\//g,'').trim();let depth=1,j=i+1,q='',com=false;for(;j<s.length;j++){const x=s[j],y=s[j+1];if(com){if(x==='*'&&y==='/'){com=false;j++;}continue}if(q){if(x==='\\'){j++;continue}if(x===q)q='';continue}if(x==='/'&&y==='*'){com=true;j++;continue}if(x==='"'||x==="'"){q=x;continue}if(x==='{')depth++;if(x==='}'&&!--depth)break;}
if(depth)throw Error('Unbalanced CSS');const body=s.slice(i+1,j);if(/^@(media|supports|layer|container|document)\b/i.test(header)){const nested=subset(body);if(nested.trim())out+=header+'{'+nested+'}';}else if(header.startsWith('@')||use(header)){out+=header+'{'+body+'}';kept++;}else dropped++;i=j;start=j+1;}
return out;}
const css='/* Generated from site.bundle.min.css; full original stylesheet is loaded after first paint. */\n'+subset(source);
const {transform}=require('../tmp/css-toolchain/node_modules/lightningcss');const licenses=(source.match(/\/\*[\s\S]*?\*\//g)||[]).filter(x=>/copyright|license/i.test(x));
const min=Buffer.concat([Buffer.from(licenses.join('\n')+'\n'),transform({filename:'product.critical.css',code:Buffer.from(css),minify:true}).code]);
fs.writeFileSync('public/css/product.critical.css',min);fs.writeFileSync('public/css/product.critical.json',JSON.stringify({source_sha256:crypto.createHash('sha256').update(source).digest('hex'),bytes:min.length,gzip:zlib.gzipSync(min).length,kept,dropped},null,2)+'\n');console.log(fs.readFileSync('public/css/product.critical.json','utf8'));

