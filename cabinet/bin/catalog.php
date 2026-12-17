<?php
declare(strict_types=1);

use ITS\Catalog\Catalog;

if (!$catalogEnabled || !is_string($_GET['sku'] ?? '')) {
    http_response_code(404);
    exit;
}
header('X-Robots-Tag: noindex, nofollow');
$sku = $_GET['sku'] ?? 'ITS-01';
$catalog = new Catalog($db,$actor);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        $catalog->change($sku,$v,$action,array_diff_key($_POST,array_flip(['action','csrf','version'])));
        $_SESSION['flash'] = 'Изменения сохранены на стенде';
    } catch (DomainException $error) {
        $_SESSION['flash'] = $error->getMessage()==='denied'?'Нет доступа':$error->getMessage();
    } catch (PDOException | TypeError | ValueError | JsonException) {
        $_SESSION['flash'] = 'Проверьте данные и обновите страницу';
    }
    header('Location: /?catalog=1&sku='.rawurlencode($sku),true,303);
    exit;
}
try {
    if (isset($_GET['store'])) {
        $product = $catalog->storefront($sku);
    } else {
        $card = $catalog->editor($sku);
        if (isset($_GET['preview'])) {
            if (empty($_SESSION['catalog_opened'][$actor][$sku])) throw new DomainException('denied');
            $product = $card['content']+$card;
        } else {
            $_SESSION['catalog_opened'][$actor][$sku] = true;
        }
    }
} catch (DomainException) {
    http_response_code(404);
    exit;
}
if (isset($product)) {
    if (isset($_GET['store'])) {
        $receipt = $_SESSION['receipt'][$sku] ?? null;
        unset($_SESSION['receipt'][$sku]);
    }
    require __DIR__.'/../views/Product.php';
    exit;
}
