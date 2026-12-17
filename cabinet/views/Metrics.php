<?php
$goalId = (int)($_GET['goal'] ?? $goals[0]['id']);
$goal = array_column($goals,null,'id')[$goalId] ?? $goals[0];
$goalId = $goal['id'];
$history = (new ITS\Strategy\MetricsService($policy))->history($goalId);
$current = $history[$_GET['week'] ?? ''] ?? null;
$maxValue = max([1,...array_map('abs',array_map('floatval',array_column($history,'value')))]);
?>
<h2>Недельный отчёт</h2>
<form><input type="hidden" name="strategy" value="1"><input type="hidden" name="view" value="metrics">
<label>Цель<select name="goal"><?= options(array_column($goals,'title','id'),$goalId) ?></select></label><button>Открыть</button></form>
<p>Неделя начинается в понедельник · МСК · <?= esc($goal['unit']) ?> · Исходное значение <?= esc($goal['baseline'] ?? 'не задано') ?> · Цель <?= esc($goal['target']) ?></p>
<section><h2><?= $current?'Исправить запись':'Добавить неделю' ?></h2>
<form method="post" class="planner"><?= fields('measure',$current['revision'] ?? 0) ?><input type="hidden" name="goal" value="<?= $goalId ?>">
<label>Дата недели<input type="date" name="week" required <?= $current?'readonly':'' ?> value="<?= esc($current['week'] ?? date('Y-m-d',strtotime('last monday -7 days'))) ?>"></label>
<label>Значение за неделю<input name="value" type="number" step="any" value="<?= esc($current['value'] ?? '') ?>" placeholder="Нет данных"></label>
<label>Источник<input name="source" required value="<?= esc($current['source'] ?? $goal['source']) ?>"></label>
<label>Метод<input name="method" required value="<?= esc($current['method'] ?? $goal['method']) ?>"></label>
<label>Фильтры<input name="filters" value="<?= esc($current['filters'] ?? '') ?>"></label>
<label>Причина пропуска или правки<input name="note" <?= $current?'required':'' ?>></label>
<label><span><input style="width:auto" type="checkbox" name="complete" value="1" <?= ($current['complete'] ?? true)?'checked':'' ?>> Полная неделя</span></label>
<button>Сохранить</button></form></section>
<?php if (!$history): ?><section>Недельных наблюдений пока нет.</section><?php endif ?>
<?php foreach ($history as $week=>$row): ?><section>
<strong><?= esc($week) ?></strong> · <?= esc($row['value'] ?? 'Нет данных') ?> <?= esc($row['unit']) ?> · <?= $row['complete']?'Полная неделя':'Неполные данные' ?>
<?php if ($row['changed']): ?><span class="chip blocked">Изменились условия измерения</span><?php endif ?>
<?php if ($row['complete']): ?><div style="background:#edf1f3;margin:10px 0"><div style="background:#08775e;height:10px;width:<?= 100*abs($row['value'])/$maxValue ?>%"></div></div><?php endif ?>
<p>Изменение от исходного значения · <?= esc($row['delta'] ?? 'Нет сопоставимых данных') ?></p>
<small><?= esc(implode(' · ',[$row['source'],$row['method'],$row['filters'] ?: 'Без фильтров','Вручную',date('d.m.Y H:i',$row['received']),$people[$row['author']],$row['note']])) ?></small>
<a href="<?= $base ?>&view=metrics&goal=<?= $goalId ?>&week=<?= esc($week) ?>">Исправить</a>
<?php foreach ($row['older'] as $old): ?><p>Версия <?= $old['revision'] ?> · <?= esc($old['value'] ?? 'Нет данных') ?> · <?= esc($old['source'].' · '.$old['method'].' · '.$old['filters'].' · '.$old['note']) ?> · <?= date('d.m.Y H:i',$old['received']) ?></p><?php endforeach ?>
</section><?php endforeach ?>
