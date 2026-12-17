<?php if (!$admin) return; ?>
<h2>Цели</h2>
<?php foreach ($goals as $goal): ?>
<section><strong><?= esc($goal['title']) ?></strong>
<p><?= esc($goal['baseline'] ?? 'Нет исходных данных') ?> → <?= esc($goal['target'].' '.$goal['unit']) ?></p>
<small><?= date('d.m.Y',$goal['starts']) ?> – <?= date('d.m.Y',$goal['ends']) ?> · <?= esc($goal['source'].' · '.$goal['method']) ?></small></section>
<?php endforeach ?>
<details><summary>Добавить цель</summary>
<form method="post"><?= fields('goal') ?>
<label>Цель<input name="title" required></label><label>С<input type="date" name="starts" required></label><label>До<input type="date" name="ends" required></label>
<label>Исходное значение<input type="number" step="any" name="baseline"></label>
<label>Целевое значение<input type="number" step="any" name="target" required></label>
<label>Единица<input name="unit" required></label><label>Источник<input name="source" required></label>
<label>Метод расчёта<input name="method" required></label><button>Добавить цель</button></form></details>
<h2>Инициативы</h2>
<?php foreach ($initiatives as $i): ?>
<section><a href="<?= $base ?>&context_id=<?= esc($i['id']) ?>"><strong><?= esc($i['title']) ?></strong></a>
<p><?= esc($i['hypothesis']) ?> · <?= esc($i['effect']) ?></p>
<small><?= esc(implode(' · ',$db->query('SELECT title FROM goals JOIN objectives ON goals.id=goal WHERE initiative=? AND team=1',[$i['id']])->fetchAll(PDO::FETCH_COLUMN))) ?></small></section>
<?php endforeach ?>
<details><summary>Добавить инициативу</summary>
<form method="post"><?= fields('initiative') ?>
<label>Название<input name="title" required></label>
<label>Цели<select multiple required name="goals[]"><?= options(array_column($goals,'title','id'),null) ?></select></label>
<label>Гипотеза<input name="hypothesis" required></label><label>Ожидаемый эффект<input name="effect" required></label>
<label>Трудозатраты<input name="effort"></label><label>Риски<input name="risk"></label>
<button>Добавить инициативу</button></form></details>
