<?php
$_SERVER['HTTP_HOST']='localhost';$_SERVER['PHP_SELF']='/index.php';require dirname(__DIR__).'/config/init.php';require ROOT.'/config/db_bootstrap.php';
use app\services\CrossReferenceService;
$rows=R::getAll("SELECT DISTINCT cr.slug,pc.product_type FROM cross_reference cr JOIN product_cross pc ON pc.cross_id=cr.id AND pc.is_active=1 JOIN product p ON p.id=pc.product_id AND p.hide!='hide' WHERE cr.slug<>LOWER(cr.normalized_code)");
foreach($rows as$row){$kind=$row['product_type']==='wheel'?'diski':null;if(!CrossReferenceService::findMatches($row['slug'],$kind))throw new RuntimeException('Legacy slug did not resolve: '.$row['slug']);}
$url=CrossReferenceService::url(['slug'=>'3530431000а0','product_type'=>'wheel']);if($url!=='/cross/diski/3530431000%d0%b00')throw new RuntimeException('Encoded URL is not canonical lowercase');
echo 'Cross legacy slug resolution and canonical wheel URL: '.count($rows).' cases OK'.PHP_EOL;
