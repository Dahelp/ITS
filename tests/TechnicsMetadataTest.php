<?php
require dirname(__DIR__).'/vendor/autoload.php';
use app\services\TechnicsMetadata;
$seen = [];
foreach ([['Мини-погрузчик','New Holland','L185'], ['Телескопический погрузчик','JCB','525-60'], ['Квадроцикл','CFMOTO','X8']] as [$type,$brand,$model]) {
    $seo = TechnicsMetadata::build($type,$brand,$model);
    if ($seo['title'] === "Шины на $type $brand $model") throw new RuntimeException('Title repeats H1');
    foreach ($seo as $value) {
        if (!str_contains($value,"$brand $model") || preg_match('/[{}]/u',$value)) throw new RuntimeException('Missing model or unresolved placeholder');
    }
    if (isset($seen[$seo['description']])) throw new RuntimeException('Duplicate description');
    $seen[$seo['description']] = true;
}
$seo = TechnicsMetadata::build(' Мини-погрузчик ', 'New  Holland', ' L185 ');
if (!str_contains($seo['title'], 'мини-погрузчик New Holland L185')) throw new RuntimeException('Whitespace/case normalization');
echo "Technics metadata: model identity, distinct title/H1, descriptions and normalization OK\n";
