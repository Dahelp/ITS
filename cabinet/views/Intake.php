<?php if (!isset($rows)) { return; } ?>
<!doctype html><html lang="ru"><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="5">
<title>Новые обращения · ITS</title>
<main><h1>Без назначения (<?= count($rows) ?>)</h1>
<?php if (!$rows): ?><p>Новых обращений нет</p><?php endif ?>
<?php foreach ($rows as $row): ?>
<article><h2>№ <?= htmlspecialchars($row['number']) ?></h2>
<p><?= gmdate('d.m.Y H:i',$row['created']) ?> UTC ·
<?= $row['source'] === 'unknown' ? 'Неизвестно' : htmlspecialchars($row['source']) ?></p></article>
<?php endforeach ?></main></html>
