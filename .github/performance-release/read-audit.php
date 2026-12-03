<?php
if(PHP_SAPI!=='cli')exit(1);
$root=realpath($argv[1]??'');if(!$root)throw new RuntimeException('Invalid audit root');
@mkdir(__DIR__.'/reports',0700,true);
$cacheDir=$root.'/tmp/html-page-cache';
$cacheState=['at'=>gmdate('c'),'directory_exists'=>is_dir($cacheDir),'writable'=>is_writable($cacheDir),'disabled'=>is_file($cacheDir.'/disabled'),'disk_free_bytes'=>disk_free_space($root),'writer_lock_exists'=>is_file($cacheDir.'/writers.lock'),'writer_busy'=>null,'generation_age_seconds'=>is_file($cacheDir.'/generation')?time()-filemtime($cacheDir.'/generation'):null];
if($cacheState['writer_lock_exists']){ $probe=@fopen($cacheDir.'/writers.lock','r');if($probe){$acquired=flock($probe,LOCK_EX|LOCK_NB);$cacheState['writer_busy']=!$acquired;if($acquired)flock($probe,LOCK_UN);fclose($probe);} }
file_put_contents(__DIR__.'/reports/cache-state.json',json_encode($cacheState,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
require_once __DIR__.'/writer-audit.php';
file_put_contents(__DIR__.'/reports/writer-diagnostics.json',json_encode(cacheWriterDiagnostics($root),JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
$cacheSamples=[];
for($sample=0;$sample<20;$sample++){
 $headers=[];$curl=curl_init('https://its-center.ru/catalog/shiny');
 curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HEADERFUNCTION=>static function($ch,$line)use(&$headers){$pair=explode(':',$line,2);if(count($pair)===2)$headers[strtolower(trim($pair[0]))]=trim($pair[1]);return strlen($line);}]);
 $body=curl_exec($curl);$cacheSamples[]=['at'=>gmdate('c'),'status'=>curl_getinfo($curl,CURLINFO_HTTP_CODE),'ttfb_s'=>curl_getinfo($curl,CURLINFO_STARTTRANSFER_TIME),'cache'=>$headers['x-page-cache']??null,'has_cookie'=>isset($headers['set-cookie']),'error'=>$body===false?curl_errno($curl):null];curl_close($curl);
 if($sample<19)usleep(500000);
}
file_put_contents(__DIR__.'/reports/cache-samples.json',json_encode($cacheSamples,JSON_PRETTY_PRINT));
// Verify the site's own object keys, without printing their names or values.
$redisReport=['at'=>gmdate('c'),'reachable'=>false,'web_requests'=>[]];
if (class_exists('Redis')) try {
 $redis=new Redis();
 if ($redis->connect('127.0.0.1',6379,0.15)) {
  $redis->setOption(Redis::OPT_READ_TIMEOUT,0.2);
  $redisReport['reachable']=(bool)$redis->ping();
  $epoch=trim((string)@file_get_contents($cacheDir.'/generation'));
  if(preg_match('/^[a-f0-9]{32}$/D',$epoch)) {
   $prefix='itscenter:obj2:'.substr(hash('sha256',$root),0,12).':'.$epoch.':';
   $keys=[];
   foreach(['cats','currencies_front_v1','banners_front_v2'] as $name)$keys[$name]=$prefix.hash('sha256',$name);
   $inspect=static function()use($keys,$redis):array{
    $result=[];
    foreach($keys as $name=>$key){
     $idle=$redis->rawCommand('OBJECT','IDLETIME',$key);
     $result[$name]=['ttl_s'=>$redis->ttl($key),'idle_s'=>is_numeric($idle)?(int)$idle:null];
    }
    return $result;
   };
   $redisReport['before']=$inspect();
   for($i=0;$i<2;$i++){
    if($i===1){sleep(3);$redisReport['before_second']=$inspect();}
    $cacheStatus=null;
    $request=curl_init('https://its-center.ru/catalog/shiny');
    curl_setopt_array($request,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>['Cache-Control: no-cache'],CURLOPT_HEADERFUNCTION=>static function($ch,$line)use(&$cacheStatus){if(stripos($line,'X-Page-Cache:')===0)$cacheStatus=trim(substr($line,13));return strlen($line);}]);
    curl_exec($request);
    $redisReport['web_requests'][]=['status'=>curl_getinfo($request,CURLINFO_HTTP_CODE),'html_cache'=>$cacheStatus,'objects_after'=>$inspect()];
    curl_close($request);
   }
   $memory=$redis->info('memory');$stats=$redis->info('stats');
   $redisReport['used_memory_bytes']=$memory['used_memory']??null;
   $redisReport['maxmemory_bytes']=$memory['maxmemory']??null;
   $redisReport['evicted_keys']=$stats['evicted_keys']??null;
  }
 }
} catch(Throwable $e){$redisReport['probe_error']=get_class($e);}
file_put_contents(__DIR__.'/reports/redis-object-cache.json',json_encode($redisReport,JSON_PRETTY_PRINT));
require $root.'/config/init.php';$cfg=require $root.'/config/config_db.php';
$db=new PDO($cfg['dsn'],$cfg['user'],$cfg['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
try{$processes=[];foreach($db->query('SHOW PROCESSLIST')as$row){$sql=(string)($row['Info']??'');preg_match('/^\s*([A-Za-z]+)/',$sql,$verb);$processes[]=['id'=>(int)$row['Id'],'command'=>$row['Command'],'seconds'=>(int)$row['Time'],'state'=>$row['State'],'sql_verb'=>strtoupper($verb[1]??'')];}file_put_contents(__DIR__.'/reports/database-process-metadata.json',json_encode($processes,JSON_PRETTY_PRINT));}catch(Throwable$ignored){}
try{$db->exec('SET SESSION TRANSACTION READ ONLY');}catch(Throwable$ignored){}
$data=['at'=>gmdate('c'),'read_only'=>true,'php'=>PHP_VERSION,'redis_extension'=>extension_loaded('redis'),'redis_configured'=>getenv('ITS_REDIS_HOST')!==false,'memcached_extension'=>extension_loaded('memcached'),'opcache'=>function_exists('opcache_get_status')?boolval(opcache_get_status(false)):false,'indexes'=>[]];
foreach(['product_attribute','related_product','product','category','attribute_product','attribute_value','attribute_group','attribute_category','modification','url_alias','actions','plagins_banner']as$table){
 try{$data['indexes'][$table]=$db->query('SHOW INDEX FROM `'.$table.'`')->fetchAll();}catch(Throwable$e){$data['indexes'][$table]=['unavailable'=>true];}
}
file_put_contents(__DIR__.'/reports/database-audit.json',json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
$logs=['available'=>false,'googlebot_user_agent_verified'=>false,'sample_bytes_limit'=>1048576,'requests'=>0,'googlebot_requests'=>0,'googlebot_status'=>[]];
foreach(array_unique(array_merge(glob($root.'/logs/*access*')?:[],glob(dirname($root).'/logs/*access*')?:[]))as$log){
 if(!is_file($log)||!is_readable($log)||str_ends_with($log,'.gz'))continue;
 $handle=fopen($log,'rb');if(!$handle)continue;$logs['available']=true;
 if(filesize($log)>1048576){fseek($handle,-1048576,SEEK_END);fgets($handle);}
 while(($line=fgets($handle))!==false){$logs['requests']++;if(stripos($line,'Googlebot')!==false){$logs['googlebot_requests']++;if(preg_match('~"\s+(\d{3})\s+~',$line,$match)){$status=$match[1];$logs['googlebot_status'][$status]=($logs['googlebot_status'][$status]??0)+1;}}}
 fclose($handle);break;
}
file_put_contents(__DIR__.'/reports/crawler-log-summary.json',json_encode($logs,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
if (is_file($root.'/app/services/PageCacheTiming.php')) {
 require_once $root.'/app/services/PageCacheTiming.php';
 $timing=\app\services\PageCacheTiming::summarize($root.'/tmp/page-cache-timing',time());
 file_put_contents(__DIR__.'/reports/page-cache-timing.json',json_encode($timing,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
}
$paths=['/category/shiny-dlya-vilochnyh-pogruzchikov','/category/shiny-dlya-vilochnyh-pogruzchikov/6.50-10','/product/6-50-10-12pr-ttf-qh207-134a5-superguider-shina-dlya-vilochnogo-pogruzchika','/category/industrialnye-shiny','/category/gruzovye-shiny'];
foreach($paths as$i=>$url){
 $report=__DIR__.'/reports/profile-'.$i.'.json';
 $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/profile-worker.php').' '.escapeshellarg($root).' '.escapeshellarg($url).' '.escapeshellarg($report);
 exec($command.' 2>/dev/null',$ignored,$status);
 if(!is_file($report))file_put_contents($report,json_encode(['url'=>$url,'read_only'=>true,'profile_error'=>true,'exit'=>$status]));
}
echo "Read-only database/index/profile audit completed\n";
