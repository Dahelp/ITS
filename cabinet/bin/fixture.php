<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !in_array(array_slice($argv,1), [['crm','--synthetic'],['strategy','--synthetic']],true)) {
    exit(2);
}
require __DIR__.'/../vendor/autoload.php';
$store = $argv[1] === 'strategy' ? ITS\Tests\Strategy\GraphFixture::fresh() : ITS\Tests\Fixture::fresh();
echo 'Synthetic teams: '.$store->query('SELECT COUNT(DISTINCT team) FROM members')->fetchColumn().PHP_EOL;
