<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || array_slice($argv,1) !== ['crm','--synthetic']) {
    exit(2);
}
require __DIR__.'/../vendor/autoload.php';
$store = ITS\Tests\Fixture::fresh();
echo 'Synthetic teams: '.$store->query('SELECT COUNT(DISTINCT team) FROM members')->fetchColumn().PHP_EOL;
