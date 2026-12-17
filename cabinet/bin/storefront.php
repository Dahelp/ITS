<?php
declare(strict_types=1);

use ITS\Storefront\{Audit,Comparison};

header('X-Robots-Tag: noindex, nofollow');
try {
    if (!$storefrontEnabled) throw new DomainException();
    $audit = new Audit($db,$actor);
    $audit->authorize();
} catch (DomainException) {
    http_response_code(404);
    exit;
}
$snapshot = Comparison::example();
$problem = '';
$submitted = $_SERVER['REQUEST_METHOD']==='POST';
if ($submitted) {
    $snapshot = $action==='compare' && is_string($_POST['snapshot'] ?? null) ? $_POST['snapshot'] : '';
}
try {
    $comparison = Comparison::compare($snapshot);
} catch (InvalidArgumentException | JsonException $e) {
    http_response_code(422);
    $problem = $e instanceof JsonException?'Некорректный JSON':$e->getMessage();
    if (strlen($snapshot)>65536) $snapshot = '';
    $comparison = [];
}
$routes = $audit->routes();
$checks = $audit->products(static function ($product,$sku,$catalog) use ($checkout,$checkoutEnabled,$csrf,$actor) {
    ob_start();
    try {
        require __DIR__.'/../views/Product.php';
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
});
