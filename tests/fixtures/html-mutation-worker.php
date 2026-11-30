<?php
require dirname(__DIR__,2).'/vendor/autoload.php';
use app\services\HtmlPageCache;
use app\services\HtmlCacheInvalidator;
$dir=$argv[1];$mode=$argv[2]??'scoped';
@mkdir($dir.'/objects',0700,true);
$cache=new HtmlPageCache($dir.'/html');
\RedBeanPHP\R::setup('sqlite:'.$dir.'/fixture.sqlite');
\RedBeanPHP\R::exec('CREATE TABLE IF NOT EXISTS product(id INTEGER PRIMARY KEY, price INTEGER)');
\RedBeanPHP\R::exec('INSERT OR IGNORE INTO product VALUES(1,100)');
\RedBeanPHP\R::freeze(true);
HtmlCacheInvalidator::attach(\RedBeanPHP\R::getDatabaseAdapter(),new HtmlCacheInvalidator($cache,$dir.'/objects'));
function signalStep(string $stage): void {echo json_encode(['stage'=>$stage])."\n";fflush(STDOUT);if(fgets(STDIN)===false)exit(2);}
function setPrice(int $price): void {\RedBeanPHP\R::exec('UPDATE product SET price=? WHERE id=1',[$price]);}
if($mode==='legacy'){setPrice(200);signalStep('legacy-wait');$cache->endMutation();exit;}
foreach([200,250]as$price){
    file_put_contents($dir.'/objects/'.md5('cats').'.txt','old-menu');
    HtmlCacheInvalidator::withAutocommitBoundary(static fn()=>setPrice($price));
    if(is_file($dir.'/objects/'.md5('cats').'.txt'))throw new RuntimeException('Common objects not cleared at boundary');
    signalStep('autocommit-'.$price);
}
\RedBeanPHP\R::begin();
HtmlCacheInvalidator::withAutocommitBoundary(static fn()=>setPrice(300));
signalStep('transaction-open');
\RedBeanPHP\R::commit();HtmlCacheInvalidator::finishAutocommitMutation();signalStep('committed');
\RedBeanPHP\R::begin();
try{HtmlCacheInvalidator::withAutocommitBoundary(static function(){setPrice(999);throw new RuntimeException('Fixture');});}catch(RuntimeException $expected){}
signalStep('transaction-error-open');
\RedBeanPHP\R::rollback();HtmlCacheInvalidator::finishAutocommitMutation();signalStep('rolled-back');
try{HtmlCacheInvalidator::withAutocommitBoundary(static function(){setPrice(400);throw new RuntimeException('Fixture');});}catch(RuntimeException $expected){}
signalStep('autocommit-error');
\RedBeanPHP\R::close();
