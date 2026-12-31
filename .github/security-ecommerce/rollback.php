<?php
if(PHP_SAPI!=='cli')exit(1);
$base=dirname(__DIR__);$siteArg=$argv[1]??'';$oldArg=$argv[2]??'';
$resolve=static fn($p)=>realpath(preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~',$p)?$p:$base.'/'.$p);
$site=$resolve($siteArg);$old=$resolve($oldArg);
if(!$site||!$old||!preg_match('/^security-ecommerce-[0-9]+-[0-9]+$/D',basename($old)))throw new RuntimeException('Invalid rollback root');
if(($argv[3]??'')==='diagnose'){
 $details=[];$vendorPaths=[$site.'/vendor',$site.'/vendor/autoload.php'];foreach(glob($old.'/failed-live-vendor-*')?:[]as$p){$vendorPaths[]=$p;$vendorPaths[]=$p.'/autoload.php';$vendorPaths[]=$p.'/composer';}
 foreach($vendorPaths as$p)if(file_exists($p))$details[]=['item'=>str_starts_with($p,$site)?'restored/'.substr($p,strlen($site)+1):'failed/'.basename($p),'mode'=>sprintf('%04o',fileperms($p)&0777)];
 $errors=[];foreach([$site.'/tmp/php_fatal.log',$site.'/tmp/errors.log',$site.'/public/error_log',$site.'/error_log',$site.'/php_error.log',$site.'/public/php_error.log']as$log){if(!is_file($log))continue;$f=fopen($log,'rb');fseek($f,max(0,filesize($log)-131072));$text=stream_get_contents($f);fclose($f);foreach(explode("\n",$text)as$line){$safe=null;if(preg_match('/Class [\x22\x27]([A-Za-z0-9_\\\\]+)[\x22\x27] not found/',$line,$m))$safe=['kind'=>'missing-class','symbol'=>$m[1]];elseif(preg_match('/Call to undefined (?:function|method) ([A-Za-z0-9_\\\\:]+)\(/',$line,$m))$safe=['kind'=>'undefined-call','symbol'=>$m[1]];elseif(str_contains($line,'Permission denied'))$safe=['kind'=>'permission-denied'];elseif(str_contains($line,'Failed opening required'))$safe=['kind'=>'required-file-unavailable'];elseif(str_contains($line,'Composer detected issues'))$safe=['kind'=>'composer-platform'];elseif(preg_match('/SQLSTATE\[([A-Z0-9]+)\]/',$line,$m))$safe=['kind'=>'sqlstate','code'=>$m[1]];if($safe){if(preg_match('/\[([0-9-]+ [0-9:]+)\]/',$line,$m))$safe['time']=$m[1];$errors[]=$safe;}}}
 $locations=[];$appLog=$site.'/tmp/errors.log';if(is_file($appLog)){$f=fopen($appLog,'rb');fseek($f,max(0,filesize($appLog)-131072));$text=stream_get_contents($f);fclose($f);foreach(explode("\n",$text)as$line){if(preg_match('/\[([0-9-]+ [0-9:]+)\].*\| Файл: (.*?) \| Строка: ([0-9]+)/u',$line,$m)){$file=str_starts_with($m[2],$site.'/')?substr($m[2],strlen($site)+1):basename($m[2]);$locations[]=['time'=>$m[1],'file'=>$file,'line'=>(int)$m[3]];}}}
 $incident=array_values(array_filter($locations,static fn($v)=>$v['time']>='2026-12-31 21:29:00'&&$v['time']<='2026-12-31 21:37:00'));
 $fatals=[];$fatalLog=$site.'/tmp/php_fatal.log';if(is_file($fatalLog)){$f=fopen($fatalLog,'rb');fseek($f,max(0,filesize($fatalLog)-131072));$text=stream_get_contents($f);fclose($f);foreach(explode("\n",$text)as$line){if(preg_match('/\[([0-9-]+ [0-9:]+)\].*?\| (.*?):([0-9]+) \|/',$line,$m)){$file=str_starts_with($m[2],$site.'/')?substr($m[2],strlen($site)+1):basename($m[2]);$fatals[]=['time'=>$m[1],'file'=>$file,'line'=>(int)$m[3]];}}}
 $required=[];if(isset($text))foreach(explode("\n",$text)as$line){if(preg_match("~Failed opening required '([^']+)'~",$line,$m)){$target=$m[1];$required[]=['relative'=>str_starts_with($target,$site.'/')?substr($target,strlen($site)+1):basename($target),'inside_site'=>str_starts_with($target,$site.'/')];}}$required=array_values(array_unique($required,SORT_REGULAR));
 $report=['failed_required_targets'=>$required,'fatal_locations'=>array_slice($fatals,-30),'status'=>'diagnostic','modes'=>$details,'technical_errors'=>array_slice($errors,-30),'incident_locations'=>$incident,'application_error_locations'=>array_slice($locations,-10)];file_put_contents(__DIR__.'/rollback-report.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));echo json_encode($report).PHP_EOL;exit;
}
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
