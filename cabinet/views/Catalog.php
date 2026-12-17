<?php
use ITS\Catalog\Catalog;
$content = $card['content'];
$can = static fn($name)=>in_array($name,$card['actions'],true);
?>
<h1>Каталог и CMS</h1>
<nav><?php foreach ($card['items'] as $item): ?><a href="/?catalog=1&amp;sku=<?= esc($item) ?>"><?= esc($item) ?></a><?php endforeach ?></nav>
<section><h2><?= esc($sku) ?> · <?= Catalog::STATES[$card['state']] ?> · редакция <?= $card['current_rev'] ?></h2>
<p><?= esc($card['source']) ?> · <?= date('d.m.Y H:i',$card['captured']) ?> МСК · <?= number_format($card['price']/100,2,',',' ') ?> ₽ · <?= $card['stock'] ?> шт.</p>
<nav><a href="/?catalog=1&amp;sku=<?= esc($sku) ?>&amp;preview=1">Предпросмотр</a>
<?php if ($card['state']!=='archived'): ?><a href="/?store=1&amp;sku=<?= esc($sku) ?>">Учебная витрина · редакция <?= $card['live'] ?></a><?php endif ?></nav>
<?php if ($can('save')): ?>
<form method="post"><?= fields('save',$card['version']) ?>
<?php foreach (Catalog::FIELDS as $field=>$label): ?>
<label style="width:100%"><?= $label ?>
<?php if ($field==='image'): ?><select name="image"><?= options(Catalog::IMAGES,$content['image']) ?></select>
<?php elseif ($field==='body'): ?><textarea required name="body" maxlength="4000" rows="4" style="font:inherit;padding:10px;border:1px solid #cbd6da;border-radius:6px"><?= esc($content['body']) ?></textarea>
<?php else: ?><input name="<?= $field ?>" required maxlength="<?= ['title'=>140,'seo'=>120,'description'=>320][$field] ?>" value="<?= esc($content[$field]) ?>"><?php endif ?>
</label><?php endforeach ?><button>Сохранить черновик</button></form>
<?php endif ?></section>
<section><h2>Сравнение сохранённых версий</h2>
<table style="white-space:normal;overflow-wrap:anywhere;table-layout:fixed"><tr><th>Поле</th><th>Витрина · <?= $card['live'] ?></th><th>Редакция · <?= $card['current_rev'] ?></th></tr>
<?php foreach (Catalog::FIELDS as $field=>$label): ?>
<tr><th><?= $label ?></th><?php foreach ([$card['published'],$content] as $row): ?>
<td <?= $content[$field]!==$card['published'][$field]?'class="notice"':'' ?>><?= esc($field==='image'?Catalog::IMAGES[$row[$field]]:$row[$field]) ?></td>
<?php endforeach ?></tr><?php endforeach ?></table>
<?php if ($card['due']): ?><p>Запуск вручную с <?= date('d.m.Y H:i',$card['due']) ?> МСК</p><?php endif ?>
<div class="metrics"><?php foreach ($card['actions'] as $command): if ($command==='save') continue; ?>
<form method="post"><?= fields($command,$card['version']) ?>
<?php if ($command==='schedule'): ?><label>Дата и время, МСК<input required type="datetime-local" name="due"></label><?php endif ?>
<button><?= Catalog::ACTIONS[$command] ?><?= $command==='rollback'?' · '.$card['previous']:'' ?></button></form>
<?php endforeach ?></div></section>
<section><h2>Журнал карточки</h2>
<?php if (!$card['log']): ?>Правок пока нет.<?php endif ?>
<?php foreach ($card['log'] as $entry): ?><p><?= date('d.m.Y H:i:s',$entry['happened']) ?> · <?= esc($people[$entry['actor']]) ?> · <?= Catalog::ACTIONS[$entry['action']] ?> · редакция <?= $entry['revision'] ?></p><?php endforeach ?></section>
