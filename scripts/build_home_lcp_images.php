<?php
// Deterministic crops of the existing sprite, using the exact CSS offsets.
if (PHP_SAPI !== 'cli') exit(1);
$root=dirname(__DIR__);$source=imagecreatefromwebp($root.'/public/images/home/template-art.webp');
$crops=['9'=>[62,410,264,230],'18'=>[341,416,258,224],'21'=>[613,410,258,230],'20'=>[884,416,256,224],'accessory-25'=>[179,835,214,130],'accessory-4'=>[900,835,225,130]];
foreach($crops as$name=>$box){[$x,$y,$w,$h]=$box;$crop=imagecrop($source,['x'=>$x,'y'=>$y,'width'=>$w,'height'=>$h]);if(!$crop||!imagewebp($crop,$root.'/public/images/home/lcp-'.$name.'.webp',90)||!imageavif($crop,$root.'/public/images/home/lcp-'.$name.'.avif',80))throw new RuntimeException('Image build failed');imagedestroy($crop);}
imagedestroy($source);
