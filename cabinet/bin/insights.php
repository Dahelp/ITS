<?php
declare(strict_types=1);

use ITS\Insights\Insights;

header('X-Robots-Tag: noindex, nofollow');
try {
    if (!$insightsEnabled) throw new DomainException();
    $insights = new Insights($db,$actor);
    if (isset($_GET['xml'])) {
        $xml = $insights->xml($_GET);
        header('Content-Type: application/xml; charset=utf-8');
        echo $xml;
        exit;
    }
    $pages = $insights->registry($_GET);
    $channels = $insights->leads();
    $ledger = $ordersEnabled ? $insights->orders() : null;
} catch (DomainException) {
    http_response_code(404);
    exit;
} catch (InvalidArgumentException) {
    http_response_code(400);
    exit;
}
