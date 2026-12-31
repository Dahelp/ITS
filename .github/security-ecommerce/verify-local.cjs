const cp=require('node:child_process'),fs=require('node:fs');
fs.mkdirSync('tmp',{recursive:true});
const commands=[
 ['node','tests/SecurityWebPreflightTest.cjs'],
 ['node','tests/SecurityHealthTest.cjs'],
 ['node','tests/SecurityManifestTest.cjs'],
 ['php','tests/SecurityRemediationTest.php'],['php','tests/DependencyCompatibilityTest.php'],['php','tests/CronFeedSecurityTest.php'],
 ['node','tests/EcommerceTest.cjs'],['php','tests/EcommerceTest.php'],['node','tests/EcommerceClaimTest.cjs'],
 ['node','tests/CartResponseTest.js'],['php','tests/CartStateTest.php'],['php','tests/CartQuantityTest.php'],['php','tests/CartPromoTest.php'],['php','tests/CartClearTest.php'],['php','tests/CartRepeatTest.php'],['php','tests/GuestCartReadTest.php'],
 ['php','tests/CheckoutGuestFlowTest.php'],['php','tests/CheckoutPaymentTest.php'],['node','tests/CheckoutProgressTest.js'],['node','tests/CheckoutModeTest.cjs'],['php','tests/CheckoutAccountMailTest.php'],['php','tests/OrderPaymentMailTest.php'],['php','tests/CheckoutCompanyTest.php'],['php','tests/CompanyCardDownloadTest.php'],
 ['node','tests/GuestFavoritesTest.cjs'],['php','tests/LeadFormTest.php'],['node','tests/LeadFormsClientTest.cjs'],['php','tests/CompleteInventoryTest.php'],['node','tests/PdfLazyAssetsTest.cjs'],['node','tests/DeploymentGuardTest.cjs']
];
const results=[];for(const [tool,file]of commands){const r=cp.spawnSync(tool,[file],{encoding:'utf8'});results.push({command:tool+' '+file,exit:r.status});console.log((r.status===0?'PASS ':'FAIL ')+file);if(r.status!==0)console.log(r.stdout+r.stderr);}
fs.writeFileSync('../../local-tests.json',JSON.stringify(results,null,2));if(results.some(r=>r.exit!==0))process.exitCode=1;
