<?php
if (!$admin) return;
$goalId = (int)($_GET['goal'] ?? $goals[0]['id']);
if (!in_array($goalId,array_column($goals,'id'),true)) $goalId = $goals[0]['id'];
[$hash,$plan] = $import->preview(ITS\Strategy\ImportService::registry(),$goalId);
$actions = ['create'=>'Создать','update'=>'Обновить','skip'=>'Без изменений','conflict'=>'Конфликт'];
?>
<h2>Реестр программы ITS</h2>
<form><input type="hidden" name="strategy" value="1"><input type="hidden" name="view" value="import">
<label>Цель для новых инициатив<select name="goal"><?= options(array_column($goals,'title','id'),$goalId) ?></select></label><button>Предпросмотр</button></form>
<p>7 инициатив и 39 задач. Сроки и исполнители остаются пустыми. Для P0 предлагается P1, для раздела 17 — P2. Исходная очередь сохраняется в описании.</p>
<form method="post"><?= fields('apply') ?><input type="hidden" name="goal" value="<?= $goalId ?>"><input type="hidden" name="token" value="<?= esc($hash) ?>">
<button>Применить изменения</button>
<section style="width:100%"><table><tr><th>Источник</th><th>Название</th><th>Действие</th></tr>
<?php foreach ($plan as $key=>[$state,$entry,$local]): ?>
<tr><td><a href="<?= esc($entry['source']) ?>" rel="noreferrer"><?= esc($key) ?></a></td><td><?= esc($entry['title']) ?></td><td><?= $actions[$state] ?>
<?php if ($state==='conflict'): ?><select name="choices[<?= esc($key) ?>]" required><option value="">Выберите</option><option value="local">Сохранить <?= esc($local) ?></option><option value="incoming">Из реестра</option></select><?php endif ?>
</td></tr><?php endforeach ?></table></section></form>
