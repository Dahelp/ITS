<?php
declare(strict_types=1);

use ITS\Automation\Automation;

header('X-Robots-Tag: noindex, nofollow');
try {
    if (!$automationEnabled) throw new DomainException();
    $engine = new Automation($db,$actor);
    $panel = $engine->dashboard();
} catch (DomainException) {
    http_response_code(404);
    exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $event = $_POST['event'] ?? '';
    try {
        if ($action==='enqueue') {
            $n = $engine->enqueue($_POST['rule'] ?? '',$_POST['hash'] ?? '',(int)($_POST['size'] ?? 0));
            $message = 'Добавлено в очередь · '.$n;
        } elseif ($action==='pause' || $action==='resume') {
            $engine->pause($action==='pause');
            $message = $action==='pause'?'Обработка остановлена':'Обработка возобновлена';
        } elseif ($action==='replay') {
            $engine->replay($event);
            $message = 'Команда возвращена в очередь';
        } elseif ($action==='step' || $action==='simulate') {
            $message = match ($engine->step($event,$action==='simulate')) {
                'done'=>'Действие выполнено','skipped'=>'Условия изменились, действие пропущено',
                'retry'=>'Ошибка. Изменения отменены, повтор отложен','dead'=>'Попытки исчерпаны'
            };
        } else {
            throw new DomainException('Неизвестное действие');
        }
        $_SESSION['flash'] = $message;
    } catch (DomainException $e) {
        $_SESSION['flash'] = $e->getMessage();
    } catch (PDOException | TypeError) {
        $_SESSION['flash'] = 'Проверьте параметры и обновите очередь';
    }
    header('Location: /?automation=1',true,303);
    exit;
}
foreach (Automation::RULES as $rule=>$title) $previews[$rule] = $engine->preview($rule);
