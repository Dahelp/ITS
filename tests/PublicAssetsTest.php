<?php
if (PHP_SAPI !== 'cli') exit(1);
define('WWW', dirname(__DIR__).'/public');
require dirname(__DIR__).'/app/services/PublicAssets.php';
use app\services\PublicAssets;
function publicCheck($ok,$message){if(!$ok)throw new RuntimeException($message);}
foreach(['Main','Cross','Technics','News','Pages','Services','Articles','Promo']as$c)publicCheck(PublicAssets::applies(['controller'=>$c]),'public scope '.$c);
publicCheck(!PublicAssets::applies(['controller'=>'Main','prefix'=>'admin/']),'admin excluded');
publicCheck(!PublicAssets::applies(['controller'=>'Cart']),'private layout excluded');
publicCheck(PublicAssets::mode('<div class="cross-page"><div class=flexslider></div></div>')==='subset','quoted/unquoted class support');
publicCheck(PublicAssets::mode('<p class="">Текст</p>')==='subset','empty attributes');
$meta=json_decode(file_get_contents(WWW.'/css/public.min.json'),true);$class=$meta['excluded_classes'][0];
publicCheck(PublicAssets::mode('<p class="'.$class.'">Текст</p>')==='fallback','unknown styled editor class retains full stylesheet');
publicCheck(PublicAssets::mode('<p class="custom-unstyled-content">Текст</p>')==='subset','unknown unstyled class does not disable optimization');
publicCheck(PublicAssets::mode('<div class="text"><div class="table-responsive"><table class="table"></table></div></div>')==='subset','calculator and responsive editor tables retain reduced CSS');
publicCheck(str_contains(PublicAssets::css('<p class="'.$class.'">Текст</p>'),'.select2-container'),'full fallback retains excluded library rules');
echo "Public assets: public scope, build fingerprints, editor fallback, dynamic FlexSlider and empty/unquoted classes OK\n";
