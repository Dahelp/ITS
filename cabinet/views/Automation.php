<?php
use ITS\Automation\Automation;

$labels = ['pending'=>'В очереди','queued'=>'Поставлено в очередь','claimed'=>'Начата попытка','leased'=>'В обработке',
    'retry'=>'Ожидает повтора','dead'=>'Попытки исчерпаны','replay'=>'Возвращено вручную','simulation'=>'Учебный сбой',
    'timeout'=>'Истекло время обработки','failed'=>'Ошибка выполнения','denied'=>'Проверьте права ответственного','limit'=>'Часовой лимит',
    'done'=>'Выполнено','skipped'=>'Условия изменились','pause'=>'Остановка','resume'=>'Возобновление'];
$paused = $panel['paused'];
$link = static fn($id)=>'<a href="/?id='.rawurlencode($id).'">№'.esc($id).'</a>';
?>
<h1>Автоматизация</h1>
<div class="metrics">
<div class="metric">Обработка<strong><?= $paused?'Пауза':'Вручную' ?></strong></div>
<div class="metric">За последний час<strong><?= $panel['used'] ?> из <?= Automation::LIMIT ?></strong></div>
<div class="metric">В очереди и на повторе<strong><?= count($panel['jobs']) ?></strong></div>
</div>
<form method="post"><?= fields($paused?'resume':'pause') ?><button><?= $paused?'Возобновить':'Остановить обработку' ?></button>
<a href="/?automation=1">Обновить</a><a href="#queue">Очередь</a><a href="#history">Журнал</a></form>
<p>Владелец правил · Руководитель. Подтверждение добавляет команды в очередь. Каждую команду нужно выполнить отдельно. Внешних отправок нет.</p>
<h2>Предпросмотр · до пяти действий на правило</h2>
<?php foreach (Automation::RULES as $rule=>$title): $preview=$previews[$rule]; ?>
<section><h2><?= $title ?> · версия 1</h2>
<p><?= $rule==='assign'?'Новые обращения без ответственного и открытых задач. Поиск → Анна, остальные → Михаил. Срок контакта — час от создания обращения.':'Напомнить ответственному в разделе «Мой день» один раз для каждого пропущенного срока задачи.' ?></p>
<?php if (!$preview['rows']): ?>Нет подходящих записей.
<?php else: ?><table><tr><th>Обращение</th><th>Ответственный</th><th>Срок, МСК</th><th>Действие</th></tr>
<?php foreach ($preview['rows'] as $r): ?><tr><td><?= $link($r['lead']) ?></td><td><?= esc($people[$r['manager']]) ?></td>
<td class="<?= $r['due']<time()?'late':'' ?>"><?= date('d.m.Y H:i',$r['due']) ?></td>
<td><?= $rule==='assign'?'Назначить и создать задачу':'Напомнить · '.esc($r['title']).' · '.esc(substr($r['target'],0,8)) ?></td></tr><?php endforeach ?></table>
<?php if (!$paused): ?><form method="post"><?= fields('enqueue') ?><input type="hidden" name="rule" value="<?= $rule ?>">
<input type="hidden" name="hash" value="<?= $preview['hash'] ?>"><button name="size" value="1">В очередь · первое действие</button>
<?php if (count($preview['rows'])>1): ?><button name="size" value="5">В очередь · все <?= count($preview['rows']) ?></button><?php endif ?></form><?php endif ?>
<?php endif ?></section><?php endforeach ?>
<section id="queue"><h2>Очередь</h2>
<?php if (!$panel['jobs']): ?>Нет ожидающих команд.<?php else: ?>
<p>После ошибки повтор доступен через 2, 4, 8 и 16 секунд. После пятой ошибки проверьте причину и верните команду вручную. Имитация сбоя отменяет изменения CRM и расходует попытку.</p>
<?php foreach ($panel['jobs'] as $j): ?>
<hr><b><?= Automation::RULES[$j['rule']] ?> · <?= $link($j['lead']) ?> · <?= esc($people[$j['manager']]) ?></b>
<p><?= $labels[$j['state']] ?> · попыток <?= $j['attempts'] ?> из 5
<?php if ($j['state']!=='dead' && $j['available']>time()): ?> · доступно с <?= date('H:i:s',$j['available']) ?> МСК<?php endif ?></p>
<small><?= esc($j['event_id']) ?></small>
<?php if (!$paused): ?><form method="post"><input type="hidden" name="csrf" value="<?= esc($csrf) ?>"><input type="hidden" name="event" value="<?= esc($j['event_id']) ?>">
<?php if ($j['state']==='dead'): ?><button name="action" value="replay">Вернуть в очередь</button>
<?php elseif ($j['available']<=time() && $panel['used']<Automation::LIMIT): ?><button name="action" value="step">Выполнить</button><button name="action" value="simulate">Имитировать сбой</button>
<?php else: ?><a href="/?automation=1#queue">Обновить доступность</a><?php endif ?></form><?php endif ?>
<?php endforeach; endif ?></section>
<section id="history"><h2>Журнал · последние 100 записей</h2>
<table><tr><th>Время, МСК</th><th>Кто</th><th>Правило и обращение</th><th>Результат</th><th>Код запуска</th></tr>
<?php foreach ($panel['log'] as $entry): ?><tr><td><?= date('d.m H:i:s',$entry['happened']) ?></td><td><?= esc($people[$entry['actor']]) ?></td>
<td><?= $entry['rule']?Automation::RULES[$entry['rule']].' v'.$entry['revision'].' · '.$link($entry['lead']):'Все правила' ?></td>
<td><?= esc($labels[$entry['outcome']]) ?></td><td><small><?= esc($entry['event_id']) ?></small></td></tr><?php endforeach ?></table></section>
