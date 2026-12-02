<?php
if(PHP_SAPI!=='cli')exit(1);
$fixture=dirname(__DIR__).'/tmp/cross-tech/image-test-'.bin2hex(random_bytes(5));mkdir($fixture.'/images',0777,true);
define('WWW',$fixture);define('PATH','https://fixture.invalid');$_SERVER['DOCUMENT_ROOT']=$fixture;
require dirname(__DIR__).'/vendor/autoload.php';
\ishop\App::$app=new class{public function getProperty($key){return null;}};
function imageCheck($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
try{
 $im=imagecreatetruecolor(40,20);imagepng($im,$fixture.'/images/photo.png');imagewebp($im,$fixture.'/images/photo.webp');imageavif($im,$fixture.'/images/photo.avif');imagepng($im,$fixture.'/images/bad.png');file_put_contents($fixture.'/images/bad.avif','broken');imagedestroy($im);
 $im=imagecreatetruecolor(18,30);imagejpeg($im,$fixture.'/images/no_image.jpg');imagedestroy($im);
 foreach(['/images/photo.png','/images/photo.jpg']as$path){$html=\app\services\PublicLcpImage::render($path,'Фото "тест"',['class'=>'main-photo']);imageCheck(str_contains($html,'width="40" height="20"'),'real dimensions');imageCheck(str_contains($html,'loading="eager"')&&str_contains($html,'fetchpriority="high"'),'hero priority');imageCheck(str_contains($html,'Фото &quot;тест&quot;'),'safe alt');$preload=\app\services\ProductImagePreload::render($html);imageCheck(str_contains($preload,'photo.avif'),'preload chosen format');}
 $html=\app\services\PublicLcpImage::render('/images/missing.jpg','Нет фото');imageCheck(str_contains($html,'no_image.jpg')&&str_contains($html,'width="18" height="30"'),'missing source placeholder dimensions');
 $html=\app\services\PublicLcpImage::render('/images/bad.png','Фото');imageCheck(!str_contains($html,'bad.avif'),'corrupt derivative rejected');
 $html=\app\services\PublicLcpImage::render('/images/photo.png','Карточка',['eager'=>false,'attrs'=>['fetchpriority'=>'auto']]);imageCheck(str_contains($html,'loading="lazy"')&&str_contains($html,'fetchpriority="auto"'),'deferred cards');
 $html=\app\services\PublicLcpImage::render('/images/../../config/config_db.php','Нет фото');imageCheck(str_contains($html,'no_image.jpg')&&!str_contains($html,'config_db'),'unsafe path rejected');
 echo "Public LCP image: existing formats, real dimensions, exact preload, placeholder, corrupt assets, lazy cards and safe paths OK\n";
}finally{foreach(glob($fixture.'/images/*')as$file)unlink($file);rmdir($fixture.'/images');rmdir($fixture);}
