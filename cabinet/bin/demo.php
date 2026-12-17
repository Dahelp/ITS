<?php
declare(strict_types=1);

use ITS\Core\{Store,Tasks};
use ITS\CRM\{QualificationController,QualificationService,ReportController,ReportService};
use ITS\Tests\CRM\{ReportFixture,QualificationFixture};

if (PHP_SAPI !== 'cli-server' || $_SERVER['REMOTE_ADDR'] !== '127.0.0.1'
    || !preg_match('/^127\.0\.0\.1:[0-9]+$/D',$_SERVER['HTTP_HOST'] ?? '')) {
    http_response_code(403);
    exit;
}
require dirname(__DIR__).'/vendor/autoload.php';
$nonce = bin2hex(random_bytes(16));
header("Content-Security-Policy: script-src 'nonce-$nonce'; default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Cache-Control: no-store');
session_name('its_cabinet_demo');
session_start(['cookie_samesite'=>'Strict','cookie_httponly'=>true,'use_strict_mode'=>true]);
date_default_timezone_set('Europe/Moscow');
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$path = dirname(__DIR__).'/var';
if (!is_dir($path)) {
    mkdir($path,0700,true);
}
$file = $path.'/'.hash('sha256',$csrf).'.sqlite';
if (!is_file($file)) {
    $seed = QualificationFixture::fresh();
    ReportFixture::seed($seed);
    $seed->query("INSERT INTO permissions VALUES(1,11,'lead.export')");
    $seed->query('VACUUM INTO ?',[$file]);
}
$db = new Store(new PDO('sqlite:'.$file));
$db->db->exec('PRAGMA foreign_keys=ON');
$strategyEnabled = getenv('ITS_STRATEGY_DISABLED') !== '1';
if (!$strategyEnabled && isset($_GET['strategy'])) {
    http_response_code(503);
    exit('Раздел временно отключён');
}
$salesEnabled = getenv('ITS_SALES_DISABLED') !== '1';
if ($salesEnabled) ITS\CRM\SalesService::install($db);
$ordersEnabled = $salesEnabled && getenv('ITS_ORDERS_DISABLED')!=='1';
if ($ordersEnabled) ITS\CRM\OrderService::install($db);
$catalogEnabled = getenv('ITS_CATALOG_DISABLED')!=='1';
if ($catalogEnabled) ITS\Catalog\Catalog::install($db);
$insightsEnabled = $catalogEnabled && getenv('ITS_INSIGHTS_DISABLED')!=='1';
$automationEnabled = getenv('ITS_AUTOMATION_DISABLED')!=='1';
if ($automationEnabled) ITS\Automation\Automation::install($db);
$storefrontEnabled = $catalogEnabled && getenv('ITS_STOREFRONT_DISABLED')!=='1';
$checkoutEnabled = $catalogEnabled && getenv('ITS_CHECKOUT_DISABLED')!=='1';
$dashboardEnabled = getenv('ITS_DASHBOARD_DISABLED')!=='1';
$actor = $_SESSION['actor'] ?? 11;
$checkout = new ITS\Storefront\Checkout($db,$_SESSION['checkout_key'] ??= bin2hex(random_bytes(32)),$actor);
$people = [11=>'Руководитель',12=>'Анна',13=>'Михаил'];
$states = ['new'=>'Новые','working'=>'В работе','qualified'=>'Квалифицированы','closed'=>'Закрыты'];
$sources = ['storefront'=>'Учебная витрина','search'=>'Поиск','unknown'=>'Неизвестно'];
$api = new QualificationController(new QualificationService($db),$csrf);
$tasks = new Tasks($db);
$id = (string)($_GET['id'] ?? '');
function esc(mixed $v): string {
    return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function fields(string $action, int $version = 0): string {
    global $csrf;
    return '<input type="hidden" name="csrf" value="'.esc($csrf).'"><input type="hidden" name="action" value="'.
        esc($action).'"><input type="hidden" name="version" value="'.$version.'">';
}
function options(array $items, mixed $current): string {
    $html = '';
    foreach ($items as $value=>$label) {
        $html .= '<option value="'.esc($value).'"'.((string)$current === (string)$value ? ' selected' : '').'>'.esc($label).'</option>';
    }
    return $html;
}

if ($_SERVER['REQUEST_METHOD']==='GET' && isset($_GET['dashboard'])) require __DIR__.'/dashboard.php';
if ($_SERVER['REQUEST_METHOD']==='GET' && isset($_GET['orders'],$_GET['print'])) require __DIR__.'/orders.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf,$_POST['csrf'])) {
        http_response_code(403);
        exit;
    }
    if (isset($_GET['store'])) require __DIR__.'/checkout.php';
    $action = (string)($_POST['action'] ?? '');
    $v = (int)($_POST['version'] ?? 0);
    $code = 422;
    if ($action === 'role' && isset($people[(int)$_POST['actor']])) {
        $_SESSION['actor'] = (int)$_POST['actor'];

        if (isset($_GET['dashboard']) && $dashboardEnabled) {
            header('Location: /?dashboard=1',true,303);
            exit;
        }
        header(isset($_GET['strategy']) ? 'Location: /?strategy=1' : 'Location: /',true,303);
        exit;
    }
    if (isset($_GET['storefront'])) {
        require __DIR__.'/storefront.php';
        $flash = '';
        $day = $tasks->day($actor,time());
        require dirname(__DIR__).'/views/Report.php';
        exit;
    }
    if (isset($_GET['strategy'])) require __DIR__.'/strategy.php';
    if (isset($_GET['automation'])) require __DIR__.'/automation.php';
    if (isset($_GET['catalog'])) require __DIR__.'/catalog.php';
    if (isset($_GET['orders'])) require __DIR__.'/orders.php';
    if ($salesEnabled && isset($_GET['sales'])) {
        $service = new ITS\CRM\SalesService($db,$actor);
        try {
            if ($action==='profile') {
                $service->profile((string)$_POST['lead'],(string)$_POST['client'],$v,$_POST);
            } elseif ($action==='deal') {
                $service->create((string)$_POST['lead'],$v,$_POST);
            } elseif ($action==='stage') {
                $service->advance((int)$_POST['deal'],$v,(string)$_POST['next'],(string)($_POST['reason'] ?? ''));
            } else {
                throw new DomainException('invalid');
            }
            $_SESSION['flash'] = $action==='profile' ? 'Профиль сохранён' : 'Сделка сохранена';
        } catch (DomainException $error) {
            $_SESSION['flash'] = match ($error->getMessage()) {
                'hidden','denied'=>'Нет доступа', 'invalid'=>'Заполните обязательные поля и причину проигрыша',
                default=>$error->getMessage()
            };
        } catch (PDOException | TypeError) {
            $_SESSION['flash'] = 'Не удалось сохранить. Обновите список.';
        }
        header('Location: /?sales=1',true,303);
        exit;
    }
    if ($action === 'sample' && $actor === 11) {
        $intent = $_POST['intent'] ?? '';
        if (!is_string($intent) || !preg_match('/^[a-f0-9]{64}$/D',$intent)) {
            http_response_code(422);
            exit;
        }
        $request = ITS\Tests\CRM\IntakeFixture::request(1);
        $request['intent'] = $intent;
        $request['session'] = hash('sha256',$csrf);
        [$status,$result] = (new ITS\CRM\IntakeService($db,1,11))->accept($request,false);
        if (!isset($result['number'])) {
            http_response_code($status);
            exit;
        }
        $query = ['id'=>$result['number'],'from'=>date('Y-m-d'),'to'=>date('Y-m-d',strtotime('tomorrow'))];
        header('Location: /?'.http_build_query($query),true,303);
        exit;
    }
    if ($action === 'task') {
        try {
            $tasks->transition($actor,(string)$_POST['task'],$v,(string)$_POST['state'],(string)($_POST['result'] ?? ''));
            $code = 200;
        } catch (DomainException $e) {
            $code = $e->getMessage() === 'conflict' ? 409 : 422;
        }
    } else {
        $data = $_POST;
        if ($action === 'assign') {
            $data['owner'] = (int)$_POST['owner'];
        }
        if (($data['status'] ?? '') === 'qualified') {
            $data['nextTask'] = ['owner'=>(int)($data['owner'] ?? 0),'title'=>$data['title'] ?? '',
                'due'=>strtotime((string)($data['due'] ?? ''))];
        }
        [$code] = $api->handle($actor,$id,$action,$data,$v,$csrf);
    }
    $_SESSION['flash'] = match ($code) {
        200=>'Изменения сохранены',409=>'Карточка обновлена другим сотрудником. Проверьте новую версию.',
        422=>'Проверьте поля и завершите открытые задачи перед закрытием.',default=>'Нет доступа'
    };
    header('Location: /?'.http_build_query($_GET),true,303);
    exit;
}

