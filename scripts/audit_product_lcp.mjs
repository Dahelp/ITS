/** Repeatable cold-browser mobile Lighthouse audits. No forms, orders or account actions. */
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {execFileSync} from 'node:child_process';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const args=process.argv.slice(2);
const value=(prefix,fallback)=>args.find(x=>x.startsWith(prefix))?.slice(prefix.length)||fallback;
const runs=Number(value('--runs=','3'));
if(!Number.isInteger(runs)||runs<1||runs>5)throw Error('Use 1–5 sequential runs');
const url=args.find(x=>/^https?:/.test(x));
if(!url)throw Error('Pass a public product URL');
const parsed=new URL(url);
if(!['localhost','its.local','its-center.ru'].includes(parsed.hostname)||parsed.username||parsed.password||parsed.search||parsed.hash||!/^\/product\/[a-z0-9-]+$/.test(parsed.pathname))throw Error('Unsupported audit URL');
if(!process.env.CHROME_PATH)throw Error('Set CHROME_PATH to an isolated Chrome for Testing executable');
const toolchain=process.env.PERFORMANCE_TOOLCHAIN_DIR||[path.join(root,'tools/performance/node_modules'),path.join(root,'tmp/lcp-cli/tool/node_modules')].find(p=>fs.existsSync(path.join(p,'lighthouse')));
if(!toolchain)throw Error('Install tools/performance dependencies first');
const output=path.resolve(root,value('--out=','tmp/lcp-cli/acceptance'));
fs.mkdirSync(output,{recursive:true});
const samples=[];
for(let run=1;run<=runs;run++){
 console.log(`Mobile Lighthouse ${run}/${runs}: ${parsed.hostname}`);
 const name=path.join(output,`run-${run}`);
 execFileSync(process.execPath,[path.join(toolchain,'lighthouse/cli/index.js'),url,'--only-categories=performance','--output=json','--output=html','--output-path='+name,'--save-assets','--chrome-flags=--headless --no-first-run --no-default-browser-check --disable-extensions','--quiet'],{cwd:root,env:process.env,stdio:'inherit',timeout:120000});
 const report=JSON.parse(fs.readFileSync(name+'.report.json','utf8'));
 if(report.runtimeError)throw Error(report.runtimeError.message);
 const audits=report.audits;
 const sample={run,lcp_ms:audits['largest-contentful-paint'].numericValue,fcp_ms:audits['first-contentful-paint'].numericValue,cls:audits['cumulative-layout-shift'].numericValue,tbt_ms:audits['total-blocking-time'].numericValue,score:Math.round(report.categories.performance.score*100),version:report.lighthouseVersion,benchmarkIndex:report.environment.benchmarkIndex,throttling:report.configSettings.throttling,throttlingMethod:report.configSettings.throttlingMethod,warnings:report.runWarnings};
 samples.push(sample);console.log(JSON.stringify(sample));
}
const sorted=samples.map(s=>s.lcp_ms).sort((a,b)=>a-b);
const summary={at:new Date().toISOString(),url,runs,note:'Cold isolated Chrome profile per run; default Lighthouse mobile simulated 4G and 4× CPU. Server HTML cache may be warm.',samples,median_lcp_ms:sorted[Math.floor(sorted.length/2)],max_lcp_ms:sorted.at(-1),all_lcp_at_most_2500_ms:sorted.every(n=>Number.isFinite(n)&&n<=2500)};
fs.writeFileSync(path.join(output,'summary.json'),JSON.stringify(summary,null,2)+'\n');
console.log(JSON.stringify({median_lcp_ms:summary.median_lcp_ms,max_lcp_ms:summary.max_lcp_ms,passed:summary.all_lcp_at_most_2500_ms,report:path.join(output,'summary.json')}));
if(!summary.all_lcp_at_most_2500_ms)process.exitCode=2;
