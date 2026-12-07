<?php
if(PHP_SAPI!=='cli')exit(1);
$root=realpath($argv[1]??'');if(!$root||!is_file($root.'/config/init.php'))throw new RuntimeException('Invalid site');
$release=__DIR__;$manifest=json_decode(file_get_contents($release.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);
$target=$root.'/app/controllers/TechnicsController.php';$before=file_get_contents($target);$after=file_get_contents($release.'/TechnicsController.php');
if(!in_array(hash('sha256',$before),[$manifest['controller_before'],hash('sha256',$after)],true))throw new RuntimeException('Controller drift');
$backup=['controller'=>base64_encode($before),'obsolete'=>[]];
foreach($manifest['remove'] as $path=>$hash){if(is_file($root.'/'.$path)){if(hash_file('sha256',$root.'/'.$path)!==$hash)throw new RuntimeException('Obsolete file changed');$backup['obsolete'][$path]=base64_encode(file_get_contents($root.'/'.$path));}}
require $root.'/config/init.php';require CONF.'/db_bootstrap.php';
$models=R::getAll('SELECT t.alias,t.model,tt.name type,tm.name manufacturer FROM technics t JOIN technics_type tt ON tt.id=t.type_id JOIN technics_manufacturer tm ON tm.id=t.manufacturer_id');
$rules=is_file($root.'/app/data/title-h1-csv-20261207.json')?json_decode(file_get_contents($root.'/app/data/title-h1-csv-20261207.json'),true):[];$matches=0;
foreach($models as $m){$title='Шины на '.str_replace('колесный','колёсный',mb_strtolower($m['type'],'UTF-8'))." {$m['manufacturer']} {$m['model']} — купить, цена";if(isset($rules['/technics/'.$m['alias']])){if($title!==$rules['/technics/'.$m['alias']]['after'])throw new RuntimeException('CSV example mismatch '.$m['alias']);$matches++;}}
if($rules&&$matches!==56)throw new RuntimeException('CSV example count mismatch');
if(file_put_contents($release.'/backup.json',json_encode($backup))===false)throw new RuntimeException('Backup failed');
$atomic=static function($path,$value){$tmp=tempnam(dirname($path),'.title-');if($tmp===false||file_put_contents($tmp,$value)===false)throw new RuntimeException('Stage failed');exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($tmp).' 2>&1',$out,$code);if($code!==0){unlink($tmp);throw new RuntimeException('Lint failed');}if(!rename($tmp,$path))throw new RuntimeException('Replace failed');};
try{$atomic($target,$after);foreach($backup['obsolete'] as $path=>$value)if(!unlink($root.'/'.$path))throw new RuntimeException('Cleanup failed');}catch(Throwable $e){$atomic($target,$before);foreach($backup['obsolete'] as $path=>$value)file_put_contents($root.'/'.$path,base64_decode($value));throw $e;}
$cache=\app\services\HtmlPageCache::instance()->invalidate();$receipt=['mode'=>'common_technics_title','models'=>count($models),'csv_examples_matched'=>$matches,'description_changed'=>false,'database_writes'=>0,'html_cache_invalidated'=>$cache,'controller_sha256'=>hash_file('sha256',$target),'removed_obsolete_files'=>array_keys($backup['obsolete'])];file_put_contents($release.'/receipt.json',json_encode($receipt,JSON_PRETTY_PRINT));echo json_encode($receipt).PHP_EOL;
