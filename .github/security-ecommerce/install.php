<?php
/** CLI-only bounded release, preflight rehearsal and complete rollback. No application bootstrap/DB/mail. */
if(PHP_SAPI!=='cli')exit(1);
$package=__DIR__;$requested=$argv[1]??'';$mode=$argv[2]??'';
if($requested!==''&&!preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~',$requested)){
 if(!preg_match('~^[A-Za-z0-9_./-]+$~D',$requested)||in_array('..',explode('/',$requested),true))throw new RuntimeException('Unsafe relative site path');
 $requested=dirname($package).'/'.$requested;
}
$site=$requested!==''?realpath($requested):false;
if(!$site||!in_array($mode,['audit','publish'],true)||file_exists($package.'/receipt.json')){file_put_contents($package.'/report.json',json_encode(['mode'=>$mode,'error'=>'Invalid site root, mode or release replay','writes'=>0]));fwrite(STDERR,"Invalid site root, mode or release replay\n");exit(1);}
$manifest=json_decode(file_get_contents($package.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);
$hashes=json_decode(file_get_contents($package.'/dependency-hashes.json'),true,512,JSON_THROW_ON_ERROR);
function releasePath(string $root,string $relative):string{
 if(!preg_match('~^(?:app/|public/(?:js/|adminlte/my\.js$)|composer\.(?:json|lock)$)[A-Za-z0-9_./-]*$~D',$relative)||str_contains($relative,'..'))throw new RuntimeException('Protected release path');
 $dest=$root.'/'.$relative;$cursor=$dest;while(!file_exists($cursor)&&!is_link($cursor))$cursor=dirname($cursor);
 if(is_link($cursor)||!str_starts_with(str_replace('\\','/',realpath($cursor)).'/',rtrim(str_replace('\\','/',$root),'/').'/'))throw new RuntimeException('Unsafe release target');
 return $dest;
}
function releaseCopy(string $from,string $to):void{
 if(is_link($from))throw new RuntimeException('Symlink refused');
 if(is_dir($from)){if(!is_dir($to)&&!mkdir($to,0755,true))throw new RuntimeException('Directory copy failed');foreach(new FilesystemIterator($from,FilesystemIterator::SKIP_DOTS)as$item)releaseCopy($item->getPathname(),$to.'/'.$item->getFilename());}
 else {if(!is_dir(dirname($to)))mkdir(dirname($to),0755,true);if(!copy($from,$to))throw new RuntimeException('File copy failed');chmod($to,fileperms($from)&0777);}
}
function releaseRemove(string $target,string $root):void{
 if(!file_exists($target))return;
 $real=realpath($target);$base=realpath($root);
 if(!$real||!$base||!str_starts_with(str_replace('\\','/',$real),rtrim(str_replace('\\','/',$base),'/').'/')||is_link($target))throw new RuntimeException('Unsafe staged removal');
 if(is_dir($target)){foreach(new FilesystemIterator($target,FilesystemIterator::SKIP_DOTS)as$item)releaseRemove($item->getPathname(),$root);rmdir($target);}else unlink($target);
}
function releaseRuntimeModes(string $target,string $live,int $fileMode,int $dirMode):void{
 if(is_link($target)||is_link($live))throw new RuntimeException('Runtime symlink refused');
 if(file_exists($live)&&fileowner($target)!==fileowner($live))throw new RuntimeException('Runtime owner differs; explicit hosting review required');
 if(!chmod($target,file_exists($live)?fileperms($live)&0777:(is_dir($target)?$dirMode:$fileMode)))throw new RuntimeException('Runtime permissions failed');
 if(is_dir($target))foreach(new FilesystemIterator($target,FilesystemIterator::SKIP_DOTS)as$item)releaseRuntimeModes($item->getPathname(),$live.'/'.$item->getFilename(),$fileMode,$dirMode);
}
function releaseContext(string $file):?string{
 if(PHP_OS_FAMILY==='Windows')return null;
 $stat=is_executable('/usr/bin/stat')?'/usr/bin/stat':(is_executable('/bin/stat')?'/bin/stat':null);
 if(!$stat)return null;$lines=[];exec(escapeshellarg($stat).' -c %C -- '.escapeshellarg($file).' 2>/dev/null',$lines,$code);
 $context=trim(implode('',$lines));return $code===0&&$context!==''&&$context!=='?'?$context:null;
}
function releaseRun(string $file):void{passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg($file),$code);if($code)throw new RuntimeException('Release test failed: '.basename($file));}
function releaseLint(string $file):void{exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($file).' 2>&1',$output,$code);if($code)throw new RuntimeException('Release PHP syntax check failed');}
$before=[];$installed=[];$vendorMoved=false;$vendorInstalled=false;$stage=$site.'/tmp/.security-ecommerce-stage-'.bin2hex(random_bytes(6));$backup=$package.'/backup';
try{
 if(PHP_VERSION_ID<80200)throw new RuntimeException('PHP 8.2 or newer is required');
 if(is_link($site.'/vendor')||!is_dir($site.'/vendor'))throw new RuntimeException('Vendor directory unavailable');
 if(!is_dir($site.'/tmp')||is_link($site.'/tmp')||str_replace('\\','/',realpath($site.'/tmp'))!==str_replace('\\','/',$site.'/tmp'))throw new RuntimeException('Private staging parent unavailable');
 foreach($manifest['files']as$path=>$v){
  $file=releasePath($site,$path);$actual=is_file($file)?hash_file('sha256',$file):null;
  if($actual!==$v['before']&&(!is_file($file)||hash('sha256',str_replace("\r\n","\n",file_get_contents($file)))!==$v['before']))throw new RuntimeException('Production drift: '.$path);
  if(hash_file('sha256',$package.'/files/'.$path)!==$v['after'])throw new RuntimeException('Package mismatch: '.$path);
  if(str_ends_with($path,'.php'))releaseLint($package.'/files/'.$path);
  $modeSource=str_starts_with($path,'public/')?$site.'/public/js/main.js':$site.'/app/services/HtmlPageCache.php';
  $before[$path]=['hash'=>$actual,'mode'=>fileperms(is_file($file)?$file:$modeSource)&0777];
 }
 foreach($hashes as$path=>$hash){if(!preg_match('~^vendor/[A-Za-z0-9_ ./-]+$~D',$path)||str_contains($path,'..')||str_starts_with($path,'vendor/ishop/'))throw new RuntimeException('Invalid dependency path');if(hash_file('sha256',$package.'/dependencies/'.$path)!==$hash)throw new RuntimeException('Dependency artifact mismatch');}
 $oldLock=json_decode(file_get_contents($site.'/composer.lock'),true,512,JSON_THROW_ON_ERROR);$newLock=json_decode(file_get_contents($package.'/files/composer.lock'),true,512,JSON_THROW_ON_ERROR);
 $installedMeta=json_decode(file_get_contents($site.'/vendor/composer/installed.json'),true,512,JSON_THROW_ON_ERROR);$installedPackages=$installedMeta['packages']??$installedMeta;
 $vendorStamp=hash_file('sha256',$site.'/vendor/composer/installed.json');
 $versions=[];foreach($installedPackages as$p)$versions[$p['name']]=$p['version'];
 $expected=[];foreach($oldLock['packages']as$p)$expected[$p['name']]=$p['version'];
 foreach($expected as$name=>$version)if(!isset($versions[$name])||ltrim($versions[$name],'v')!==ltrim($version,'v'))throw new RuntimeException('Installed dependency drift: '.$name);
 foreach($versions as$name=>$version)if(!isset($expected[$name]))throw new RuntimeException('Unmanaged Composer package requires review: '.$name);
 mkdir($stage,0700,true);releaseCopy($site.'/vendor',$stage.'/vendor');
 $oldPackages=[];$newPackages=[];
 foreach($oldLock['packages']as$p)$oldPackages[$p['name']]=$p;
 foreach($newLock['packages']as$p)$newPackages[$p['name']]=$p;
 $identity=static fn($p)=>[$p['version'],$p['source']['reference']??null,$p['dist']['reference']??null];
 $changed=[];$preserved=[];
 foreach(array_unique(array_merge(array_keys($oldPackages),array_keys($newPackages)))as$name){
  if(!preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D',$name))throw new RuntimeException('Invalid package name');
  if(isset($oldPackages[$name],$newPackages[$name])&&$identity($oldPackages[$name])===$identity($newPackages[$name])){$preserved[]=$name;continue;}
  $changed[]=$name;releaseRemove($stage.'/vendor/'.$name,$stage);
  if(isset($newPackages[$name]))releaseCopy($package.'/dependencies/vendor/'.$name,$stage.'/vendor/'.$name);
 }
 // Keep exact live bytes/configuration of unchanged packages, including existing compatibility patches.
 foreach(['composer','bin','autoload.php']as$name){releaseRemove($stage.'/vendor/'.$name,$stage);if(file_exists($package.'/dependencies/vendor/'.$name))releaseCopy($package.'/dependencies/vendor/'.$name,$stage.'/vendor/'.$name);}
 releaseRuntimeModes($stage.'/vendor',$site.'/vendor',fileperms($site.'/vendor/autoload.php')&0777,fileperms($site.'/vendor')&0777);
 $oldContext=releaseContext($site.'/vendor/autoload.php');$newContext=releaseContext($stage.'/vendor/autoload.php');
 if($oldContext!==$newContext)throw new RuntimeException('Runtime security context differs; hosting review required');
 releaseCopy($package.'/files/app',$stage.'/app');releaseCopy($package.'/tests',$stage.'/tests');
 releaseRuntimeModes($stage.'/app',$site.'/app',fileperms($site.'/app/services/HtmlPageCache.php')&0777,fileperms($site.'/app')&0777);
 releaseRun($stage.'/tests/DependencyCompatibilityTest.php');releaseRun($stage.'/tests/EcommerceTest.php');
 $webCheck=null;if(getenv('SECURITY_WEB_CHECK')==='1'){require_once $package.'/web-preflight.php';$webCheck=releaseWebPreflight($site,$stage);}
 $report=['mode'=>$mode,'revision'=>$manifest['revision'],'checked_at'=>date(DATE_ATOM),'application_files'=>count($before),'dependency_files'=>count($hashes),'changed_packages'=>$changed,'preserved_packages'=>$preserved,'php'=>PHP_VERSION,'composer_php82'=>is_executable('/usr/local/bin/composer-php8.2')||is_executable('/usr/bin/composer-php8.2'),'writes'=>0,'tests'=>'passed'];
 $report['staging_inside_site']=true;$report['security_context_checked']=$oldContext!==null;
 $report['web_loader_preflight']=$webCheck;
 if($mode==='audit'){releaseRemove($stage,$site.'/tmp');file_put_contents($package.'/report.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));echo json_encode($report).PHP_EOL;exit;}
 if(!is_dir($backup))mkdir($backup,0700,true);
 foreach($before as$path=>$v)if($v['hash']!==null)releaseCopy($site.'/'.$path,$backup.'/files/'.$path);
 // Recheck immediately before the first live write.
 foreach($before as$path=>$v)if((is_file($site.'/'.$path)?hash_file('sha256',$site.'/'.$path):null)!==$v['hash'])throw new RuntimeException('Concurrent file drift');
 if(hash_file('sha256',$site.'/vendor/composer/installed.json')!==$vendorStamp)throw new RuntimeException('Concurrent dependency drift');
 $paths=array_keys($before);usort($paths,static function($a,$b){$rank=static fn($p)=>str_starts_with($p,'public/')?0:(str_starts_with($p,'app/services/')?1:2);return$rank($a)<=>$rank($b);});
 $install=static function(string $path)use($site,$package,$before,&$installed):void{$dest=releasePath($site,$path);if(!is_dir(dirname($dest))){$ancestor=dirname($dest);while(!is_dir($ancestor))$ancestor=dirname($ancestor);if(!mkdir(dirname($dest),fileperms($ancestor)&0777,true))throw new RuntimeException('Application directory creation failed');}$temp=$dest.'.security-'.getmypid();if(!copy($package.'/files/'.$path,$temp)||!chmod($temp,$before[$path]['mode'])||!rename($temp,$dest))throw new RuntimeException('Application install failed');$installed[]=$path;};
 // Additive services (including the mail bridge) must exist before the new autoloader is visible.
 foreach($paths as$path)if(str_starts_with($path,'public/')||str_starts_with($path,'app/services/'))$install($path);
 if(!rename($site.'/vendor',$backup.'/vendor'))throw new RuntimeException('Vendor backup failed');$vendorMoved=true;
 if(!rename($stage.'/vendor',$site.'/vendor'))throw new RuntimeException('Vendor install failed');$vendorInstalled=true;
 foreach($paths as$path)if(!str_starts_with($path,'public/')&&!str_starts_with($path,'app/services/'))$install($path);
 foreach($manifest['files']as$path=>$v)if(hash_file('sha256',$site.'/'.$path)!==$v['after'])throw new RuntimeException('Installed hash mismatch');
 // Rehearse again with the installed vendor and application paths, without bootstrap/DB.
 $liveTest=$package.'/live-smoke.php';$test=file_get_contents($package.'/tests/DependencyCompatibilityTest.php');$test=str_replace("dirname(__DIR__).'/vendor/autoload.php'",var_export($site.'/vendor/autoload.php',true),$test);file_put_contents($liveTest,$test);releaseRun($liveTest);
 require_once $site.'/app/services/HtmlPageCache.php';if(!(new \app\services\HtmlPageCache($site.'/tmp/html-page-cache'))->invalidate())throw new RuntimeException('HTML cache invalidation failed');
 releaseRemove($stage,$site.'/tmp');
 $report['writes']=count($installed);$report['published_at_moscow']=(new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->format(DATE_ATOM);$report['backup_retained']=true;
 file_put_contents($package.'/receipt.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));file_put_contents($package.'/report.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));echo json_encode($report).PHP_EOL;
}catch(Throwable$e){
 $rollbackErrors=[];
 foreach(array_reverse($installed)as$path){try{$file=$site.'/'.$path;if($before[$path]['hash']===null){if(is_file($file)&&!unlink($file))throw new RuntimeException('New file removal failed');}else{if(!rename($backup.'/files/'.$path,$file)||hash_file('sha256',$file)!==$before[$path]['hash'])throw new RuntimeException('File restore failed');chmod($file,$before[$path]['mode']);}}catch(Throwable$restoreError){$rollbackErrors[]=$path;}}
 if($vendorInstalled&&is_dir($site.'/vendor')&&!rename($site.'/vendor',$package.'/failed-vendor-'.getmypid()))$rollbackErrors[]='new vendor move';
 if($vendorMoved&&!rename($backup.'/vendor',$site.'/vendor'))$rollbackErrors[]='old vendor restore';
 try{if(is_dir($stage))releaseRemove($stage,$site.'/tmp');}catch(Throwable$cleanupError){$rollbackErrors[]='private stage cleanup';}
 $report=['mode'=>$mode,'error'=>$e->getMessage(),'rolled_back'=>count($installed),'vendor_restored'=>$vendorMoved&&!in_array('old vendor restore',$rollbackErrors,true),'rollback_complete'=>!$rollbackErrors,'rollback_errors'=>$rollbackErrors,'at'=>date(DATE_ATOM)];file_put_contents($package.'/report.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));fwrite(STDERR,($rollbackErrors?'CRITICAL rollback incomplete; ':'').$e->getMessage().PHP_EOL);exit($rollbackErrors?2:1);
}
