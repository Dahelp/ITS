<!doctype html>
<html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= match (true) {
    isset($overview)=>'Рабочий стол',
    isset($ws)=>'Стратегия продвижения',
    isset($audit)=>'Перенос витрины',
    isset($engine)=>'Автоматизация',
    isset($insights)=>'SEO и аналитика',
    isset($_GET['catalog'])=>'Каталог и CMS',
    default=>'Обращения'
} ?> · ITS Center</title>
<style>
*{box-sizing:border-box}body{margin:0;color:#142c39;background:#f3f5f7;font:15px/1.5 system-ui}
main,.bar{width:min(1120px,93%);margin:auto}header{background:#102e3d;color:white;padding:16px 0}
.bar,form,.metrics,nav{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.bar{justify-content:space-between}
.bar strong{font-size:20px}.bar b{color:#63dfb2}main{padding:26px 0}h1{font-size:28px;letter-spacing:-.7px}h2{font-size:18px}
a{color:#006452;text-underline-offset:3px}input,select,button{font:inherit;border:1px solid #cbd6da;border-radius:6px;padding:8px 11px;background:white;color:inherit;max-width:100%}
button{color:white;background:#066452;border-color:#066452;cursor:pointer}header select{color:#132d3a}
section,.metric{border:1px solid #dee5e9;background:white;border-radius:10px;padding:18px;margin:12px 0;overflow:auto}
.metric{flex:1;min-width:145px;text-decoration:none}.metric strong{display:block;font-size:28px}form{align-items:end;margin:10px 0}
label{display:grid;gap:5px;font-size:14px}table{border-collapse:collapse;width:100%;text-align:left;white-space:nowrap}
td,th{padding:12px;border-bottom:1px solid #e4ebee}th,small{color:#516675}.late{color:#a03920}
.notice{background:#d9f3ea;padding:12px;border-radius:6px}nav{margin-bottom:20px}
@media(max-width:620px){.metric{margin:0;min-width:42%;padding:12px}.metrics{margin:16px 0}section{padding:12px}label{width:100%}}
</style>
<header><div class="bar"><strong><b>ITS</b> Center</strong>Учебная база
<form method="post"><?= fields('role') ?><select name="actor" aria-label="Сотрудник"><?= options($people,$actor) ?></select><button>Сменить роль</button></form></div></header>
<main><nav><?php if ($dashboardEnabled): ?><a href="/?dashboard=1">Рабочий стол</a><?php endif ?><a href="/">Обращения</a><?php if ($salesEnabled): ?><a href="/?sales=1">Клиенты и сделки</a><?php endif ?><?php if ($ordersEnabled): ?><a href="/?orders=1">КП и заказы</a><?php endif ?><?php if ($catalogEnabled && in_array($actor,[11,12],true)): ?><a href="/?catalog=1">Каталог и CMS</a><?php endif ?><?php if ($insightsEnabled && $actor===11): ?><a href="/?insights=1">SEO и аналитика</a><?php endif ?><?php if ($automationEnabled && $actor===11): ?><a href="/?automation=1">Автоматизация</a><?php endif ?><?php if ($storefrontEnabled && $actor===11): ?><a href="/?storefront=1">Перенос витрины</a><?php endif ?><a href="/?day=1">Мой день (<?= count($day) ?>)</a><?php if ($strategyEnabled): ?><a href="/?strategy=1">Стратегия продвижения</a><?php endif ?></nav>
<?php if ($flash): ?><p role="status" class="notice"><?= esc($flash) ?></p><?php endif ?>
<?php if (isset($overview)): require __DIR__.'/Dashboard.php';
elseif (isset($ws)): require __DIR__.'/Workspace.php';
elseif (isset($audit)): require __DIR__.'/Storefront.php';
elseif (isset($engine)): require __DIR__.'/Automation.php';
elseif (isset($insights)): require __DIR__.'/Insights.php';
elseif (isset($card) && isset($_GET['catalog'])): require __DIR__.'/Catalog.php';
elseif ($ordersEnabled && isset($_GET['orders'])): require __DIR__.'/Orders.php';
elseif ($salesEnabled && isset($_GET['sales'])): require __DIR__.'/Sales.php';
elseif ($id !== ''): require __DIR__.'/Qualification.php';
elseif (isset($_GET['day'])): ?>
<h1>Мой день</h1>
<?php if (!$day): ?><section>Открытых задач нет</section><?php endif ?>
<?php foreach ($day as $t): ?><section><a href="<?= $t['kind']==='initiative' ? '/?strategy=1&amp;task='.esc($t['id']) : '/?id='.esc($t['context_id']) ?>"><?= esc($t['title']) ?></a>
<?php if ($t['overdue'] && in_array($t['due'],$reminders[$t['id']] ?? [],true)): ?><b class="late">Напоминание о сроке · </b><?php endif ?>
<span class="<?= $t['overdue']?'late':'' ?>"><?= $t['overdue']?'Просрочено · ':'' ?><?= $t['due'] ? date('d.m.Y H:i',$t['due']).' МСК' : 'Без срока' ?></span></section><?php endforeach ?>
<?php else: ?>
<div class="bar" style="width:100%"><h1>Обращения</h1>
<?php if ($actor === 11): ?>
<form method="post"><?= fields('sample') ?><input type="hidden" name="intent" value="<?= bin2hex(random_bytes(32)) ?>">
<a href="?<?= esc(http_build_query($filter+['export'=>1])) ?>">Выгрузить JSON</a>
<button>+ Тестовая заявка</button></form>
<?php endif ?></div>
<form method="get">
<label>С даты<input name="from" type="date" required value="<?= esc($filter['from']) ?>"></label>
<label>До даты, не включая<input name="to" type="date" required value="<?= esc($filter['to']) ?>"></label>
<label>Ответственный<select name="owner"><?= options([''=>'Все','none'=>'Без назначения',12=>'Анна',13=>'Михаил'],$filter['owner'] ?? '') ?></select></label>
<label>Источник<select name="source"><?= options([''=>'Все']+$sources,$filter['source'] ?? '') ?></select></label>
<button>Применить</button><a href="/">Сбросить</a></form>
<?php if ($code !== 200): ?><p>Проверьте период и доступ.</p><?php else: ?>
<small>Московское время · Снимок на <?= date('d.m.Y H:i:s',$report['asOf']) ?></small>
<div class="metrics">
<?php foreach ($states+['overdue'=>'С просрочкой'] as $state=>$label): ?>
<button class="metric <?= $state==='overdue'?'late':'' ?>" style="background:white;color:<?= $state==='overdue'?'#a03920':'#006452' ?>" data-state="<?= $state ?>"><?= esc($label) ?><strong><?= $report['countsByStatus'][$state] ?? $report['overdueLeadCount'] ?></strong></button>
<?php endforeach ?></div>
<section><button data-state="">Все обращения (<?= count($report['rows']) ?>)</button> <span id="selection" role="status"></span>
<table><thead><tr><th>Номер</th><th>Создано</th><th>Статус</th><th>Менеджер</th><th>Источник</th><th>Задачи</th></tr></thead><tbody>
<?php foreach ($report['rows'] as $row): ?>
<tr data-status="<?= esc($row['status']) ?>" data-late="<?= (int)$row['overdue'] ?>"><td><a href="?<?= esc(http_build_query(['id'=>$row['number']]+$filter)) ?>">№ <?= esc($row['number']) ?></a></td><td><?= date('d.m.Y H:i',$row['created']) ?></td>
<td><?= esc($states[$row['status']]) ?></td><td><?= esc($people[$row['owner']] ?? 'Не назначен') ?></td><td><?= esc($sources[$row['source']] ?? $row['source']) ?></td><td class="late"><?= $row['overdue']?'Просрочено':'' ?></td></tr>
<?php endforeach ?></tbody></table>
<?php if (!$report['rows']): ?><p>За этот период обращений нет.</p><?php endif ?></section>
<script nonce="<?= esc($nonce) ?>">
document.querySelectorAll('button[data-state]').forEach(button=>button.onclick=()=>{
 const state=button.dataset.state;
 let count=0;
 document.querySelectorAll('tr[data-status]').forEach(row=>{
   row.hidden=state==='overdue'?row.dataset.late!=='1':!!state&&row.dataset.status!==state;
   if(!row.hidden) count++;
 });
 document.querySelector('#selection').textContent='Показано '+count;
});
const selected = new URLSearchParams(location.search).get('status');
if(selected) Array.from(document.querySelectorAll('button[data-state]')).find(b=>b.dataset.state===selected)?.click();
</script>
<?php endif; endif ?></main></html>
