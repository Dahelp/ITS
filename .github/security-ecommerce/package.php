<?php
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__,2);$dest=getenv('SECURITY_PACKAGE_DIR')?:'/tmp/security-ecommerce-package';
if(file_exists($dest))throw new RuntimeException('Package directory already exists');
mkdir($dest,0700,true);
$manifest=json_decode(file_get_contents(__DIR__.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);
function packageCopy(string $from,string $to):void{if(is_link($from))throw new RuntimeException('Package symlink refused');if(is_dir($from)){if(!is_dir($to))mkdir($to,0755,true);foreach(new FilesystemIterator($from,FilesystemIterator::SKIP_DOTS)as$item)packageCopy($item->getPathname(),$to.'/'.$item->getFilename());}else{if(!is_dir(dirname($to)))mkdir(dirname($to),0755,true);if(!copy($from,$to))throw new RuntimeException('Package copy failed');chmod($to,fileperms($from)&0777);}}
foreach($manifest['files']as$path=>$v){
 if(!preg_match('~^(?:app/|public/(?:js/|adminlte/my\.js$)|composer\.(?:json|lock)$)[A-Za-z0-9_./-]*$~D',$path)||str_contains($path,'..'))throw new RuntimeException('Invalid package path');
 $body=str_replace("\r\n","\n",file_get_contents($root.'/'.$path));
 if(hash('sha256',$body)!==$v['after'])throw new RuntimeException('Source drift: '.$path);
 $target=$dest.'/files/'.$path;if(!is_dir(dirname($target)))mkdir(dirname($target),0755,true);file_put_contents($target,$body);
}
foreach(new FilesystemIterator($root.'/vendor',FilesystemIterator::SKIP_DOTS)as$item){if($item->getFilename()==='ishop')continue;packageCopy($item->getPathname(),$dest.'/dependencies/vendor/'.$item->getFilename());}
$hashes=[];$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dest.'/dependencies/vendor',FilesystemIterator::SKIP_DOTS));foreach($iterator as$file){if($file->isLink())throw new RuntimeException('Dependency symlink');if($file->isFile())$hashes[str_replace('\\','/',substr($file->getPathname(),strlen($dest.'/dependencies/')))]=hash_file('sha256',$file->getPathname());}
file_put_contents($dest.'/dependency-hashes.json',json_encode($hashes,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
$manifest['revision']=getenv('GITHUB_SHA')?:$manifest['revision'];file_put_contents($dest.'/manifest.json',json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));copy(__DIR__.'/install.php',$dest.'/install.php');
foreach(['DependencyCompatibilityTest.php','EcommerceTest.php']as$test)packageCopy($root.'/tests/'.$test,$dest.'/tests/'.$test);
packageCopy(__DIR__.'/rollback.php',$dest.'/rollback.php');
foreach(['web-preflight.php','web-preflight-template.php']as$file)packageCopy(__DIR__.'/'.$file,$dest.'/'.$file);
echo 'Bounded package: '.count($manifest['files']).' application files; '.count($hashes)." dependency files\n";
