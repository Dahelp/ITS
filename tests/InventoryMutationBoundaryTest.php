<?php
namespace app\models\admin {
    // Persist real fixture SQL, replacing logging/IndexNow side effects only.
    class Cron {
        public static function updateProduct(array $row,array $data,string $date,string $time): void {\R::exec('UPDATE product SET price=?,inventory_quantity=? WHERE id=?',[$data['price_rozn'],$data['rest'],$row['id']]);}
        public static function updateModification(string $article,int $qty,float $price,float $spec,float $opt,string $date): void {\R::exec('UPDATE modification SET price=?,inventory_quantity=? WHERE article=?',[$price,$qty,$article]);}
        public static function writeLog(...$unused): void {}
        public static function finalizeCronUpdate(...$unused): void {}
    }
}
namespace app\services {class CompleteAvitoPublication {public static function run(): array {return [];}}}
namespace {
    require dirname(__DIR__).'/vendor/autoload.php';
    use app\services\HtmlPageCache;
    use app\services\HtmlCacheInvalidator;
    $dir=dirname(__DIR__).'/tmp/inventory-boundary-'.bin2hex(random_bytes(5));mkdir($dir,0700,true);
    \RedBeanPHP\R::setup('sqlite:'.$dir.'/fixture.sqlite');class_alias(\RedBeanPHP\R::class,'R');
    \R::exec('CREATE TABLE product(id INTEGER PRIMARY KEY,category_id INTEGER,article TEXT,price REAL,quantity INTEGER,inventory_quantity INTEGER,inventory_rest INTEGER,reserve INTEGER,stock_status_id INTEGER)');
    \R::exec('CREATE TABLE category(id INTEGER PRIMARY KEY,alias TEXT)');\R::exec("INSERT INTO category VALUES(1,'demontazh-montazh-shin')");
    \R::exec("INSERT INTO product VALUES(1,1,'A',100,999,999,999,0,1),(2,2,'B',100,10,10,10,0,1)");
    \R::exec('CREATE TABLE modification(id INTEGER PRIMARY KEY,product_id INTEGER,article TEXT,price REAL,spec_price REAL,opt_price REAL,quantity INTEGER,inventory_quantity INTEGER)');
    \R::exec("INSERT INTO modification VALUES(1,2,'M',100,100,100,10,10)");\R::freeze(true);
    $cache=new HtmlPageCache($dir.'/html');HtmlCacheInvalidator::attach(\R::getDatabaseAdapter(),new HtmlCacheInvalidator($cache,$dir.'/objects'));
    $initialGeneration=$cache->stamp();
    $client=new class($cache,$initialGeneration){
        public array $seen=[];private HtmlPageCache $cache;
        public function __construct(HtmlPageCache $cache, private string $initialGeneration){$this->cache=$cache;}
        public function fetch(string $article): array {
            // First fetch must also be free of the zero-row fixed-stock UPDATE lock.
            $stamp=$this->cache->stamp();if($stamp===null)throw new \RuntimeException('Writer held across API wait for '.$article);
            if (!$this->seen && $stamp!==$this->initialGeneration) throw new \RuntimeException('Unchanged fixed stock invalidated the cache');
            $key=hash('sha256','during-api');$html='<!doctype html><html><body>Committed</body></html>';
            if(!$this->cache->write($key,$stamp,$html,[])||!$this->cache->read($key))throw new \RuntimeException('No HIT during network phase');
            $this->seen[]=$article;
            return ['ok'=>true,'source'=>'api','data'=>['rest'=>20,'reserve'=>0,'price_rozn'=>200,'price_spec'=>180,'price_opt'=>170,'wait'=>'','wait_date'=>'']];
        }
    };
    $service=(new \ReflectionClass(\app\services\InventorySyncService::class))->newInstanceWithoutConstructor();$property=new \ReflectionProperty($service,'client');$property->setValue($service,$client);
    $stats=$service->run(1,'*','live');
    if($client->seen!==['A','B','M']||$stats['updated']!==2||$stats['modifications_updated']!==1||$cache->stamp()===null)throw new \RuntimeException('Incomplete inventory pass');
    if((int)\R::getCell('SELECT inventory_quantity FROM product WHERE id=1')!==999||(int)\R::getCell('SELECT inventory_quantity FROM product WHERE id=2')!==20)throw new \RuntimeException('Inventory behavior changed');
    $stamp=$cache->stamp();
    $fixed=new \ReflectionMethod($service,'enforceFixedStock');
    $changes=HtmlCacheInvalidator::withAutocommitBoundary(fn()=>$fixed->invoke($service,[1=>998]));
    if($changes!==1||$stamp===$cache->stamp()||(int)\R::getCell('SELECT inventory_rest FROM product WHERE id=1')!==998)throw new \RuntimeException('Real fixed-stock update must invalidate cache');
    \R::close();
    echo "PASS: unchanged fixed stock preserves the cache generation; real writes release the cache before API waits; no remote API calls\n";
}
