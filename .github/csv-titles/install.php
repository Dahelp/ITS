<?php
if(PHP_SAPI!=='cli')exit(1);
$root=realpath($argv[1]??'');if(!$root||!is_file($root.'/config/init.php'))throw new RuntimeException('Invalid site');
$release=__DIR__;chdir($root);require $root.'/config/init.php';require CONF.'/db_bootstrap.php';
$manifest=json_decode(file_get_contents($release.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);
$plan=json_decode(file_get_contents($release.'/plan.json'),true,512,JSON_THROW_ON_ERROR);
$rules=json_decode(file_get_contents($release.'/rules.json'),true,512,JSON_THROW_ON_ERROR);
$backup=['files'=>[],'records'=>[]];
foreach($manifest as $m){$p=$root.'/'.$m['path'];$old=is_file($p)?file_get_contents($p):null;$hash=$old===null?null:hash('sha256',$old);$new=file_get_contents($release.'/'.$m['source']);if(!in_array($hash,[$m['before'],hash('sha256',$new)],true))throw new RuntimeException('File drift '.$m['path']);$backup['files'][$m['path']]=$old===null?null:base64_encode($old);}
$changes=[];
foreach($plan['changes'] as $c){$table=$c['table'];if(!in_array($table,['category','product','contents','content_type'],true))throw new RuntimeException('Invalid table');$key=$table==='content_type'?'param_url':'alias';$rows=R::getAll("SELECT id,title,description FROM `$table` WHERE `$key`=?",[$c['alias']]);if(count($rows)!==1)throw new RuntimeException('Record mismatch');$row=$rows[0];$path=($table==='category'?'/category/':($table==='product'?'/product/':($table==='content_type'?'/':'/'.($c['id']===8?'services':'promo').'/'))).$c['alias'];$rule=$rules[$path]??null;if(!$rule)throw new RuntimeException('CSV rule missing '.$path);$target=['title'=>$rule['after'],'description'=>$c['before']['description']];foreach($target as $f=>$value){if(!in_array($row[$f],[$c['before'][$f],$c['after'][$f],$value],true))throw new RuntimeException('Metadata drift '.$path.' '.$f);}if($row['title']!==$target['title']||$row['description']!==$target['description'])$changes[]=['table'=>$table,'id'=>(int)$row['id'],'before'=>$row,'after'=>$target];}
$models=R::getAll('SELECT t.alias,t.model,tt.name type,tm.name manufacturer FROM technics t JOIN technics_type tt ON tt.id=t.type_id JOIN technics_manufacturer tm ON tm.id=t.manufacturer_id');$matched=0;
foreach($models as $m){$rule=$rules['/technics/'.$m['alias']]??null;if(!$rule)continue;$expected="Шины на {$m['type']} {$m['manufacturer']} {$m['model']}";if(trim($expected)!==trim($rule['before']))throw new RuntimeException('CSV original heading mismatch '.$m['alias']);$matched++;}
if($matched!==56||count($rules)!==62)throw new RuntimeException('CSV scope mismatch');
$backup['records']=$changes;if(file_put_contents($release.'/backup.json',json_encode($backup,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT))===false)throw new RuntimeException('Backup failed');
$atomic=static function($path,$value){$tmp=tempnam(dirname($path),'.csv-title-');if($tmp===false||file_put_contents($tmp,$value)===false)throw new RuntimeException('Staging failed');if(str_ends_with($path,'.php')){exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($tmp).' 2>&1',$out,$code);if($code!==0){unlink($tmp);throw new RuntimeException('Lint failed');}}if(!rename($tmp,$path))throw new RuntimeException('Atomic replace failed');};
R::begin();try{
 foreach($manifest as $m)$atomic($root.'/'.$m['path'],file_get_contents($release.'/'.$m['source']));
 foreach($changes as $c){$b=$c['before'];$a=$c['after'];$n=R::exec("UPDATE `{$c['table']}` SET title=?,description=? WHERE id=? AND title <=> ? AND description <=> ?",[$a['title'],$a['description'],$c['id'],$b['title'],$b['description']]);if($n!==1)throw new RuntimeException('Concurrent metadata change');}
 R::commit();
}catch(Throwable $e){R::rollback();foreach($backup['files'] as $p=>$value){if($value===null){if(is_file($root.'/'.$p))unlink($root.'/'.$p);}else{$atomic($root.'/'.$p,base64_decode($value));}}throw $e;}
\app\services\HtmlCacheInvalidator::finishAutocommitMutation();$cache=\app\services\HtmlPageCache::instance()->invalidate();
$receipt=['mode'=>'csv_titles','time_utc'=>gmdate('c'),'csv_titles'=>62,'equipment_rules'=>56,'other_records'=>6,'descriptions_restored'=>true,'outside_csv_equipment_restored'=>true,'html_cache_invalidated'=>$cache,'files'=>[]];foreach($manifest as $m)$receipt['files'][$m['path']]=hash_file('sha256',$root.'/'.$m['path']);file_put_contents($release.'/receipt.json',json_encode($receipt,JSON_PRETTY_PRINT));echo json_encode($receipt).PHP_EOL;
