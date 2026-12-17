<?php
declare(strict_types=1);

use ITS\Storefront\Checkout;

header('X-Robots-Tag: noindex, nofollow');
$sku = $_GET['sku'] ?? '';
if (!$checkoutEnabled || !is_string($sku) || !isset(Checkout::IDS[$sku])) {
    http_response_code(404);
    exit;
}
try {
    $_SESSION['basket'] ??= [];
    $result = $checkout->submit($sku,$_POST,$_SESSION['basket']);
    $_SESSION['receipt'][$sku] = $result;
    header('Location: '.Checkout::path($sku),true,303);
} catch (DomainException $error) {
    http_response_code(in_array($error->getCode(),[404,409,422],true)?$error->getCode():422);
    header('Content-Type: text/html; charset=utf-8');
    echo esc($error->getMessage()).' · <a href="'.esc(Checkout::path($sku)).'">К товару</a>';
}
exit;
