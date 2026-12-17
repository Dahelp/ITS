<?php if (!$work) { echo '<section>Задача недоступна.</section>'; return; }
$t = $work;
$version = $t['version'];
$state = $t['state'];
$me = $actor===$t['owner'];
$open = !in_array($state,['cancelled','done'],true);
$deps = $db->query('SELECT predecessor FROM edges WHERE dependent=?',[$workId])->fetchAll(PDO::FETCH_COLUMN);
?>
<a href="<?= $base ?>">← Все задачи</a>
<h2><?= esc($t['title']) ?></h2>
<span class="chip <?= esc($t['display']) ?>"><?= esc($labels[$t['display']]) ?></span>
<?= esc($t['priority'].' · '.$t['direction'].' · '.$t['initiative']) ?>
<section><strong><?= esc($people[$t['owner']] ?? 'Не назначен') ?></strong> · Проверяет <?= esc($people[$t['reviewer']] ?? 'не назначено') ?> ·
<span class="<?= $t['overdue']?'late':'' ?>"><?= $t['due']?date('d.m.Y H:i',$t['due']).' МСК':'Без срока' ?></span>
<p><?= esc($t['description']) ?></p><p>Критерии · <?= esc($t['criteria'] ?: 'Не заданы') ?></p>
<?php if ($t['reasons']): ?><p class="late"><?= esc(implode(' · ',$t['reasons'])) ?></p><?php endif ?>
<?php foreach ($deps as $dep): ?><form method="post"><?= fields('unlink',$version) ?>Зависит от · <?= esc($all[$dep]['title'] ?? 'Ограниченный доступ') ?>
<?php if ($admin && $open): ?><button class="secondary" name="predecessor" value="<?= esc($dep) ?>">Снять связь</button><?php endif ?></form><?php endforeach ?>
<?php if ($me && $open && $state!=='review'): ?>
<form method="post"><?= fields('move',$version) ?>
<?php if ($state==='active'): ?><label>Доказательство или отчёт<textarea name="note" required></textarea></label><button name="move" value="submit">На проверку</button>
<?php elseif (!$t['reasons']): ?><button name="move" value="start">Начать работу</button><?php endif ?></form>
<?php if ($state!=='blocked'): ?><details><summary>Заблокировать</summary><form method="post"><?= fields('move',$version) ?><input name="note" placeholder="Причина" required><button name="move" value="block">Заблокировать</button></form></details><?php endif ?>
<?php endif ?>
<?php if ($admin && $open && $state!=='review'): ?>
<details><summary>Изменить назначение и срок</summary><form method="post" class="planner"><?= fields('edit',$version) ?>
<label>Название<input name="title" required maxlength="240" value="<?= esc($t['title']) ?>"></label>
<label>Исполнитель<select name="owner"><?= options($people,$t['owner']) ?></select></label>
<label>Проверяющий<select name="reviewer"><?= options($people,$t['reviewer']) ?></select></label>
<label>Срок<input type="datetime-local" name="due" value="<?= $t['due']?date('Y-m-d\TH:i',$t['due']):'' ?>"></label>
<label>Критерии<input name="criteria" required value="<?= esc($t['criteria']) ?>"></label><button>Сохранить</button></form></details>
<details><summary>Добавить зависимость</summary><form method="post"><?= fields('edge',$version) ?>
<select name="predecessor" required><?= options(array_diff_key(array_column($all,'title','id'),array_flip([...$deps,$workId])),null) ?></select><button>Связать</button></form></details>
<?php endif ?>
<?php if ($admin && $state!=='cancelled'): ?><details><summary><?= $open?'Отменить задачу':'Открыть повторно' ?></summary>
<form method="post"><?= fields('move',$version) ?><input name="note" placeholder="Причина" required><button name="move" value="<?= $open?'cancel':'reopen' ?>">Подтвердить</button></form></details><?php endif ?>
</section>
<section><h2>Результаты и проверка</h2>
<?php foreach ($db->query('SELECT * FROM reviews WHERE task=? ORDER BY id DESC',[$workId]) as $r): ?>
<p><?= esc($people[$r['author']]) ?> · <?= date('d.m.Y H:i',$r['submitted']) ?> · <?= esc($r['evidence']) ?></p>
<?php if ($r['decision']!=='pending'): ?><p><strong><?= esc($people[$r['reviewer']]) ?> · <?= date('d.m.Y H:i',$r['decided']) ?> · <?= $r['self_check']?'Самопроверка · ':'' ?><?= esc(['accepted'=>'Принято','returned'=>'На доработку','cancelled'=>'Отменено'][$r['decision']]) ?></strong> · <?= esc($r['conclusion']) ?></p><?php endif; endforeach ?>
<?php if ($state==='review' && $t['reviewer']===$actor): ?><form method="post"><?= fields('move',$version) ?>
<label>Вывод<input name="note" required></label>
<?php if ($me): ?><label>Самопроверка<input type="checkbox" name="self" required></label><?php endif ?>
<button name="move" value="accept">Принять</button><button name="move" value="return" class="secondary">На доработку</button></form><?php endif ?></section>
<section><h2>Материалы и обсуждение</h2>
<?php foreach ($ws->materials($workId) as $material): ?><details><summary><?= esc($material['title']) ?></summary><?= esc($material['body']) ?></details><?php endforeach ?>
<?php foreach ($db->query('SELECT * FROM materials WHERE task_id=? ORDER BY created',[$workId]) as $m): ?><p><?= esc($people[$m['actor']]) ?> · <?php if ($m['kind']==='file'): ?><a href="<?= $base ?>&task=<?= esc($workId) ?>&download=<?= esc($m['id']) ?>">Скачать текстовый файл</a>
<?php else: ?><?= $m['kind']==='check'?'☐ ':'' ?><?= esc($m['body']) ?><?php endif ?></p><?php endforeach ?>
<?php if ($me && $open): ?>
<form method="post"><?= fields('reminder') ?><label>Напомнить в кабинете<input type="datetime-local" name="when" required></label><button>Напомнить</button></form>
<?php endif ?>
<?php if ($admin || $me): ?>
<form method="post" enctype="multipart/form-data"><?= fields('upload') ?><label>Текстовый файл до 1 МБ<input type="file" name="attachment" required accept="text/plain"></label><button>Прикрепить</button></form><form method="post"><?= fields('material') ?><select name="kind"><?= options(['comment'=>'Комментарий','check'=>'Пункт проверки'],'comment') ?></select><input name="body" required><button>Добавить</button></form><?php endif ?></section>
<details><summary>История изменений</summary><?php foreach ($db->query('SELECT * FROM work_log WHERE task=? ORDER BY id DESC',[$workId]) as $e): ?><p><?= date('d.m.Y H:i',$e['happened']) ?> · <?= esc($people[$e['actor']].' · '.$e['change']) ?></p><?php endforeach ?></details>
