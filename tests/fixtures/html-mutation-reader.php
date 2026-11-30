<?php
require dirname(__DIR__,2).'/vendor/autoload.php';
$dir=$argv[1];$cache=new \app\services\HtmlPageCache($dir.'/html');$key=hash('sha256','fixture');
$pdo=new PDO('sqlite:'.$dir.'/fixture.sqlite');$price=(int)$pdo->query('SELECT price FROM product WHERE id=1')->fetchColumn();
$before=$cache->read($key);$stamp=$cache->stamp();$html='<!doctype html><html><body>Price '.$price.'</body></html>';
$stored=$stamp!==null&&$cache->write($key,$stamp,$html,[]);$hit=$cache->read($key);
$oldAccepted=isset($argv[2])&&$cache->write($key,$argv[2],'<!doctype html><html><body>Old renderer</body></html>',[]);
echo json_encode(['price'=>$price,'previous'=>$before['html']??null,'stamp'=>$stamp,'stored'=>$stored,'hit'=>$hit['html']??null,'old_accepted'=>$oldAccepted]);
