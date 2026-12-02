<?php
if(PHP_SAPI!=='cli')exit(1);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['PHP_SELF']='/index.php';
require dirname(__DIR__).'/config/init.php';require ROOT.'/config/db_bootstrap.php';
$row=R::getRow("SELECT c.id,c.clicks,c.alias,t.param_url FROM contents c JOIN content_type t ON t.id=c.type_id WHERE c.hide='show' AND t.hide='show' AND t.hide_clicks='show' AND t.param_url IN ('pages','news','articles','services','promo') ORDER BY c.id LIMIT 1");
if(!$row)throw new RuntimeException('No public counter fixture');
$url='http://localhost/'.$row['param_url'].'/'.$row['alias'];$before=(int)$row['clicks'];$generation=file_get_contents(ROOT.'/tmp/html-page-cache/generation');
foreach([1,2]as$i){$headers=[];$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_PROXY=>'',CURLOPT_TIMEOUT=>30,CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$headers){$p=explode(':',$line,2);if(count($p)===2)$headers[strtolower(trim($p[0]))]=trim($p[1]);return strlen($line);}]);$body=curl_exec($ch);if(curl_getinfo($ch,CURLINFO_HTTP_CODE)!==200)throw new RuntimeException('Counter page failed');curl_close($ch);if($i===2&&($headers['x-page-cache']??null)!=='HIT')throw new RuntimeException('Counter prevents warm HIT');}
$after=(int)R::getCell('SELECT clicks FROM contents WHERE id=?',[$row['id']]);
if($after!==$before+2)throw new RuntimeException('Views must count exactly once per GET including HIT');
if(file_get_contents(ROOT.'/tmp/html-page-cache/generation')!==$generation)throw new RuntimeException('Counter invalidated public catalogue');
echo "Public counter: two GETs counted once each, including HIT; catalogue generation unchanged OK\n";
