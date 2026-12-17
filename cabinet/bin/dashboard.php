<?php
declare(strict_types=1);

use ITS\Dashboard\Overview;
use ITS\Tests\Strategy\GraphFixture;

header('X-Robots-Tag: noindex, nofollow');
if (!$dashboardEnabled) {
    http_response_code(404);
    exit;
}
if ($strategyEnabled) GraphFixture::install($db);
try {
    $overview = (new Overview($db,$actor))->read([
        'strategy'=>$strategyEnabled,'sales'=>$salesEnabled,'orders'=>$ordersEnabled,
        'catalog'=>$catalogEnabled,'insights'=>$insightsEnabled,'automation'=>$automationEnabled
    ],time(),(int)($_GET['page'] ?? 1));
} catch (DomainException) {
    http_response_code(404);
    exit;
}
$day = (new ITS\Core\Tasks($db))->day($actor,time());
if (!$strategyEnabled) $day = array_filter($day,static fn($t)=>$t['kind']==='lead');
$flash = '';
require dirname(__DIR__).'/views/Report.php';
exit;
