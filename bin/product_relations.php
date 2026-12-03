<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
require dirname(__DIR__).'/config/init.php';
require CONF.'/db_bootstrap.php';
use app\services\ProductRelationPlanner as Planner;

$apply=in_array('--apply',$argv,true);
$db=R::getPDO();
$products=R::getAll('SELECT id,category_id,brand_id,name,model,hide FROM product ORDER BY id');
$plan=Planner::plan($products);
$byId=array_column($products,null,'id');
$fields=['related_product'=>'related_id','similar_product'=>'similar_id','service_product'=>'service_id'];
$backup=[];$add=[];$remove=[];
foreach($fields as $table=>$field) {
    $backup[$table]=R::getAll('SELECT * FROM '.$table.' ORDER BY id');
    $existing=[];
    foreach($backup[$table] as $row) {
        $existing[$row['product_id'].':'.$row[$field]]=true;
        $source=$byId[$row['product_id']]??null;$target=$byId[$row[$field]]??null;
        if(!$source||!$target||in_array((int)$source['category_id'],[4,10,11,12,13,14,15,16,17],true)||in_array((int)$target['category_id'],[4,10,11,12,13,14,15,16,17],true))continue;
        if((int)$source['category_id']===42||(int)$target['category_id']===42) {
            $remove[]=['table'=>$table,'row'=>$row,'reason'=>'Доставка исключена из товарных связей'];
            continue;
        }
        if($table==='related_product' && (int)$source['category_id']===38 && !in_array((int)$target['category_id'],[38,39,40,42],true) && !Planner::canRecommendService($target,$source)) {
            $remove[]=['table'=>$table,'row'=>$row,'reason'=>'Товар не соответствует шиномонтажу спецтехники'];
            continue;
        }
        if($table==='similar_product') {
            $reason=Planner::invalidSimilarReason(Planner::describe($source),Planner::describe($target));
            if($reason!==null)$remove[]=['table'=>$table,'row'=>$row,'reason'=>$reason];
        }
        // Repair only demonstrably wrong mounting diameter, preserving curated links.
        if($table==='service_product' && isset($byId[$row['product_id']],$byId[$row[$field]])) {
            $p=Planner::describe($byId[$row['product_id']]);$s=$byId[$row[$field]];
            if(!Planner::canRecommendService($p,$s)) $remove[]=['table'=>$table,'row'=>$row,'reason'=>'Услуга не подходит для спецтехники по назначению или посадочному диаметру'];
        }
    }
    foreach($plan[$table] as $row) if(!isset($existing[$row['product_id'].':'.$row['target_id']])) $add[$table][]=$row;
}
$dir=(getenv('PRODUCT_RELATIONS_REPORT_ROOT') ?: ROOT.'/outputs').'/product-relations-'.date('Ymd-His');
if(!mkdir($dir,0777,true)&&!is_dir($dir)) throw new RuntimeException('Cannot create report directory');
$write=static function($name,$data) use($dir) {if(file_put_contents($dir.'/'.$name,json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Cannot write report');};
$summary=['mode'=>$apply?'apply':'preview','products_without_filters'=>count(array_filter($products,static fn($p)=>!in_array((int)$p['category_id'],[4,10,11,12,13,14,15,16,17],true))),'add'=>array_map('count',$add),'remove_services'=>count(array_filter($remove,static fn($r)=>$r['table']==='service_product')),'remove_related'=>count(array_filter($remove,static fn($r)=>$r['table']==='related_product')),'remove_similar'=>count(array_filter($remove,static fn($r)=>$r['table']==='similar_product')),'unmatched'=>$plan['unmatched']];
$write('plan.json',['summary'=>$summary,'add'=>$add,'remove'=>$remove]);
if($apply) {
    $write('backup.json',$backup);
    $db->beginTransaction();
    try {
        foreach($remove as $r) R::exec('DELETE FROM '.$r['table'].' WHERE id=?',[$r['row']['id']]);
        foreach($fields as $table=>$field) {
            $insert=$db->prepare('INSERT INTO '.$table.' (product_id,'.$field.') SELECT ?,? WHERE NOT EXISTS (SELECT 1 FROM '.$table.' WHERE product_id=? AND '.$field.'=?)');
            foreach($add[$table]??[] as $r) $insert->execute([$r['product_id'],$r['target_id'],$r['product_id'],$r['target_id']]);
        }
        $db->commit();
    } catch(Throwable $e) {$db->rollBack();throw $e;}
}
$write('result.json',$summary);
echo json_encode(['report'=>$dir]+$summary,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL;