if (isset($_GET['strategy'])) require __DIR__.'/strategy.php';
if (isset($_GET['catalog']) || isset($_GET['store'])) require __DIR__.'/catalog.php';
if (isset($_GET['automation'])) require __DIR__.'/automation.php';
if (isset($_GET['storefront'])) require __DIR__.'/storefront.php';
if (isset($_GET['insights'])) require __DIR__.'/insights.php';
$filter = array_intersect_key($_GET,array_flip(['from','to','source','owner'])) + ReportFixture::FILTER;
foreach (['owner','source'] as $key) {
    if (($filter[$key] ?? '') === '') unset($filter[$key]);
}
if (isset($filter['owner']) && $filter['owner'] !== 'none') $filter['owner'] = (int)$filter['owner'];
if (isset($_GET['export'])) {
    [$status,$rows] = (new ReportController(new ReportService($db)))->handle($actor,1,$filter,true);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    if ($status === 200) {
        header('Content-Disposition: attachment; filename="leads.json"');
    }
    echo json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
    exit;
}
[$code,$report] = (new ReportController(new ReportService($db)))->handle($actor,1,$filter);
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
$day = $tasks->day($actor,time());
$reminders = $automationEnabled && isset($_GET['day']) ? $db->query("SELECT target,due FROM automation_jobs
    WHERE team=1 AND rule='sla' AND result='done' AND manager=?",[$actor])->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_COLUMN) : [];
if (!$strategyEnabled) {
    $day = array_filter($day,static fn($task)=>$task['kind']==='lead');
}
require dirname(__DIR__).'/views/Report.php';
