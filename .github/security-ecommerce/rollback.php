<?php
if(PHP_SAPI!=='cli')exit(1);
$base=dirname(__DIR__);$siteArg=$argv[1]??'';$oldArg=$argv[2]??'';
$resolve=static fn($p)=>realpath(preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~',$p)?$p:$base.'/'.$p);
$site=$resolve($siteArg);$old=$resolve($oldArg);
if(!$site||!$old||!preg_match('/^security-ecommerce-[0-9]+-[0-9]+$/D',basename($old)))throw new RuntimeException('Invalid rollback root');
$receipt=json_decode(file_get_contents($old.'/receipt.json'),true,512,JSON_THROW_ON_ERROR);
$manifest=json_decode(file_get_contents($old.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);
if(($receipt['mode']??'')!=='publish'||is_file($old.'/rollback-receipt.json')||!is_dir($old.'/backup/vendor')||is_link($site.'/vendor'))throw new RuntimeException('Rollback is not available');
foreach($manifest['files']as$p=>$v){
 if(!preg_match('~^(?:app/|public/(?:js/|adminlte/my\.js$)|composer\.(?:json|lock)$)[A-Za-z0-9_./-]*$~D',$p)||str_contains($p,'..')||is_link($site.'/'.$p))throw new RuntimeException('Unsafe rollback path');
 if(!is_file($site.'/'.$p)||hash_file('sha256',$site.'/'.$p)!==$v['after'])throw new RuntimeException('Rollback blocked by post-release file drift: '.$p);
 if($v['before']!==null&&(!is_file($old.'/backup/files/'.$p)||hash('sha256',str_replace("\r\n","\n",file_get_contents($old.'/backup/files/'.$p)))!==$v['before']))throw new RuntimeException('Invalid original backup: '.$p);
}
// Restore existing application files while the mail bridge required by the current autoloader still exists.
foreach($manifest['files']as$p=>$v)if($v['before']!==null){$file=$site.'/'.$p;$tmp=$file.'.rollback-'.getmypid();if(!copy($old.'/backup/files/'.$p,$tmp)||!chmod($tmp,fileperms($old.'/backup/files/'.$p)&0777)||!rename($tmp,$file)||!touch($file))throw new RuntimeException('File rollback failed');}
$failed=$old.'/failed-live-vendor-'.getmypid();
if(!rename($site.'/vendor',$failed))throw new RuntimeException('Cannot preserve current vendor');
if(!rename($old.'/backup/vendor',$site.'/vendor')){rename($failed,$site.'/vendor');throw new RuntimeException('Cannot restore original vendor');}
foreach($manifest['files']as$p=>$v)if($v['before']===null&&is_file($site.'/'.$p)&&!unlink($site.'/'.$p))throw new RuntimeException('New file rollback failed');
foreach($manifest['files']as$p=>$v){$actual=is_file($site.'/'.$p)?hash('sha256',str_replace("\r\n","\n",file_get_contents($site.'/'.$p))):null;if($actual!==$v['before'])throw new RuntimeException('Restored hash mismatch');}
$cache=true;if(is_file($site.'/app/services/HtmlPageCache.php')){require_once $site.'/app/services/HtmlPageCache.php';$cache=(new \app\services\HtmlPageCache($site.'/tmp/html-page-cache'))->invalidate();}
$report=['status'=>'rolled_back','release'=>$receipt['revision'],'files'=>count($manifest['files']),'vendor_restored'=>true,'cache_invalidated'=>$cache,'at_moscow'=>(new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->format(DATE_ATOM)];
file_put_contents($old.'/rollback-receipt.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));file_put_contents(__DIR__.'/rollback-report.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));echo json_encode($report).PHP_EOL;
