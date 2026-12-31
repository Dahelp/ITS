const urls=['https://its-center.ru/','https://its-center.ru/category/shiny-dlya-minipogruzchikov','https://its-center.ru/product/6-50-10-12pr-ttf-qh207-134a5-superguider-shina-dlya-vilochnogo-pogruzchika'];
async function check(fetcher=fetch,pause=ms=>new Promise(r=>setTimeout(r,ms))){
 const results=[];
 for(const url of urls){let status=null;for(let attempt=0;attempt<5;attempt++){
  try{const response=await fetcher(url,{method:'HEAD',redirect:'error',signal:AbortSignal.timeout(15000),headers:{'Cache-Control':'no-cache','User-Agent':'ITS-release-health/1.0'}});status=response.status;}catch{status=null;}
  if(status===200)break;if(attempt<4)await pause(2000);
 }results.push({url,status});}
 if(results.some(r=>r.status!==200))throw new Error('Public HEAD health check failed: '+JSON.stringify(results));
 return results;
}
module.exports={check};
if(require.main===module)check().then(r=>console.log(JSON.stringify({public_health:'passed',results:r}))).catch(e=>{console.error(e.message);process.exitCode=1;});
