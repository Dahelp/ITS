<?php
// Bounded production release; only two code files and six metadata records.
if (PHP_SAPI !== 'cli') exit(1);
$root=realpath($argv[1]??'');$mode=$argv[2]??'';
if(!$root || !is_file($root.'/config/init.php') || !in_array($mode,['audit','publish'],true)) throw new RuntimeException('Invalid arguments');
$release=__DIR__;chdir($root);
$_SERVER['HTTP_HOST']='its-center.ru';$_SERVER['HTTPS']='on';$_SERVER['PHP_SELF']='/index.php';
require $root.'/config/init.php';require CONF.'/db_bootstrap.php';
$plan=json_decode(file_get_contents($release.'/plan.json'),true,512,JSON_THROW_ON_ERROR);
$controller='app/controllers/TechnicsController.php';$service='app/services/TechnicsMetadata.php';
$before=file_get_contents($root.'/'.$controller);
$old='$title = "Шины на {$type->name} {$manufacturer->name} {$technics->model}";' . "\n" . '    $description = "Компания «ИТС-Центр» предлагает купить новую высококачественную и надежную резину на спецтехнику по выгодным ценам. {$type->name} {$manufacturer->name} {$technics->model} отличается удобным управлением, простотой обслуживания и долговечностью.";';
$new='$seo = \\app\\services\\TechnicsMetadata::build((string)$type->name, (string)$manufacturer->name, (string)$technics->model);'."\n".'    $title = $seo[\'title\'];'."\n".'    $description = $seo[\'description\'];';
$normalized=str_replace("\r\n","\n",$before);
if(substr_count($normalized,$old)!==1 && substr_count($normalized,$new)!==1) throw new RuntimeException('Unexpected production controller; patch refused');
$after=str_replace($old,$new,$normalized);
if(str_contains($before,"\r\n")) $after=str_replace("\n","\r\n",$after);
$serviceAfter=file_get_contents($release.'/TechnicsMetadata.php');
if(is_file($root.'/'.$service) && file_get_contents($root.'/'.$service)!==$serviceAfter) throw new RuntimeException('Existing service differs');
$changes=[];
foreach($plan['changes'] as $c) {
    $table=$c['table'];if(!in_array($table,['category','product','contents','content_type'],true))throw new RuntimeException('Invalid table');
    $key=$table==='content_type'?'param_url':'alias';
    $rows=R::getAll("SELECT id,title,description FROM `$table` WHERE `$key`=?",[$c['alias']]);
    if(count($rows)!==1)throw new RuntimeException('Scope mismatch '.$c['alias']);
    $row=$rows[0];$fields=['title','description'];$diff=[];
    foreach($fields as $f) {
        if($row[$f]===$c['after'][$f])continue;
        if($row[$f]!==$c['before'][$f])throw new RuntimeException('Production field changed: '.$c['alias'].' '.$f);
        $diff[$f]=$c['after'][$f];
    }
    if($table==='category' && R::getCell("SELECT COUNT(*) FROM plagins_inseo WHERE tip='category' AND category_id=? AND hide='show'",[$row['id']])) throw new RuntimeException('Category has active InSEO');
    if($diff)$changes[]=['table'=>$table,'id'=>(int)$row['id'],'before'=>$row,'after'=>$diff];
}
$inventory=['sitemap_urls'=>[], 'technics'=>R::getRow("SELECT COUNT(*) total,SUM(hide='show') visible FROM technics"),'metadata_changes'=>$changes,'controller_before_sha256'=>hash('sha256',$before)];
$xml=simplexml_load_file($root.'/public/cron/sitemap.xml');if(!$xml)throw new RuntimeException('Missing sitemap');
foreach($xml->url as $u)$inventory['sitemap_urls'][]=(string)$u->loc;
foreach(R::getAll("SELECT param_url FROM content_type WHERE hide='show' AND param_url<>''") as $row)$inventory['sitemap_urls'][]='https://its-center.ru/'.trim($row['param_url'],'/');
$inventory['sitemap_urls'][]='https://its-center.ru/';
foreach(R::getAll("SELECT alias FROM technics WHERE hide='show' AND alias<>''") as $row)$inventory['technics_urls'][]='https://its-center.ru/technics/'.$row['alias'];
$inventory['sitemap_urls']=array_values(array_unique($inventory['sitemap_urls']));
$models=R::getAll('SELECT t.model,tt.name type,tm.name manufacturer FROM technics t JOIN technics_type tt ON tt.id=t.type_id JOIN technics_manufacturer tm ON tm.id=t.manufacturer_id');
require_once $release.'/TechnicsMetadata.php';
$titles=[];$descriptions=[];$matches=0;
foreach($models as $m){$seo=\app\services\TechnicsMetadata::build($m['type'],$m['manufacturer'],$m['model']);if(mb_strtolower($seo['title'])===mb_strtolower("Шины на {$m['type']} {$m['manufacturer']} {$m['model']}"))$matches++;$titles[$seo['title']]=($titles[$seo['title']]??0)+1;$descriptions[$seo['description']]=($descriptions[$seo['description']]??0)+1;}
$inventory['technics_generated_check']=['checked'=>count($models),'title_h1_matches'=>$matches,'duplicate_title_groups'=>count(array_filter($titles,fn($n)=>$n>1)),'duplicate_description_groups'=>count(array_filter($descriptions,fn($n)=>$n>1))];
file_put_contents($release.'/inventory.json',json_encode($inventory,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
if($mode==='audit'){echo json_encode(['mode'=>$mode,'sitemap_urls'=>count($inventory['sitemap_urls']),'metadata_changes'=>count($changes)]).PHP_EOL;exit;}
if(is_file($release.'/receipt.json'))throw new RuntimeException('Already applied');
$backup=['controller_base64'=>base64_encode($before),'service_existed'=>is_file($root.'/'.$service),'changes'=>$changes];
if(file_put_contents($release.'/backup.json',json_encode($backup,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))===false)throw new RuntimeException('Backup failed');
$atomic=static function($path,$value){$tmp=tempnam(dirname($path),'.seo-');if($tmp===false||file_put_contents($tmp,$value)===false)throw new RuntimeException('Stage failed');$cmd=escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($tmp).' 2>&1';exec($cmd,$output,$code);if($code!==0){unlink($tmp);throw new RuntimeException('Lint failed');}if(!rename($tmp,$path))throw new RuntimeException('Atomic replace failed');};
$installed=false;R::begin();
try {
    $atomic($root.'/'.$service,$serviceAfter);$installed=true;
    $atomic($root.'/'.$controller,$after);
    foreach($changes as $c){$sets=[];$values=[];foreach($c['after'] as $f=>$v){$sets[]="`$f`=?";$values[]=$v;}$values[]=$c['id'];$values[]=$c['before']['title'];$values[]=$c['before']['description'];$n=R::exec("UPDATE `{$c['table']}` SET ".implode(',',$sets).' WHERE id=? AND title <=> ? AND description <=> ?',$values);if($n!==1)throw new RuntimeException('Concurrent change');}
    R::commit();
}catch(Throwable $e){R::rollback();if($installed){$atomic($root.'/'.$controller,$before);if(!$backup['service_existed'])unlink($root.'/'.$service);}throw $e;}
\app\services\HtmlCacheInvalidator::finishAutocommitMutation();
$cache=\app\services\HtmlPageCache::instance()->invalidate();
$receipt=['mode'=>$mode,'time_utc'=>gmdate('c'),'changed_records'=>count($changes),'controller_sha256'=>hash_file('sha256',$root.'/'.$controller),'service_sha256'=>hash_file('sha256',$root.'/'.$service),'html_cache_invalidated'=>$cache,'backup'=>'backup.json'];
file_put_contents($release.'/receipt.json',json_encode($receipt,JSON_PRETTY_PRINT));echo json_encode($receipt).PHP_EOL;
