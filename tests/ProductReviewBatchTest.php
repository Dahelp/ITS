<?php
require dirname(__DIR__).'/vendor/autoload.php';
class R {public static PDO $db;public static function getAll($sql,$params=[]){if(str_contains($sql,'FROM review_product')){$s=self::$db->prepare($sql);$s->execute($params);return$s->fetchAll(PDO::FETCH_ASSOC);}return[];}}
R::$db=new PDO('sqlite::memory:');R::$db->exec('CREATE TABLE review(id INTEGER PRIMARY KEY,point REAL);CREATE TABLE review_product(product_id INTEGER,review_id INTEGER);INSERT INTO review VALUES(1,4);INSERT INTO review_product VALUES(1,1),(1,999),(2,999),(2,998),(3,NULL)');
$rows=[];foreach([1,2,3,4]as$id)$rows[]=['id'=>$id,'category_id'=>1,'name'=>'Test'];$ctx=\app\widgets\product\Product::buildContext($rows);
foreach([1=>[1,4.0],2=>[2,0.0],3=>[1,0.0],4=>[0,0.0]]as$id=>$expected){$r=$ctx['reviewByProductId'][$id];if([$r['count'],$r['rating']]!==$expected)throw new RuntimeException('Review fallback changed: '.$id);}
echo "PASS: batched review counts/ratings preserve valid, mixed, orphan-only, NULL-link and empty legacy behavior\n";
