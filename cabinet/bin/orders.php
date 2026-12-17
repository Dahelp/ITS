<?php
declare(strict_types=1);

use ITS\CRM\OrderService;

if (!$ordersEnabled) {
    http_response_code(404);
    exit;
}
$service = new OrderService($db,$actor);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $deal = (int)($_POST['deal'] ?? 0);
    try {
        match ($action) {
            'issue'=>$service->issue($deal,$v,$_POST['expires'] ?? '',$_POST['items'] ?? []),
            'approve','simulate','order'=>$service->act($deal,(int)($_POST['quote'] ?? 0),$action),
            'event'=>$service->event($deal,$v,$_POST['token'] ?? '',$_POST['kind'] ?? '',$_POST['amount'] ?? ''),
            default=>throw new DomainException('invalid')
        };
        $_SESSION['flash'] = 'Сохранено в учебной базе';
    } catch (DomainException $e) {
        $_SESSION['flash'] = match ($e->getMessage()) {
            'denied'=>'Нет доступа','invalid'=>'Проверьте поля формы',default=>$e->getMessage()
        };
    } catch (PDOException | TypeError | JsonException | ValueError) {
        $_SESSION['flash'] = 'Не удалось сохранить. Проверьте данные.';
    }
    header('Location: /?orders=1&deal='.$deal,true,303);
    exit;
}
try {
    $q = $service->printable((int)$_GET['print']);
} catch (DomainException) {
    http_response_code(404);
    exit;
}
?>
<!doctype html><html lang="ru"><meta charset="utf-8"><title>КП №<?= $q['id'] ?></title>
<style>body{font:16px system-ui;max-width:900px;margin:3em auto}table{width:100%;text-align:left;border-collapse:collapse}td,th{padding:8px;border-bottom:1px solid #ccd;overflow-wrap:anywhere}@media print{button{display:none}}</style>
<strong>ITS Center · Учебное предложение</strong>
<?php require __DIR__.'/../views/Quote.php'; ?>
<button>Печать / PDF</button>
<script nonce="<?= esc($nonce) ?>">document.querySelector('button').onclick=()=>window.print()</script></html>
<?php exit;
