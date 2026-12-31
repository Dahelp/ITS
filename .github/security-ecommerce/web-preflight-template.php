<?php
// Temporary bounded loader check. Generated paths/credentials are never accepted from a request.
header('Cache-Control: no-store');header('X-Robots-Tag: noindex, nofollow');
$token=$_SERVER['HTTP_X_RELEASE_CHECK']??'';
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'||time()>RELEASE_CHECK_EXPIRY||!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)||!hash_equals(RELEASE_CHECK_HASH,hash('sha256',$token))){http_response_code(404);exit;}
header('Content-Type: application/json');ini_set('display_errors','0');
set_error_handler(static function($severity,$message){
 $kind=str_contains(strtolower($message),'open_basedir')?'filesystem-boundary':(str_contains(strtolower($message),'permission denied')?'permission':(str_contains(strtolower($message),'no such file')?'missing-file':'loader-warning'));
 throw new RuntimeException($kind);
});
try{
 if(!is_file(RELEASE_CHECK_AUTOLOAD)||!is_readable(RELEASE_CHECK_AUTOLOAD))throw new RuntimeException('autoload-unreadable');
 require RELEASE_CHECK_AUTOLOAD;
 foreach(['ishop\\Registry','RedBeanPHP\\R','Swift_Message','Symfony\\Component\\Mailer\\Mailer','Dompdf\\Dompdf','PhpOffice\\PhpSpreadsheet\\Spreadsheet']as$class)if(!class_exists($class))throw new RuntimeException('loader-class-unavailable');
 echo json_encode(['passed'=>true,'php'=>PHP_VERSION_ID,'sapi'=>PHP_SAPI]);
}catch(Throwable$e){http_response_code(503);$kind=$e instanceof RuntimeException&&in_array($e->getMessage(),['filesystem-boundary','permission','missing-file','loader-warning','autoload-unreadable','loader-class-unavailable'],true)?$e->getMessage():'loader-error';echo json_encode(['passed'=>false,'kind'=>$kind]);}
