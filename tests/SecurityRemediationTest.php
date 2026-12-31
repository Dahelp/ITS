<?php
require dirname(__DIR__).'/vendor/autoload.php';
use app\services\AdminActionSecurity as Guard;
use app\services\AdminCrossImport as Import;
use app\services\SafeRemoteFile as Remote;
function safeCheck($ok,$label){if(!$ok)throw new RuntimeException($label);}
function safeReject(callable $fn,$label){try{$fn();}catch(DomainException|InvalidArgumentException|RuntimeException $e){return;}throw new Exception('Expected rejection: '.$label);}
class R {
    public static PDO $db;
    public static function begin(){self::$db->beginTransaction();}
    public static function commit(){self::$db->commit();}
    public static function rollback(){self::$db->rollBack();}
    public static function findOne($table,$where,$values){$s=self::$db->prepare('SELECT * FROM '.$table.' WHERE '.$where);$s->execute($values);return $s->fetch(PDO::FETCH_ASSOC);}
    public static function exec($sql,$values){$s=self::$db->prepare(str_replace('INSERT IGNORE','INSERT OR IGNORE',$sql));$s->execute($values);return $s->rowCount();}
}
R::$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
R::$db->exec('PRAGMA foreign_keys=ON; CREATE TABLE product(id INTEGER PRIMARY KEY);INSERT INTO product VALUES (1);CREATE TABLE plagins_cross(id INTEGER PRIMARY KEY, cross_id INTEGER, product_id INTEGER REFERENCES product(id), vendor_id INTEGER, cross_name TEXT, cross_abbreviated_name TEXT UNIQUE, tip_cross INTEGER,equipment_vendor INTEGER)');
$post=['cross_id'=>['1'],'product_id'=>['1'],'vendor_id'=>['2'],'cross_name'=>["Fixture's <quoted> name"],'cross_abbreviated_name'=>["AB'CD"],'tip_cross'=>['1'],'equipment_vendor'=>['2']];
$rows=Import::rows($post);Import::save($rows);
safeCheck(R::$db->query('SELECT cross_name FROM plagins_cross')->fetchColumn()===$post['cross_name'][0],'quoted name persisted');
$rows[0]['cross_name']='Updated';Import::save($rows);safeCheck(R::$db->query('SELECT COUNT(*) FROM plagins_cross')->fetchColumn()===1,'same cross updates without duplicate');
$rows[0]['cross_abbreviated_name']='rollback-one';$bad=$rows[0];$bad['product_id']=99;$bad['cross_abbreviated_name']='rollback-two';
safeReject(fn()=>Import::save([$rows[0],$bad]),'transaction failure');safeCheck(R::$db->query('SELECT COUNT(*) FROM plagins_cross')->fetchColumn()===1,'all rows rolled back');
foreach(['product_id','cross_id','tip_cross'] as $key){$bad=$post;$bad[$key]=['not-an-id'];safeReject(fn()=>Import::rows($bad),'invalid ID');}
$bad=$post;$bad['cross_name']=[];safeReject(fn()=>Import::rows($bad),'partial arrays');
$_SESSION=['user'=>['role'=>'admin']];$token=Guard::token();Guard::check(['REQUEST_METHOD'=>'POST'],$_SESSION,$token);
foreach([['POST','manager',$token],['GET','admin',$token],['POST','admin','wrong'],['POST','admin',[]]] as [$method,$role,$value])safeReject(fn()=>Guard::check(['REQUEST_METHOD'=>$method],['user'=>['role'=>$role],'admin_action_csrf'=>$token],$value),'CSRF/role/method');
$_SERVER['REQUEST_METHOD']='POST';$_POST=['_csrf'=>$token,'id'=>'1','src'=>'fixture.webp','plagins'=>'unlisted_section'];
$controller=(new ReflectionClass(\app\controllers\admin\PlaginsController::class))->newInstanceWithoutConstructor();
safeReject(fn()=>$controller->deleteGalleryAction(),'controller gallery SQL identifier allowlist');
safeReject(fn()=>$controller->DeleteBaseimgAction(),'controller base-image SQL identifier allowlist');
foreach(['127.0.0.1','10.0.0.1','169.254.169.254','100.64.1.1','198.18.1.1','224.0.0.1','192.0.2.1','::1','::ffff:127.0.0.1','fd00::1','2002:7f00:1::1','2001:db8::1'] as $ip)safeCheck(!Remote::publicIp($ip),'non-public IP');
foreach(['file:///etc/hosts','http://user:pass@example.invalid/a','http://example.invalid:22/a','https://example.invalid/a#x','http://127.0.0.1/a','http://[::1]/a'] as $url)safeReject(fn()=>Remote::address($url,fn()=>['8.8.8.8']),'unsafe URL');
safeReject(fn()=>Remote::address('https://example.invalid/feed',fn()=>['8.8.8.8','10.0.0.1']),'mixed DNS');
$address=Remote::address('https://example.invalid/feed',fn()=>['8.8.8.8']);safeCheck($address['ip']==='8.8.8.8'&&$address['port']===443,'public address pinning');
safeCheck(Remote::address('HTTPS://example.invalid/feed',fn()=>['8.8.8.8'])['port']===443,'case-insensitive TLS port pinning');
foreach(['http://2130706433/a','http://0x7f000001/a','http://0177.0.0.1/a']as$url)safeReject(fn()=>Remote::address($url,fn()=>['8.8.8.8']),'legacy IP notation');
safeReject(fn()=>Remote::redirect('https://example.invalid/a','http://example.invalid/b'),'TLS downgrade');
safeReject(fn()=>Remote::xml('<!DOCTYPE x [<!ENTITY x SYSTEM "file:///not-read">]><x>&x;</x>'),'external entity');
safeCheck((string)Remote::xml('<yml_catalog><shop><offers><offer id="1"><name>Fixture</name></offer></offers></shop></yml_catalog>')->shop->offers->offer->name==='Fixture','normal XML');
$root=sys_get_temp_dir().'/its-media-'.bin2hex(random_bytes(5));mkdir($root.'/images/complete/gallery',0700,true);
try {safeCheck(str_ends_with(Guard::imagePath($root,'complete','gallery','fixture.webp'),'fixture.webp'),'valid image');foreach(['../x.jpg','x.php','x.jpg:stream','a/b.png',"x\0.jpg"]as$file)safeReject(fn()=>Guard::imagePath($root,'complete','gallery',$file),'unsafe image path');safeReject(fn()=>Guard::imagePath($root,'../../outside','gallery','x.jpg'),'section traversal');}
finally {rmdir($root.'/images/complete/gallery');rmdir($root.'/images/complete');rmdir($root.'/images');rmdir($root);}
echo "PASS: bound SQL/update/rollback, invalid IDs, CSRF/roles, SSRF/DNS pinning, XML entities, TLS downgrade, image paths\n";
