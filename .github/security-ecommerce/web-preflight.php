<?php
if(PHP_SAPI!=='cli')exit(1);
function releaseWebPreflight(string $site,string $stage):array{
 $name='release-preflight-'.bin2hex(random_bytes(16)).'.php';$file=$site.'/public/'.$name;$token=bin2hex(random_bytes(32));
 $constants=['RELEASE_CHECK_EXPIRY'=>time()+120,'RELEASE_CHECK_HASH'=>hash('sha256',$token),'RELEASE_CHECK_AUTOLOAD'=>$stage.'/vendor/autoload.php'];
 $prefix="<?php\n";foreach($constants as$key=>$value)$prefix.='define('.var_export($key,true).','.var_export($value,true).");\n";
 $body=$prefix.substr(file_get_contents(__DIR__.'/web-preflight-template.php'),5);
 $handle=fopen($file,'x');if(!$handle)throw new RuntimeException('Web preflight creation failed');
 try{
  if(fwrite($handle,$body)!==strlen($body))throw new RuntimeException('Web preflight write failed');fclose($handle);$handle=null;
  if(!chmod($file,fileperms($site.'/public/index.php')&0777))throw new RuntimeException('Web preflight permissions failed');
  $curl=curl_init('https://its-center.ru/'.$name);$response='';
  curl_setopt_array($curl,[CURLOPT_HTTPHEADER=>['X-Release-Check: '.$token],CURLOPT_PROXY=>'',CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$response){if(strlen($response)+strlen($chunk)>4096)return 0;$response.=$chunk;return strlen($chunk);}]);
  $ok=curl_exec($curl);$status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);
  $result=json_decode($response,true);
  if(!$ok||$status!==200||!is_array($result)||($result['passed']??false)!==true||($result['php']??0)<80200||!in_array($result['sapi']??'',['fpm-fcgi','cgi-fcgi','apache2handler','litespeed'],true)){
   $kind=is_array($result)&&in_array($result['kind']??'',['filesystem-boundary','permission','missing-file','loader-warning','autoload-unreadable','loader-class-unavailable','loader-error'],true)?$result['kind']:'http-or-runtime';
   throw new RuntimeException('Staged web loader preflight failed: '.$kind);
  }
  return ['passed'=>true,'php'=>$result['php'],'sapi'=>$result['sapi']];
 }finally{if(is_resource($handle))fclose($handle);if(!unlink($file))throw new RuntimeException('Web preflight cleanup failed');}
}
