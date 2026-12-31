<?php
/** CLI-only, exactly two public JS assets. No bootstrap, DB, dependencies or business actions. */
if(PHP_SAPI!=='cli')exit(1);
$package=__DIR__;$arg=$argv[1]??'';$mode=$argv[2]??'';
if(!preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~',$arg)){
 if(!preg_match('~^[A-Za-z0-9_./-]+$~D',$arg)||in_array('..',explode('/',$arg),true))throw new RuntimeException('Invalid site path');
 $arg=dirname($package).'/'.$arg;
}
$root=realpath($arg);if(!$root||!in_array($mode,['audit','publish','rollback'],true))throw new RuntimeException('Invalid root or mode');
$paths=['public/js/ecommerce.js','public/js/main.js'];$pointer=$root.'/tmp/.cart-search-release.json';
function ncReport(array $report):void{file_put_contents(__DIR__.'/report.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));chmod(__DIR__.'/report.json',0600);echo json_encode($report).PHP_EOL;}
function ncManifest(string $file):array{
 $m=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);$names=array_keys($m['files']??[]);sort($names);
 if($names!==['public/js/ecommerce.js','public/js/main.js'])throw new RuntimeException('Unexpected manifest scope');
 foreach($m['files']as$v)foreach(['before','after']as$k)if(!preg_match('/^[a-f0-9]{64}$/D',$v[$k]??''))throw new RuntimeException('Invalid manifest hash');
 return$m;
}
function ncHash(string $file):string{return hash('sha256',str_replace("\r\n","\n",file_get_contents($file)));}
function ncAtomic(string $source,string $target,int $mode):void{
 $temp=$target.'.navigation-'.bin2hex(random_bytes(6));
 try{if(!copy($source,$temp)||!chmod($temp,$mode)||!rename($temp,$target))throw new RuntimeException('Atomic asset replacement failed');}
 finally{if(is_file($temp))unlink($temp);}
}
function ncCache(string $root):bool{require_once $root.'/app/services/HtmlPageCache.php';return(new \app\services\HtmlPageCache($root.'/tmp/html-page-cache'))->invalidate();}
function ncHttp(array $files,string $version):void{
 if(getenv('NAVIGATION_HTTP_VERIFY')!=='1')return;
 $urls=['https://its-center.ru/'=>null,'https://its-center.ru/category/shiny-dlya-minipogruzchikov'=>null,'https://its-center.ru/product/6-50-10-12pr-ttf-qh207-134a5-superguider-shina-dlya-vilochnogo-pogruzchika'=>null];
 foreach($files as$p=>$v)$urls['https://its-center.ru/'.substr($p,7).'?navigation_release='.$v[$version]]=$v[$version];
 foreach($urls as$url=>$hash){$passed=false;for($i=0;$i<3;$i++){
  $curl=curl_init($url);$body='';curl_setopt_array($curl,[CURLOPT_PROXY=>'',CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>15,CURLOPT_NOBODY=>$hash===null,CURLOPT_HTTPHEADER=>['Cache-Control: no-cache'],CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$body){if(strlen($body)+strlen($chunk)>1048576)return 0;$body.=$chunk;return strlen($chunk);}]);
  $ok=curl_exec($curl);$status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);
  if($ok&&$status===200&&($hash===null||hash('sha256',str_replace("\r\n","\n",$body))===$hash)){$passed=true;break;}usleep(200000);
 }if(!$passed)throw new RuntimeException('Public HTTP or asset hash verification failed');}
}
function ncPointer(string $file,?string $release):void{
 if($release===null){if(is_file($file)&&!unlink($file))throw new RuntimeException('Pointer restore failed');return;}
 if(!preg_match('/^cart-search-[0-9]+-[0-9]+$/D',$release))throw new RuntimeException('Invalid release pointer');
 $temp=$file.'.navigation-'.getmypid();file_put_contents($temp,json_encode(['release'=>$release]));chmod($temp,0600);if(!rename($temp,$file))throw new RuntimeException('Release pointer write failed');
}
$installed=[];$restored=[];$before=[];$previous=null;$pointerChanged=false;
try{
 foreach(['public','public/js','tmp']as$p)if(is_link($root.'/'.$p)||!is_dir($root.'/'.$p))throw new RuntimeException('Unsafe site directory');
 foreach($paths as$p)if(is_link($root.'/'.$p)||!is_file($root.'/'.$p))throw new RuntimeException('Unsafe asset target');
 if(is_link($pointer))throw new RuntimeException('Unsafe release pointer');
 if(is_file($pointer)){$previous=json_decode(file_get_contents($pointer),true,512,JSON_THROW_ON_ERROR)['release']??null;if(!is_string($previous)||!preg_match('/^cart-search-[0-9]+-[0-9]+$/D',$previous))throw new RuntimeException('Invalid current release pointer');}
 if($mode==='rollback'){
  if(!$previous)throw new RuntimeException('No navigation release available');$old=dirname($package).'/'.$previous;
  if(is_link($old)||!is_dir($old)||is_file($old.'/rollback.json'))throw new RuntimeException('Rollback is unavailable');
  $manifest=ncManifest($old.'/manifest.json');$receipt=json_decode(file_get_contents($old.'/receipt.json'),true,512,JSON_THROW_ON_ERROR);
  foreach($paths as$p)if(ncHash($root.'/'.$p)!==$manifest['files'][$p]['after']||hash_file('sha256',$old.'/backup/'.$p)!==($receipt['before'][$p]['hash']??null))throw new RuntimeException('Rollback drift or backup mismatch');
  foreach($paths as$p){ncAtomic($old.'/backup/'.$p,$root.'/'.$p,$receipt['before'][$p]['mode']);$restored[]=$p;}
  foreach($paths as$p)if(hash_file('sha256',$root.'/'.$p)!==$receipt['before'][$p]['hash'])throw new RuntimeException('Rollback verification failed');
  if(!ncCache($root))throw new RuntimeException('Rollback HTML cache invalidation failed');ncHttp($manifest['files'],'before');ncPointer($pointer,$receipt['previous_release']??null);
  $report=['status'=>'rolled_back','revision'=>$receipt['revision'],'files'=>2,'at'=>gmdate(DATE_ATOM)];file_put_contents($old.'/rollback.json',json_encode($report));ncReport($report);exit;
 }
 if(is_file($package.'/receipt.json'))throw new RuntimeException('Release replay refused');
 $manifest=ncManifest($package.'/manifest.json');
 foreach($paths as$p){if(ncHash($root.'/'.$p)!==$manifest['files'][$p]['before'])throw new RuntimeException('Production asset drift: '.$p);if(hash_file('sha256',$package.'/'.$p)!==$manifest['files'][$p]['after'])throw new RuntimeException('Package hash mismatch: '.$p);$before[$p]=['hash'=>hash_file('sha256',$root.'/'.$p),'mode'=>fileperms($root.'/'.$p)&0777];}
 ncHttp($manifest['files'],'before');
 if($mode==='audit'){ncReport(['status'=>'audited','revision'=>$manifest['revision'],'files'=>2,'writes'=>0,'at'=>gmdate(DATE_ATOM),'http_verified'=>getenv('NAVIGATION_HTTP_VERIFY')==='1']);exit;}
 if(!preg_match('/^cart-search-[0-9]+-[0-9]+$/D',basename($package)))throw new RuntimeException('Invalid private release directory');
 foreach($paths as$p){$backup=$package.'/backup/'.$p;if(!is_dir(dirname($backup)))mkdir(dirname($backup),0700,true);if(!copy($root.'/'.$p,$backup)||hash_file('sha256',$backup)!==$before[$p]['hash'])throw new RuntimeException('Asset backup failed');chmod($backup,0600);}
 foreach($paths as$p)if(hash_file('sha256',$root.'/'.$p)!==$before[$p]['hash'])throw new RuntimeException('Concurrent asset drift');
 foreach($paths as$p){ncAtomic($package.'/'.$p,$root.'/'.$p,$before[$p]['mode']);$installed[]=$p;}
 foreach($paths as$p)if(hash_file('sha256',$root.'/'.$p)!==$manifest['files'][$p]['after'])throw new RuntimeException('Installed asset mismatch');
 if(!ncCache($root))throw new RuntimeException('HTML cache invalidation failed');ncHttp($manifest['files'],'after');
 $report=['status'=>'published','revision'=>$manifest['revision'],'files'=>2,'at_moscow'=>(new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->format(DATE_ATOM),'http_verified'=>getenv('NAVIGATION_HTTP_VERIFY')==='1','before'=>$before,'previous_release'=>$previous,'backup_retained'=>true];
 ncPointer($pointer,basename($package));$pointerChanged=true;
 if(file_put_contents($package.'/receipt.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES))===false)throw new RuntimeException('Receipt write failed');
 ncReport($report);
}catch(Throwable$e){
 if($mode==='rollback'){ncReport(['status'=>'rollback_failed','error'=>$e->getMessage(),'files_restored'=>count($restored),'rollback_complete'=>false,'at'=>gmdate(DATE_ATOM)]);exit($restored?2:1);}
 $errors=[];foreach(array_reverse($installed)as$p){try{ncAtomic($package.'/backup/'.$p,$root.'/'.$p,$before[$p]['mode']);if(hash_file('sha256',$root.'/'.$p)!==$before[$p]['hash'])throw new RuntimeException('Restore hash mismatch');}catch(Throwable$restore){$errors[]=$p;}}
 if($pointerChanged)try{ncPointer($pointer,$previous);}catch(Throwable$restore){$errors[]='release pointer';}
 $cacheRestored=null;if($installed)try{$cacheRestored=ncCache($root);}catch(Throwable$ignored){$cacheRestored=false;}
 ncReport(['status'=>$installed?'rolled_back_after_failure':'rejected','error'=>$e->getMessage(),'files_restored'=>count($installed)-count($errors),'files_rollback_complete'=>!$errors,'cache_invalidated'=>$cacheRestored,'rollback_complete'=>!$errors&&$cacheRestored!==false,'rollback_errors'=>$errors,'at'=>gmdate(DATE_ATOM)]);exit($errors||$cacheRestored===false?2:1);
}
