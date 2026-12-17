<?php
declare(strict_types=1);

use ITS\Strategy\{Policy,GraphController,GraphModel,WorkspaceService,ReviewService,ImportService};
use ITS\Tests\Strategy\GraphFixture;

if (!isset($db,$actor,$csrf)) exit;
GraphFixture::install($db);
$policy = new Policy($db,$actor,1);
$ws = new WorkspaceService($policy);
$admin = $policy->has('team');
$workId = (string)($_GET['task'] ?? '');
$base = '/?strategy=1';
$tabs = ['table'=>'Таблица','board'=>'Доска','calendar'=>'Календарь','day'=>'Мой день'];
if ($admin) $tabs += ['plan'=>'Цели и инициативы','import'=>'Импорт','metrics'=>'Метрики','regular'=>'Повторы и проверки','progress'=>'Разработка ITS'];
$tab = isset($tabs[$_GET['view'] ?? '']) ? $_GET['view'] : 'table';
$keys = array_flip(['q','display','direction','priority','owner','context_id','late']);
$filters = array_intersect_key($_GET,$keys);
if (isset($_GET['saved'])) {
    $filters = json_decode($db->query('SELECT filters FROM saved_views WHERE team=1 AND actor=?',[$actor])->fetchColumn() ?: '{}',true);
}
$url = $base.'&view='.$tab.'&'.http_build_query($filters);
$import = new ImportService($policy);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    // The parent router has already verified CSRF and handled role changes.
    $next = $workId ? $base.'&task='.rawurlencode($workId) : $url;
    $message = 'Изменения сохранены';
    try {
        switch ($action) {
            case 'measure':
                (new ITS\Strategy\MetricsService($policy))->record((int)$_POST['goal'],$_POST,$v);
                $next = $base.'&view=metrics&goal='.(int)$_POST['goal'];
                break;
            case 'tick':
                if (getenv('ITS_TICK_DISABLED')==='1') throw new DomainException('Генератор выключен');
                $newId = (new ITS\Strategy\RecurrenceService($policy))->tick($_POST['template'],$_POST['day']);
                $next = $base.'&task='.$newId;
                break;
            case 'observe':
                (new ITS\Strategy\RecurrenceService($policy))->observe($_POST['resource'],$_POST['check'],
                    $_POST['code'],$_POST['event'],$_POST['state']);
                break;
            case 'move':
                if ($tab==='board') $next = $url;
                (new ReviewService($policy))->move($workId,$v,$_POST['move'],$_POST['note'] ?? '',isset($_POST['self']));
                break;
            case 'upload':
                $policy->task($workId);
                $file = $_FILES['attachment'] ?? [];
                if (($file['error'] ?? 1)!==UPLOAD_ERR_OK || $file['size']>1048576 || !is_uploaded_file($file['tmp_name'])) {
                    throw new DomainException('Выберите текстовый файл до 1 МБ');
                }
                $tasks->attach($actor,$workId,'file',file_get_contents($file['tmp_name']));
                break;
            case 'reminder':
                $task = $policy->task($workId);
                if ($task['owner']!==$actor) throw new DomainException('Только исполнитель');
                $when = GraphModel::date($_POST['when'] ?? '');
                if (!$when || $when<=time()) throw new DomainException('Укажите будущее время');
                $_SESSION['reminders'][$actor][$workId] = $when;
                break;
            case 'material':
                $policy->task($workId);
                $tasks->attach($actor,$workId,$_POST['kind'],$_POST['body']);
                break;
            case 'save':
                $policy->check();
                $db->query('INSERT INTO saved_views VALUES(?,1,?) ON CONFLICT(actor,team) DO UPDATE SET filters=excluded.filters',
                    [$actor,json_encode($filters)]);
                $message = 'Фильтр сохранён для текущего сотрудника';
                break;
            case 'preview':
                [$hash,$items] = $ws->bulk($_POST['ids'] ?? [],$_POST['priority']);
                $_SESSION['bulk'] = [$actor,$hash,array_keys($items),$_POST['priority']];
                $next = $base.'&preview=1';
                $message = 'Проверьте список перед применением';
                break;
            case 'bulk':
                [$who,$hash,$ids,$priority] = $_SESSION['bulk'] ?? [null,null,[],null];
                if ($who!==$actor || !hash_equals($hash,$_POST['token'] ?? '')) throw new DomainException('Повторите предпросмотр');
                $ws->bulk($ids,$priority,$hash);
                unset($_SESSION['bulk']);
                break;
            case 'undo':
                $kept = $import->undo((string)$_POST['batch']);
                $message = $kept ? 'Сохранены для ручной сверки · '.implode(', ',$kept) : 'Откат выполнен';
                $next = $base.'&view=import';
                break;
            case 'apply':
                if (getenv('ITS_IMPORT_DISABLED')==='1') throw new DomainException('Импорт выключен');
                $n = $import->apply(ImportService::registry(),(int)$_POST['goal'],$_POST['token'],$_POST['choices'] ?? []);
                $message = 'Изменено записей · '.$n;
                $next = $base.'&view=import&goal='.(int)$_POST['goal'];
                break;
            default:
                $result = (new GraphController($policy))->change($action,$_POST,$workId,$v);
                if ($result) $next = $base.'&task='.rawurlencode($result);
        }
    } catch (DomainException $error) {
        $message = $error->getMessage()==='denied' ? 'Нет доступа' : $error->getMessage();
    } catch (PDOException | TypeError $error) {
        $message = 'Проверьте значения полей и повторите действие';
    }
    $_SESSION['flash'] = $message;
    header('Location: '.$next,true,303);
    exit;
}
if (isset($_GET['download'])) {
    try {
        $policy->task($workId);
        $key = (string)$_GET['download'];
        if (!$db->query("SELECT 1 FROM materials WHERE id=? AND task_id=? AND kind='file'",[$key,$workId])->fetchColumn()) {
            throw new DomainException('denied');
        }
        $body = $tasks->material($actor,$key);
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="material.txt"');
        echo $body;
    } catch (DomainException) {
        http_response_code(404);
    }
    exit;
}
$rows = $ws->rows($filters+['day'=>$tab==='day']);
if (isset($_GET['export'])) {
    if (!$policy->has('export')) {
        http_response_code(403);
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="strategy.json"');
    echo json_encode(array_values($rows),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
    exit;
}
$all = !$filters && $tab!=='day' ? $rows : $ws->rows();
$goals = $initiatives = [];
if ($admin) {
    $goals = $db->query('SELECT * FROM goals WHERE team=1 ORDER BY id')->fetchAll();
    $initiatives = $db->query('SELECT i.* FROM initiatives i JOIN contexts c ON i.id=c.id WHERE c.team=1 AND i.id NOT IN (SELECT object_id FROM archived_imports) ORDER BY i.rowid')->fetchAll();
}
$work = $all[$workId] ?? null;
$labels = GraphModel::STATES;
$directions = array_combine(GraphModel::DIRECTIONS,GraphModel::DIRECTIONS);
$priorities = ['P1'=>'P1','P2'=>'P2','P3'=>'P3'];
$day = $tasks->day($actor,time());
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
require dirname(__DIR__).'/views/Report.php';
exit;
