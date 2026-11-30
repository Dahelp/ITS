<?php
namespace GuzzleHttp {class Client {public static $check;public function request(...$unused){return (self::$check)();}}}
namespace {
require dirname(__DIR__).'/vendor/autoload.php';
use app\services\HtmlPageCache;
use app\services\HtmlCacheInvalidator;
$dir=dirname(__DIR__).'/tmp/cron-network-boundary-'.bin2hex(random_bytes(5));mkdir($dir.'/storage/logs',0700,true);define('ROOT',$dir);
\RedBeanPHP\R::setup('sqlite:'.$dir.'/fixture.sqlite');class_alias(\RedBeanPHP\R::class,'R');
\R::exec('CREATE TABLE product(id INTEGER PRIMARY KEY,spec_price REAL,opt_price REAL,price REAL,inventory_quantity INTEGER,inventory_rest INTEGER,reserve INTEGER,wait TEXT,wait_date TEXT,data_edit_price TEXT,data_edit_all TEXT,stock_status_id TEXT)');
\R::exec("INSERT INTO product(id,price,stock_status_id) VALUES(1,100,'0')");
\R::exec('CREATE TABLE actions(id INTEGER PRIMARY KEY,product_id INTEGER,date_end TEXT)');\R::exec('CREATE TABLE options(id INTEGER PRIMARY KEY,alt_name TEXT,znachenie TEXT)');
\R::exec('CREATE TABLE in_stock_history(id INTEGER PRIMARY KEY,product_id INTEGER,date_ish TEXT,qty INTEGER,price REAL)');\R::freeze(true);
$cache=new HtmlPageCache($dir.'/html');HtmlCacheInvalidator::attach(\R::getDatabaseAdapter(),new HtmlCacheInvalidator($cache,$dir.'/objects'));
$calls=0;$expectBlocked=false;$failures=[];\GuzzleHttp\Client::$check=static function()use($cache,&$calls,&$expectBlocked,&$failures){$calls++;if(($cache->stamp()===null)!==$expectBlocked)$failures[]='Wrong lock state during IndexNow';return null;};
$product=['id'=>1,'stock_status_id'=>'0','alias'=>'fixture'];$data=['rest'=>20,'reserve'=>0,'price_spec'=>180,'price_opt'=>170,'price_rozn'=>200,'wait'=>'','wait_date'=>''];
\app\models\admin\Cron::updateProduct($product,$data,'2026-11-30','2026-11-30 12:00:00');
if($calls!==2||$cache->stamp()===null||$failures)throw new \RuntimeException('Network fixture did not run or lock remained held');
$expectBlocked=true;\R::begin();$data['rest']=30;\app\models\admin\Cron::updateProduct($product,$data,'2026-11-30','2026-11-30 12:01:00');
if($calls!==4||$cache->stamp()!==null||$failures)throw new \RuntimeException('Open transaction released');
\R::rollback();HtmlCacheInvalidator::finishAutocommitMutation();if($cache->stamp()===null)throw new \RuntimeException('Rollback not released');\R::close();
echo "PASS: actual Cron::updateProduct frees the cache before both mocked IndexNow calls, retains open transaction lock, preserves rollback\n";
}
