<?php
use ITS\CRM\SalesService;

$d = $overview;
$crm = '/?'.http_build_query($d['period']);
$money = static fn($amount)=>number_format($amount/100,2,',',' ').' ₽';
$tabs = ['all'=>'Все','mine'=>'Мои','late'=>'Просрочены'];
$tab = is_string($_GET['list'] ?? null) && isset($tabs[$_GET['list']]) ? $_GET['list'] : 'all';
$list = $d['lists'][$tab];
$colors = ['new'=>'#386ead','working'=>'#13806d','qualified'=>'#8062af','closed'=>'#85959f'];
$sales = $d['sales'] ?? null;
$project = $d['strategy'] ?? null;
?>
<style>
main,.bar{width:min(1240px,94%)}main>nav{font-size:14px;gap:6px 17px}main>nav a{text-decoration:none;color:#405461;padding:5px 0}
main>nav a:first-child{font-weight:700;color:#006452;border-bottom:2px solid}main>nav a:hover,.desk a:hover{text-decoration:underline}
.desk{font-variant-numeric:tabular-nums;--line:#e2e9ec;--muted:#526773}
.desk a{text-decoration:none}.desk small{display:block;color:var(--muted);font-size:13px}.desk h1,.desk h2,.desk p{margin:0}
.desk h1{font-size:clamp(26px,3vw,34px);letter-spacing:-1.1px}.desk h2{font-size:18px;letter-spacing:-.4px}
.desk .spread{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.desk .hero{margin:20px 0}.desk .refresh{border:1px solid #c5d4d6;padding:8px 14px;border-radius:7px;background:white;font-weight:600}
.desk .tiles,.desk .columns{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}
.desk .columns{grid-template-columns:minmax(0,1.45fr) minmax(0,1fr);margin:16px 0;align-items:start}
.desk .stack{display:grid;gap:16px;min-width:0}.desk section,.desk .tile{min-width:0;margin:0;padding:20px;border:1px solid #dce5e9;border-radius:13px;background:white;overflow-wrap:anywhere}
.desk .tile{display:flex;flex-direction:column;color:inherit;font-weight:600;gap:4px}.desk .tile strong{font-size:34px;letter-spacing:-1px;line-height:1.25}
.desk .tile small{font-weight:400;margin-top:auto}.desk .primary{background:#103f45;color:white;border-color:#103f45}.desk .primary small{color:#bce9db}
.desk .seg{display:flex;flex-wrap:wrap;gap:5px;margin:16px 0 8px}.desk .seg a{border-radius:6px;padding:6px 11px;font-size:14px;background:#f0f4f6;color:#36515b}
.desk .seg [aria-current]{background:#096354;color:white}.desk .row{border-top:1px solid var(--line);padding:12px 0;display:flex;align-items:center;justify-content:space-between;gap:14px}
.desk .row:last-child{padding-bottom:0}.desk .row b{font-size:15px}.desk .when{font-size:13px;text-align:right;flex-shrink:0}
.desk .track{display:flex;margin:18px 0;height:12px;gap:2px;border-radius:6px;overflow:hidden;background:#eef2f4}
.desk .dot{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:9px}
.desk .badge{font-size:13px;font-weight:600;padding:4px 9px;background:#e3f2ee;color:#06594b;border-radius:5px}
.desk .bill{font-size:24px;display:block;letter-spacing:-.6px}.desk .note{margin:14px 0;padding:12px 14px;background:#f2f6f7;border-radius:8px}
.desk .spread+h2,.desk .spread+.row,.desk h2+.row{margin-top:14px}.desk .quiet{padding:24px 0;color:var(--muted)}
@media(max-width:900px){.desk .tiles{grid-template-columns:1fr 1fr}.desk .columns{grid-template-columns:1fr}}
@media(max-width:540px){.desk .tile,.desk section{padding:13px}.desk .tiles,.desk .columns,.desk .stack{gap:10px}.desk .tile{font-size:14px}.desk .seg a{padding:5px 7px;font-size:13px}.desk .row{gap:8px}.desk .when{max-width:96px}}
</style>
<div class="desk">
<div class="spread hero"><div><h1>Рабочий стол</h1>
<small><?= $d['team']?'Вся команда':'Доступные мне записи' ?> · за всю учебную сессию · <?= date('d.m.Y, H:i:s',$d['now']) ?> МСК</small></div>
<a class="refresh" href="/?dashboard=1&amp;list=<?= $tab ?>&amp;page=<?= $list['page'] ?>">↻ Обновить</a></div>
<div class="tiles">
<a class="tile primary" href="<?= esc($crm) ?>">Обращения<strong><?= $d['total'] ?></strong><small>Новых · <?= $d['counts']['new'] ?></small></a>
<a class="tile" href="/?dashboard=1&amp;list=late#tasks">Просроченные задачи<strong class="<?= $d['lists']['late']['count']?'late':'' ?>"><?= $d['lists']['late']['count'] ?></strong><small>CRM · <?= $d['lateCrm'] ?><?= $project?' &nbsp; Стратегия · '.$project['late']:'' ?></small></a>
<?php if ($sales): ?><a class="tile" href="/?sales=1">Открытые сделки<strong><?= $sales['open'] ?></strong><small><?= $sales['open']>$sales['missing']?$money($sales['sum']):($sales['open']?'Сумма не указана':'Нет активных сделок') ?><?= $sales['missing']?' · без суммы '.$sales['missing']:'' ?></small></a><?php endif ?>
<a class="tile" href="/?day=1">Мой день<strong><?= $d['lists']['mine']['count'] ?></strong><small>Личные задачи →</small></a>
</div>
<div class="columns"><div class="stack">
<section id="tasks"><div class="spread"><h2>Ближайшие задачи</h2><a href="/?day=1">Мой день →</a></div>
<div class="seg"><?php foreach ($tabs as $key=>$title): ?>
<a href="/?dashboard=1&amp;list=<?= $key ?>#tasks" <?= $tab===$key?'aria-current="page"':'' ?>><?= $title ?> · <?= $d['lists'][$key]['count'] ?></a>
<?php endforeach ?></div>
<?php if (!$list['items']): ?><p class="quiet"><?= $tab==='late'?'Просроченных задач нет':'В этой выборке нет открытых задач' ?></p><?php endif ?>
<?php foreach ($list['items'] as $task):
$isLead = $task['kind']==='lead';
$target = $isLead?'/?id='.rawurlencode($task['context_id']):'/?strategy=1&task='.rawurlencode($task['id']); ?>
<a class="row" href="<?= esc($target) ?>"><div><b><?= esc($task['title']) ?></b>
<small><?= $isLead?'CRM · №'.esc(substr($task['context_id'],0,8)):'Стратегия' ?> · <?= esc($people[$task['owner']] ?? 'Без назначения') ?><?= ($task['display'] ?? '')==='blocked'?' · Заблокирована':'' ?></small></div>
<span class="when <?= $task['overdue']?'late':'' ?>"><?= $task['overdue']?'Просрочено<br>':'' ?><?= $task['due']?date('d.m.Y H:i',$task['due']):'Без срока' ?></span></a>
<?php endforeach ?>
<?php if ($list['pages']>1): ?><div class="row">
<?php if ($list['page']>1): ?><a href="/?dashboard=1&amp;list=<?= $tab ?>&amp;page=<?= $list['page']-1 ?>#tasks">← Назад</a><?php endif ?>
<small>Страница <?= $list['page'] ?> из <?= $list['pages'] ?></small>
<?php if ($list['page']<$list['pages']): ?><a href="/?dashboard=1&amp;list=<?= $tab ?>&amp;page=<?= $list['page']+1 ?>#tasks">Далее →</a><?php endif ?>
</div><?php endif ?>
</section>
<?php if ($project): ?>
<section><div class="spread"><h2>Стратегия продвижения</h2><a href="/?strategy=1">Таблица →</a></div>
<div class="note spread"><span>Выполнено · <b><?= $project['stages']['done'] ?? 0 ?> из <?= $project['total'] ?></b></span><a href="/?strategy=1&amp;view=board">Доска →</a></div>
<?php foreach (['blocked'=>'Заблокированы','review'=>'На проверке','active'=>'В работе','ready'=>'Готовы к работе'] as $key=>$title): ?>
<a class="row" href="/?strategy=1&amp;display=<?= $key ?>"><?= $title ?><b><?= $project['stages'][$key] ?? 0 ?></b></a>
<?php endforeach ?>
<?php if ($project['team']): ?><div class="row"><a href="/?strategy=1&amp;view=metrics">Недельные метрики →</a><a href="/?strategy=1&amp;view=progress">Разработка ITS →</a></div><?php endif ?>
</section><?php endif ?>
<?php if (isset($d['catalog'])): ?>
<section><div class="spread"><h2>Сайт и публикации</h2><a href="/?catalog=1">Каталог →</a></div>
<div class="row">На витрине <b><?= $d['catalog']['live'] ?> из <?= $d['catalog']['total'] ?></b></div>
<div class="row">На согласовании <b><?= $d['catalog']['review'] ?></b></div>
<?php if (isset($d['events'])): ?>
<a class="row" href="/?insights=1#events">Заявки с событием CRM <b><?= $d['events']['confirmed'] ?></b></a>
<small>Без события · <?= $d['events']['missing'] ?>, включая исходные записи. Внешняя аналитика не подключена.</small>
<?php if ($checkoutEnabled): ?><div class="row">Добавления в корзину <b><?= count($_SESSION['basket']['events'] ?? []) ?></b></div><?php endif ?>
<?php endif ?></section><?php endif ?>
</div><div class="stack">
<section><div class="spread"><h2>Состояние обращений</h2><a href="<?= esc($crm) ?>">Все →</a></div>
<div class="track" aria-hidden="true"><?php foreach ($d['counts'] as $key=>$n): if (!$n) continue; ?><span style="flex:<?= $n ?>;background:<?= $colors[$key] ?>"></span><?php endforeach ?></div>
<?php foreach ($d['counts'] as $key=>$n): ?>
<a class="row" href="<?= esc($crm) ?>&amp;status=<?= $key ?>"><span><i class="dot" style="background:<?= $colors[$key] ?>"></i><?= esc($states[$key]) ?></span><b><?= $n ?></b></a>
<?php endforeach ?>
<a class="row" href="<?= esc($crm) ?>&amp;status=overdue">С просрочкой <b class="late"><?= $d['lateLeads'] ?></b></a>
<?php if ($d['free']): ?><div class="note"><div class="spread"><b>Без назначения · <?= $d['free'] ?></b><a href="<?= esc($crm) ?>&amp;owner=none">Список →</a></div>
<a href="/?id=<?= esc($d['first']) ?>">Открыть самое раннее обращение →</a></div><?php endif ?>
</section>
<?php if ($sales): ?><section><div class="spread"><h2>Продажи</h2><a href="/?sales=1">Сделки →</a></div>
<?php if (!$sales['stages']): ?><p class="quiet">Сделок пока нет</p><?php endif ?>
<?php foreach (SalesService::STAGES as $key=>$title): if (!isset($sales['stages'][$key])) continue; ?>
<a class="row" href="/?sales=1&amp;stage=<?= $key ?>"><?= esc($title) ?><b><?= $sales['stages'][$key]['count'] ?></b></a>
<?php endforeach ?>
<?php if (isset($d['orders'])): $ledger=$d['orders']; ?>
<div class="note"><small>Оплаты за вычетом возвратов</small><strong class="bill"><?= $money($ledger['net']) ?></strong>
<small>Получено <?= $money($ledger['paid']) ?> · Возвраты <?= $money($ledger['refunded']) ?></small></div>
<a class="row" href="/?orders=1">Заказы · <?= $ledger['orders'] ?><b><?= $money($ledger['booked']) ?></b></a>
<?php endif ?></section><?php endif ?>
<?php if (isset($d['queue'])): ?><section><div class="spread"><h2>Автоматизация</h2><span class="badge"><?= $d['queue']['paused']?'Пауза':'Ручной запуск' ?></span></div>
<a class="row" href="/?automation=1#queue">В очереди <b><?= $d['queue']['count'] ?></b></a>
<a class="row" href="/?automation=1#queue">Попытки исчерпаны <b><?= $d['queue']['dead'] ?></b></a></section><?php endif ?>
</div></div></div>
