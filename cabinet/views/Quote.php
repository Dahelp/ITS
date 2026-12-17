<?php $money = static fn($n)=>number_format($n/100,2,',',' ').' ₽'; ?>
<h2>Коммерческое предложение №<?= $q['id'] ?> · версия <?= $q['revision'] ?></h2>
<p><?= esc($q['customer']) ?> · от <?= date('d.m.Y',$q['created']) ?> · действует до <?= esc($q['expires']) ?> включительно · <?= $q['approved']?'Согласовано':'Без согласования' ?></p>
<table><thead><tr><th>Позиция</th><th>Кол-во</th><th>Цена</th><th>Скидка</th><th>Остаток</th><th>Сумма</th></tr></thead>
<tbody><?php foreach (json_decode($q['lines'],true) as $line): ?>
<tr><td><?= esc($line['name']) ?></td><td><?= $line['qty'] ?></td><td><?= $money($line['price']) ?></td>
<td><?= $line['discount'] ?>%</td><td><?= $line['stock'] ?? 'Неизвестен' ?></td><td><?= $money($line['sum']) ?></td></tr>
<?php endforeach ?></tbody></table>
<h3>Итого <?= $money($q['total']) ?></h3>
