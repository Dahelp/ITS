<?php
require dirname(__DIR__).'/vendor/autoload.php';
class R {public static int $queries=0;public static function getAll($sql,$params=[]){self::$queries++;if(str_contains($sql,'FROM category'))return[['id'=>1,'name'=>'Category']];return[];}}
function emptyBatch(int $count):array {$rows=[];for($i=1;$i<=$count;$i++)$rows[]=['id'=>$i,'category_id'=>1,'name'=>'Product '.$i];$before=R::$queries;$context=\app\widgets\product\Product::buildContext($rows);foreach($rows as$row){$id=$row['id'];if(!array_key_exists($id,$context['actionByProductId'])||$context['actionByProductId'][$id]!==[]||($context['reviewByProductId'][$id]['count']??null)!==0||!array_key_exists($id,$context['modificationsByProductId'])||$context['modificationsByProductId'][$id]!==[])throw new RuntimeException('Negative lookup not represented');}return[R::$queries-$before,$context];}
[$single]=emptyBatch(1);[$many]=emptyBatch(24);if($single!==$many)throw new RuntimeException('Query count grows per card');
echo "PASS: empty actions/reviews/modifications are authoritative batch results; 24 cards use the same query count as one\n";
