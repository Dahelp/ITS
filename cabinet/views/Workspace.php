<style>
summary{cursor:pointer;color:#066452;font-weight:600;padding:10px 0}
details{margin:12px 0}textarea{font:inherit;border:1px solid #cbd6da;border-radius:6px;padding:9px;min-width:0}
.board{display:flex;gap:12px;overflow-x:auto;padding-bottom:15px}.lane{flex:1;min-width:235px;max-width:330px}
.lane section{padding:14px}.lane a{font-weight:600;text-decoration:none}.lane h2{font-size:15px}
.chip{display:inline-block;background:#e6f4f0;border-radius:5px;padding:4px 9px;color:#085844;font-size:13px}
.blocked{background:#ffefd7;color:#854c10}.done{background:#e5e9ec;color:#405461}
.tabs{gap:6px;border-bottom:1px solid #cedae1}.tabs a{padding:10px 12px;text-decoration:none}
.tabs .chosen{font-weight:650;border-bottom:3px solid #066452}
td.subject{white-space:normal;min-width:215px;max-width:350px}.subject a{font-weight:600;text-decoration:none}
.planner{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(215px,100%),1fr));align-items:end}
.planner input,.planner select{width:100%;min-width:0}.planner label{min-width:0}
.secondary{background:white;color:#066452;border-color:#bbd1cc}
</style>
<h1>Стратегия продвижения</h1>
<?php foreach ($_SESSION['reminders'][$actor] ?? [] as $key=>$at):
if ($at<=time() && isset($all[$key]) && !in_array($all[$key]['state'],['done','cancelled'],true)): ?>
<p class="notice">Напоминание · <a href="<?= $base ?>&task=<?= esc($key) ?>"><?= esc($all[$key]['title']) ?></a></p>
<?php endif; endforeach ?>
<nav class="tabs"><?php foreach ($tabs as $k=>$label): ?><a class="<?= !$workId && $tab===$k?'chosen':'' ?>" href="<?= esc($base.'&view='.$k.($k==='day'?'':'&'.http_build_query($filters))) ?>"><?= esc($label) ?></a><?php endforeach ?></nav>
<?php if ($workId!==''): require __DIR__.'/Review.php';
elseif ($tab==='progress'): require __DIR__.'/Progress.php';
elseif ($tab==='metrics'): require __DIR__.'/Metrics.php';
elseif ($tab==='regular'): require __DIR__.'/Recurrence.php';
elseif ($tab==='plan'): require __DIR__.'/Graph.php';
elseif ($tab==='import'): require __DIR__.'/Import.php';
else:
$taskNames = array_column($all,'title','id');
$initNames = array_column($initiatives,'title','id');
?>
<?php if ($admin): ?>
<details><summary>＋ Новая задача</summary><section><form method="post" class="planner"><?= fields('create') ?>
<label>Инициатива<select name="initiative"><?= options($initNames,$filters['context_id'] ?? '') ?></select></label>
<label>Название<input name="title" maxlength="240" required></label>
<label>Направление<select name="direction"><?= options($directions,'SEO') ?></select></label>
<label>Приоритет<select name="priority"><?= options($priorities,'P2') ?></select></label>
<label>Исполнитель<select name="owner"><?= options([''=>'Не назначен']+$people,12) ?></select></label>
<label>Проверяющий<select name="reviewer"><?= options($people,11) ?></select></label>
<label>Срок, МСК<input name="due" type="datetime-local"></label>
<label>Критерии приёмки<input name="criteria"></label>
<label>Описание<input name="description"></label>
<label>Зависит от<select name="predecessor"><?= options([''=>'Без зависимости']+$taskNames,'') ?></select></label>
<label>Подзадача для<select name="parent"><?= options([''=>'Самостоятельная']+$taskNames,'') ?></select></label>
<label>Начать после<input name="opens" type="datetime-local"></label><label>Окно до<input name="closes" type="datetime-local"></label>
<label>Оценка, ч<input type="number" step="0.5" min="0" name="estimate"></label>
<label><span><input type="checkbox" name="personal" value="1" style="width:auto"> Малая личная задача</span></label>
<button>Создать задачу</button></form></section></details>
<?php endif ?>
<?php if (isset($_GET['preview']) && ($_SESSION['bulk'][0] ?? 0)===$actor && $admin):
[, $hash,$ids,$priority] = $_SESSION['bulk']; ?>
<section><h2>Приоритет → <?= esc($priority) ?></h2>
<?php foreach ($ids as $key): ?><p><?= esc($taskNames[$key] ?? 'Недоступно') ?></p><?php endforeach ?>
<form method="post"><?= fields('bulk') ?><input type="hidden" name="token" value="<?= esc($hash) ?>"><button>Подтвердить</button><a href="<?= $base ?>">Отмена</a></form></section>
<?php endif ?>
<form method="get"><input type="hidden" name="strategy" value="1"><input type="hidden" name="view" value="<?= esc($tab) ?>">
<label>Поиск<input type="search" name="q" placeholder="Название или описание" value="<?= esc($filters['q'] ?? '') ?>"></label>
<label>Статус<select name="display"><?= options([''=>'Все статусы']+$labels,$filters['display'] ?? '') ?></select></label>
<label>Приоритет<select name="priority"><?= options([''=>'Все']+$priorities,$filters['priority'] ?? '') ?></select></label>
<label>Направление<select name="direction"><?= options([''=>'Все']+$directions,$filters['direction'] ?? '') ?></select></label>
<?php if ($admin): ?><label>Исполнитель<select name="owner"><?= options([''=>'Все']+$people,$filters['owner'] ?? '') ?></select></label>
<label>Инициатива<select name="context_id"><?= options([''=>'Все инициативы']+$initNames,$filters['context_id'] ?? '') ?></select></label><?php endif ?>
<button>Найти</button><a href="<?= $base ?>&view=<?= esc($tab) ?>">Сбросить</a></form>
<form method="post"><?= fields('save') ?><button class="secondary">Сохранить фильтр</button>
<a href="<?= $base ?>&view=<?= esc($tab) ?>&saved=1">Мой фильтр</a>
<?php if ($policy->has('export')): ?><a href="<?= esc($url.'&export=1') ?>">Выгрузить JSON</a><?php endif ?></form>
<p>Задач · <?= count($rows) ?> &nbsp; К работе · <?= count(array_filter($rows,fn($t)=>$t['display']==='ready')) ?> &nbsp;
<a class="late" href="<?= esc($url.'&late=1') ?>">Просрочено · <?= count(array_filter($rows,fn($t)=>$t['overdue'])) ?></a></p>
<?php if (!$rows): ?><section>Нет задач по выбранным условиям.</section>
<?php elseif ($tab==='table'): ?>
<section><form method="post"><?= fields('preview') ?>
<table><thead><tr><th></th><th>Задача</th><th>Приоритет</th><th>Статус</th><th>Исполнитель</th><th>Срок, МСК</th></tr></thead><tbody>
<?php foreach ($rows as $t): ?>
<tr><td><?php if ($admin): ?><input type="checkbox" name="ids[]" value="<?= esc($t['id']) ?>" aria-label="<?= esc($t['title']) ?>"><?php endif ?></td>
<td class="subject"><a href="<?= $base ?>&task=<?= esc($t['id']) ?>"><?= esc($t['title']) ?></a><br><small><?= esc($t['initiative']) ?></small></td>
<td><?= esc($t['priority']) ?></td><td><span class="chip <?= esc($t['display']) ?>"><?= esc($labels[$t['display']]) ?></span></td>
<td><?= esc($people[$t['owner']] ?? 'Не назначен') ?></td><td class="<?= $t['overdue']?'late':'' ?>"><?= $t['due']?date('d.m.Y H:i',$t['due']):'Без срока' ?></td></tr>
<?php endforeach ?></tbody></table>
<?php if ($admin): ?><label>Выбранным задачам<select name="priority"><?= options($priorities,'P1') ?></select></label><button class="secondary">Предпросмотр</button><?php endif ?>
</form></section>
<?php else:
$groups = [];
foreach ($rows as $t) {
    $key = $tab==='calendar' ? ($t['due']?date('Y-m-d',$t['due']):'Без срока') : $t['display'];
    $groups[$key][] = $t;
}
if ($tab==='calendar') ksort($groups);
elseif ($tab==='board') $groups = array_replace(array_fill_keys(array_keys($labels),[]),$groups);
else $groups = array_replace(array_intersect_key($labels,$groups),$groups);
?>
<div class="board">
<?php foreach ($groups as $key=>$items): ?>
<div class="lane" data-lane="<?= esc($key) ?>"><h2><?= esc($labels[$key] ?? $key) ?> · <?= count($items) ?></h2>
<?php foreach ($items as $t): ?><section draggable="<?= $t['owner']===$actor?'true':'false' ?>" data-task="<?= esc($t['id']) ?>" data-version="<?= $t['version'] ?>">
<small><?= esc($t['priority'].' · '.$t['direction']) ?></small>
<p><a href="<?= $base ?>&task=<?= esc($t['id']) ?>"><?= esc($t['title']) ?></a></p>
<?= esc($people[$t['owner']] ?? 'Не назначен') ?> · <span class="<?= $t['overdue']?'late':'' ?>"><?= $t['due']?date('d.m H:i',$t['due']):'Без срока' ?></span>
<?php if ($t['reasons']): ?><p><small><?= esc(implode(' · ',$t['reasons'])) ?></small></p><?php endif ?>
</section><?php endforeach ?></div>
<?php endforeach ?></div>
<?php if ($tab==='board'): ?>
<form id="drop-task" method="post" hidden style="display:none"><?= fields('move') ?><input name="move"><input name="note"></form>
<script nonce="<?= esc($nonce) ?>">
let card;
document.querySelectorAll('[draggable=true]').forEach(item=>item.ondragstart=e=>{
 card=item; e.dataTransfer.setData('text/plain',item.dataset.task);
});
document.querySelectorAll('[data-lane]').forEach(col=>{
 col.ondragover=e=>e.preventDefault();
 col.ondrop=e=>{
   e.preventDefault();
   if(!card || e.dataTransfer.getData('text/plain')!==card.dataset.task) return;
   const move={active:'start',review:'submit',blocked:'block'}[col.dataset.lane];
   if(!move){location.href='/?strategy=1&task='+card.dataset.task;return;}
   const form=document.querySelector('#drop-task');
   const note=move==='start'?'':prompt(move==='submit'?'Доказательство или отчёт':'Причина блокировки');
   if(note===null) return;
   form.action='/?strategy=1&view=board&task='+card.dataset.task;
   form.elements.move.value=move;
   form.elements.note.value=note;
   form.elements.version.value=card.dataset.version;
   form.submit();
 };
});
</script>
<?php endif ?>
<?php endif; endif ?>
