<?php
require dirname(__DIR__).'/vendor/autoload.php';
use app\services\TechnicsMetadata;
$rules=json_decode(file_get_contents(dirname(__DIR__).'/app/data/title-h1-csv-20261207.json'),true,512,JSON_THROW_ON_ERROR);
$count=0;
foreach($rules as $path=>$rule){
 if(!str_starts_with($path,'/technics/'))continue;
 $alias=substr($path,strlen('/technics/'));
 if(TechnicsMetadata::titleForAlias($alias,$rule['before'])!==$rule['after'])throw new RuntimeException('CSV value mismatch '.$path);
 if(TechnicsMetadata::titleForAlias($alias,'Already edited title')!=='Already edited title')throw new RuntimeException('Unrelated title changed');
 $count++;
}
if($count!==56||TechnicsMetadata::titleForAlias('not-in-the-csv','Unchanged title')!=='Unchanged title')throw new RuntimeException('Scope mismatch');
echo "56 equipment Titles exactly match CSV; other aliases and changed source titles remain untouched\n";