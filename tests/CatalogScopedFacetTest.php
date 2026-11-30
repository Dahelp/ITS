<?php
require dirname(__DIR__).'/vendor/autoload.php';
use app\services\CatalogFacetBridge;
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE product(id INTEGER,category_id INTEGER,hide TEXT);CREATE TABLE attribute_value(id INTEGER,attr_group_id INTEGER);CREATE TABLE attribute_product(product_id INTEGER,attr_id INTEGER)');
$db->exec("INSERT INTO product VALUES(357,18,'show'),(358,18,'show'),(359,19,'show'),(360,18,'hide')");
$db->exec('INSERT INTO attribute_value VALUES(1,1),(198,2),(205,2),(206,2),(300,3)');
$db->exec('INSERT INTO attribute_product VALUES(357,206),(357,1),(358,198),(358,198),(358,300),(359,206),(360,206)');
$live=new ReflectionProperty(CatalogFacetBridge::class,'live');$live->setValue(null,[2=>[357=>[198,205],359=>[198]],3=>[358=>[300]]]);
try{
 $query=static function(string $relation)use($db):array{return $db->query("SELECT ap.product_id,ap.attr_id FROM $relation ap JOIN product p ON p.id=ap.product_id JOIN attribute_value av ON av.id=ap.attr_id WHERE p.hide='show' AND p.category_id=18 AND av.attr_group_id=2 ORDER BY ap.product_id,ap.attr_id")->fetchAll(PDO::FETCH_NUM);};
 $all=CatalogFacetBridge::relationSql();$scoped=CatalogFacetBridge::relationSql(2,[18]);
 if($query($all)!==$query($scoped)||count($query($scoped))!==4)throw new RuntimeException('Scoped facets change override/duplicate semantics');
 $before=(int)$db->query("SELECT COUNT(*) FROM $all ap")->fetchColumn();$after=(int)$db->query("SELECT COUNT(*) FROM $scoped ap")->fetchColumn();
 if($after>=$before)throw new RuntimeException('Projection was not reduced');
 if(CatalogFacetBridge::relationSql(99,[18])!=='attribute_product')throw new RuntimeException('No-override indexed fallback changed');
 echo "PASS: scoped facet projection reduces intermediate rows; overrides, duplicate links, hidden/category isolation and legacy fallback preserved\n";
}finally{CatalogFacetBridge::reset();}
