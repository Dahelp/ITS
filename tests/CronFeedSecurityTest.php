<?php
namespace ishop {class App {public static $app;public function getProperty($key){return 'Fixture';}}}
namespace {
class R {
    public static array $calls=[];
    public static string $file='fixture.xml';
    public static function findOne($table,$query,$values){return ['url_download'=>self::$file,'name'=>'Fixture'];}
    public static function getAll($sql){return [];}
    public static function exec($sql,$values){self::$calls[]=[$sql,$values];return 1;}
}
\ishop\App::$app=new \ishop\App();define('PATH','https://example.test');
$source=dirname(__DIR__).'/app/views/itscenter/Cron/rss-content.php';
$cwd=getcwd();$dir=sys_get_temp_dir().'/its-cron-'.bin2hex(random_bytes(6));mkdir($dir.'/cron',0700,true);chdir($dir);
try {
    $_GET=['id'=>'invalid'];try{include $source;throw new \LogicException('bad ID accepted');}catch(\InvalidArgumentException $e){}
    $_GET=['id'=>'12'];$_SESSION=[];include $source;
    if(!is_file($dir.'/cron/fixture.xml')||!simplexml_load_file($dir.'/cron/fixture.xml')||count(R::$calls)!==2||R::$calls[0][1][1]!==12||R::$calls[1][1][5]!==null)throw new \RuntimeException('CLI feed or bound audit failed');
    R::$file='../outside.xml';try{include $source;throw new \LogicException('unsafe output accepted');}catch(\InvalidArgumentException $e){}
    if(is_file($dir.'/outside.xml'))throw new \RuntimeException('Output escaped root');
    echo "PASS: cron CLI RSS output, bound updates/audit, invalid ID and output-path refusal\n";
} finally {chdir($cwd);foreach(glob($dir.'/cron/*')?:[]as$f)unlink($f);rmdir($dir.'/cron');rmdir($dir);}
}
