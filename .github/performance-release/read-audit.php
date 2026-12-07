<?php
if(PHP_SAPI!=='cli')exit(1);
$root=realpath($argv[1]??'');if(!$root)throw new RuntimeException('Invalid audit root');
@mkdir(__DIR__.'/reports',0700,true);
// Historic incident evidence. Export only normalized categories and public paths,
// never IP addresses, log messages, query strings, user agents or credentials.
$incident=['files'=>[],'status_counts'=>[],'php_errors'=>[],'access_5xx'=>[],'db_failures_by_minute'=>[],'public_fatal_responses'=>[],'sync_slow_by_minute'=>[],'inventory_cron'=>[]];
$incidentDates=['2026-11-24','2026-12-03','2026-12-04','2026-12-05'];
$logPaths=[];
foreach([$root,dirname($root),$root.'/logs',dirname($root).'/logs',$root.'/public',$root.'/tmp',$root.'/public/cron/logs'] as $dir){
 foreach(glob($dir.'/*')?:[] as $candidate){
  if(is_file($candidate)&&!is_link($candidate)&&preg_match('~(?:access.*log|error.*log|php_fatal\.log|slow\.log|\.log(?:\.\d+)?(?:\.gz)?$)~i',basename($candidate)))$logPaths[$candidate]=basename($dir).'/'.basename($candidate);
 }
}
foreach(array_slice($logPaths,0,100,true) as $path=>$label){
 if(!is_readable($path)||!preg_match('~^[A-Za-z0-9._/-]+$~D',$label))continue;
 $compressed=str_ends_with($path,'.gz');$handle=$compressed?@gzopen($path,'rb'):@fopen($path,'rb');if(!$handle)continue;
 $size=(int)filesize($path);$limit=32*1024*1024;$tail=!$compressed&&$size>$limit;
 if($tail){fseek($handle,-$limit,SEEK_END);fgets($handle);}
 $bytes=0;$dates=[];$first=null;$last=null;
 while($bytes<$limit&&($line=($compressed?gzgets($handle,32768):fgets($handle,32768)))!==false){
  $bytes+=strlen($line);$day=null;$minute=null;
  if(preg_match('~\[(\d{2})/(Nov|Dec)/2026:(\d\d:\d\d):\d\d ([+-]\d{4})\]~',$line,$m)){$day='2026-'.($m[2]==='Nov'?'11':'12').'-'.$m[1];$minute=$m[3].' '.$m[4];}
  elseif(preg_match('~\[(2026[-/]\d\d[-/]\d\d)[ T](\d\d:\d\d)~',$line,$m)){$day=str_replace('/','-',$m[1]);$minute=$m[2];}
  elseif(preg_match('~^(2026-\d\d-\d\d)T(\d\d:\d\d):\d\d[+-]\d\d:\d\d \| ~',$line,$m)){$day=$m[1];$minute=$m[2];}
  elseif(preg_match('~\[(?:[A-Za-z]{3} )(Nov|Dec)\s+(\d{1,2}) (\d\d:\d\d):[^ ]+ 2026\]~',$line,$m)){$day='2026-'.($m[1]==='Nov'?'11':'12').'-'.str_pad($m[2],2,'0',STR_PAD_LEFT);$minute=$m[3];}
  if($day===null)continue;$first=min($first??$day,$day);$last=max($last??$day,$day);
  if(!in_array($day,$incidentDates,true))continue;$dates[$day]=($dates[$day]??0)+1;
  if(preg_match('~^([^ ]+) \| (START|DONE_API|DONE|ERROR) id=(3|5|36|38|39)(?: |$)~',$line,$cron)){
   $stats=null;
   if($cron[2]==='DONE_API'&&($position=strpos($line,' stats='))!==false){
    $values=json_decode(substr($line,$position+7),true);
    if(is_array($values))$stats=array_intersect_key($values,array_flip(['api','changed','updated','modifications_updated']));
   }
   $incident['inventory_cron'][$day][]=[$cron[1],(int)$cron[3],$cron[2],$stats];
   continue;
  }
  if(basename($path)==='slow.log'&&preg_match('~^\[[^\]]+\] ([0-9.]+)s (\d{3}) (?:GET|POST) /cron/(?:refresh-tovars|run-task|sync)[a-z0-9-]*(?:[/? ]|$)~i',$line,$slow)){
   $bucket=&$incident['sync_slow_by_minute'][$day][$minute];
   $bucket=['count'=>($bucket['count']??0)+1,'max_s'=>max($bucket['max_s']??0,(float)$slow[1]),'last_status'=>(int)$slow[2]];
   unset($bucket);
  }
  if(preg_match('~"(?:GET|HEAD|POST) ([^\s"]+) HTTP/[0-9.]+"\s+(\d{3})\s~',$line,$request)){
   $code=$request[2];$agent=strpos($line,'YandexBot')!==false?'yandexbot-ua':'other';
   $incident['status_counts'][$day][$agent][$code]=($incident['status_counts'][$day][$agent][$code]??0)+1;
   $uri=explode('?',$request[1],2)[0];
   if((int)$code>=500&&count($incident['access_5xx'])<200&&preg_match('~^/(?:category/|technics/|$)[a-zA-Z0-9/._%+-]{0,130}$~D',$uri))$incident['access_5xx'][]=[$day,$minute,$uri,$code,$agent];
   continue;
  }
  if(!preg_match('~fatal|exception|Текст ошибки|AH\d+|503|500|timeout|max.?clients|resource limit|session_start~i',$line))continue;
  $kind=match(true){
   (bool)preg_match('~Нет соединения с БД~iu',$line)=>'database-connection-test-failed',
   (bool)preg_match('~Too many connections|SQLSTATE\[HY000\].*1040~i',$line)=>'database-connection-limit',
   (bool)preg_match('~Allowed memory size|out of memory~i',$line)=>'memory',
   (bool)preg_match('~session_start|session data~i',$line)=>'session',
   (bool)preg_match('~HtmlPageCache|html-page-cache|PageCacheTiming~i',$line)=>'page-cache',
   (bool)preg_match('~SQLSTATE|database connection|DB connection|mysqli~i',$line)=>'database',
   (bool)preg_match('~timeout|execution time|max.?clients|resource limit~i',$line)=>'timeout-or-limit',
   (bool)preg_match('~undefined|not found|не найд~i',$line)=>'undefined-or-not-found',
   default=>'other-application-or-server'
  };
  $locations=[];if(preg_match_all('~(?:/|\\\\)((?:app|public|vendor/ishop)/[A-Za-z0-9_./-]+\.php)(?::(\d+))?~',$line,$matches,PREG_SET_ORDER))foreach(array_slice($matches,0,2)as$loc)$locations[]=$loc[1].(isset($loc[2])?':'.$loc[2]:'');
  $group=$kind.($locations?' '.implode(' ',$locations):'');
  $incident['php_errors'][$day][$group]=($incident['php_errors'][$day][$group]??0)+1;
  if(basename($path)==='php_fatal.log'&&preg_match('~^\[[^\]]+\] FATAL (GET|HEAD) (/[^\s?]*)(?:\?\S*)? (5\d{2}) \|~',$line,$fatal)){
   $uri=$fatal[2];
   if(preg_match('~^/(?:category/[a-z0-9._%/-]{1,140}|technics(?:/[a-z0-9._%/-]{1,140})?|)$~D',$uri)){
    $bucket=&$incident['public_fatal_responses'][$day][$uri];
    $bucket=['count'=>($bucket['count']??0)+1,'kinds'=>($bucket['kinds']??[]),'statuses'=>($bucket['statuses']??[]),'first_minute'=>min($bucket['first_minute']??$minute,$minute),'last_minute'=>max($bucket['last_minute']??$minute,$minute)];
    $bucket['kinds'][$kind]=($bucket['kinds'][$kind]??0)+1;
    $bucket['statuses'][$fatal[3]]=($bucket['statuses'][$fatal[3]]??0)+1;
    unset($bucket);
   }
  }
  if(str_starts_with($kind,'database')){
   $incident['db_failures_by_minute'][$day][$minute][$kind]=($incident['db_failures_by_minute'][$day][$minute][$kind]??0)+1;
  }
 }
 if($compressed)gzclose($handle);else fclose($handle);
 $incident['files'][]=['log'=>$label,'size'=>$size,'scan_limited'=>$tail||$bytes>=$limit,'earliest_date'=>$first,'latest_date'=>$last,'target_date_lines'=>$dates];
}
file_put_contents(__DIR__.'/reports/historic-5xx.json',json_encode($incident,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
$cacheDir=$root.'/tmp/html-page-cache';
$cacheState=['at'=>gmdate('c'),'directory_exists'=>is_dir($cacheDir),'writable'=>is_writable($cacheDir),'disabled'=>is_file($cacheDir.'/disabled'),'disk_free_bytes'=>disk_free_space($root),'writer_lock_exists'=>is_file($cacheDir.'/writers.lock'),'writer_busy'=>null,'generation_age_seconds'=>is_file($cacheDir.'/generation')?time()-filemtime($cacheDir.'/generation'):null];
$cacheState['php_int_bytes']=PHP_INT_SIZE;
if(function_exists('shell_exec')&&is_dir($cacheDir)){
 $type=trim((string)@shell_exec('stat -f -c %T -- '.escapeshellarg($cacheDir).' 2>/dev/null'));
 if(preg_match('~^[a-zA-Z0-9._/-]{1,40}$~D',$type))$cacheState['filesystem']=$type;
}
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
