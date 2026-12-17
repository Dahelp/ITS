<?php
use ITS\CRM\{OrderService,SalesService};
[$records] = (new SalesService($db,$actor))->list();
$deals = [];
foreach ($records as $r) {
    if ($r['id']) $deals[$r['id']] = $r['name'].' · '.$r['subject'];
}
$deal = (int)($_GET['deal'] ?? array_key_first($deals));
?>
<h1>КП и заказы</h1>
<?php if (!$deals): ?>
<section>Сначала <a href="/?sales=1">создайте сделку</a> по обращению с подтверждённым клиентом.</section>
<?php else: ?>
<form method="get"><input type="hidden" name="orders" value="1">
<label>Сделка<select name="deal"><?= options($deals,$deal) ?></select></label><button>Открыть</button></form>
<?php if (isset($deals[$deal])):
[$quotes,$order] = (new OrderService($db,$actor))->documents($deal);
$q = $quotes[0] ?? null;
$hidden = '<input type="hidden" name="deal" value="'.$deal.'">';
if ($q): ?>
<section>
<?php require __DIR__.'/Quote.php'; ?>
<?php foreach ($quotes as $copy): ?>
<p><a target="_blank" rel="noopener" href="/?orders=1&amp;print=<?= $copy['id'] ?>">Печать · версия <?= $copy['revision'] ?></a>
 · <?= $money($copy['total']) ?> · <?= esc($people[$copy['author']]) ?>
<?= $copy['approved']?' · согласовал '.esc($people[$copy['approver']]):'' ?>
<?= $copy['sent']?' · учебная отправка '.date('d.m.Y H:i',$copy['sent']):'' ?></p>
<?php endforeach ?>
<?php if (!$order && $q['expires']>=date('Y-m-d')): ?>
<form method="post"><?= $hidden ?><input type="hidden" name="quote" value="<?= $q['id'] ?>">
<input type="hidden" name="csrf" value="<?= esc($csrf) ?>">
<?php if (!$q['approved']): ?>
<?php if ($actor===11): ?><button name="action" value="approve">Согласовать КП</button><?php else: ?>Ожидает согласования руководителя<?php endif ?>
<?php else: ?>
<?php if (!$q['sent']): ?><button name="action" value="simulate">Имитировать отправку</button><?php endif ?>
<button name="action" value="order">Оформить заказ</button>
<?php endif ?></form>
<?php elseif (!$order): ?><p class="late">Срок действия истёк</p><?php endif ?>
</section>
<?php endif ?>
<?php if (!$order): ?>
<section><h2><?= $q?'Новая версия КП':'Новое КП' ?></h2>
<p>Для заказа укажите достаточный учебный остаток по каждой позиции. Клиент не получит письмо.</p>
<form method="post"><?= fields('issue',$q['revision'] ?? 0).$hidden ?>
<div id="items">
<?php foreach ($q?json_decode($q['lines'],true):[[]] as $i=>$line): ?>
<div class="bar" style="width:100%;margin-bottom:12px">
<?php foreach (['name'=>'Позиция','qty'=>'Кол-во','price'=>'Цена, ₽','discount'=>'Скидка, %','stock'=>'Остаток'] as $key=>$title):
$value = $line[$key] ?? (['qty'=>1,'discount'=>0][$key] ?? '');
if ($key==='price' && $value!=='') $value = number_format($value/100,2,'.',''); ?>
<label><?= $title ?><input name="items[<?= $i ?>][<?= $key ?>]" size="<?= $key==='name'?24:9 ?>" value="<?= esc($value) ?>" <?= $key==='stock'?'':'required' ?>></label>
<?php endforeach ?><button type="button" aria-label="Удалить позицию">×</button></div>
<?php endforeach ?></div>
<button type="button" id="add">+ Позиция</button>
<label>Действует до<input required type="date" name="expires" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d',strtotime('+14 days')) ?>"></label>
<button>Выпустить версию</button></form></section>
<script nonce="<?= esc($nonce) ?>">
{
const rows=document.querySelector('#items');
let i=rows.children.length;
document.querySelector('#add').onclick=()=>{
    if(rows.children.length>=50) return;
    const row=rows.firstElementChild.cloneNode(true);
    row.querySelectorAll('input').forEach(input=>{
        input.name=input.name.replace(/\[\d+\]/,'['+i+']');
        input.value=input.name.endsWith('[qty]')?'1':input.name.endsWith('[discount]')?'0':'';
    });
    i++;
    rows.append(row);
    row.querySelector('input').focus();
};
rows.onclick=e=>{if(e.target.matches('button') && rows.children.length>1) e.target.parentNode.remove()};
}
</script>
<?php else:
$paid = $order['paid'];
$balance = $order['total']-$paid;
$next = OrderService::NEXT[$order['delivery']] ?? null;
$eventFields = static fn()=>fields('event',$order['version']).$hidden.'<input type="hidden" name="token" value="'.bin2hex(random_bytes(16)).'">';
?>
<section><h2>Заказ №<?= $order['id'] ?> · <?= OrderService::LABELS[$order['delivery']] ?></h2>
<div class="metrics"><div class="metric"><?= !$balance?'Оплачен':($paid?'Частичная оплата':'Не оплачен') ?><strong><?= $money($paid) ?></strong></div>
<div class="metric">Осталось оплатить<strong><?= $money($balance) ?></strong></div></div>
<?php if ($next): ?><form method="post"><?= $eventFields() ?><button name="kind" value="<?= $next ?>">Поставка → <?= OrderService::LABELS[$next] ?></button></form><?php endif ?>
<?php if ($actor===11): ?><form method="post"><?= $eventFields() ?><label>Сумма, ₽<input required name="amount" inputmode="decimal"></label>
<button name="kind" value="payment">Записать оплату</button><button name="kind" value="refund">Записать возврат</button></form><?php endif ?>
<h3>История заказа</h3>
<p><?= date('d.m.Y H:i',$order['created']) ?> · <?= esc($people[$order['author']]) ?> · Создан</p>
<?php foreach ($order['events'] as $event): ?>
<p><?= date('d.m.Y H:i',$event['happened']) ?> · <?= esc($people[$event['actor']]) ?> · <?= OrderService::LABELS[$event['kind']] ?> <?= $event['amount']?$money($event['amount']):'' ?></p>
<?php endforeach ?></section>
<?php endif; else: ?><p>Сделка недоступна</p><?php endif; endif ?>
