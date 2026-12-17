<?php
use ITS\Storefront\Checkout;
$path = Checkout::path($sku);
?>
<!doctype html><html lang="ru"><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($product['seo']) ?></title><meta name="description" content="<?= esc($product['description']) ?>">
<?php if (!isset($card)): ?><link rel="canonical" href="http://<?= esc($_SERVER['HTTP_HOST'].$path) ?>"><?php endif ?>
<style>form{display:flex;flex-wrap:wrap;gap:14px;align-items:center}input,button{font:inherit;padding:7px;border:1px solid #b8c9ca;border-radius:6px;max-width:100%}input[type=number]{width:5em}button{background:#006452;color:white;cursor:pointer}section{border-block:1px solid #dce4e4;padding:12px 0 24px;margin:24px 0}p[role=status]{background:#e1f6ed;padding:10px;overflow-wrap:anywhere}body{font:17px/1.6 system-ui;max-width:820px;margin:5vh auto;padding:16px;color:#142c39}a{color:#06594b}svg{width:100%;background:#eff5f5;border-radius:16px;height:280px}p,h1{overflow-wrap:anywhere}</style>
<p><?= isset($card)?'Предпросмотр · редакция '.$card['current_rev']:'Учебная витрина · редакция '.$product['live'] ?> · <?= esc($sku) ?></p>
<svg viewBox="0 0 480 240" role="img" aria-label="<?= esc(ITS\Catalog\Catalog::IMAGES[$product['image']]) ?>">
<?php if ($product['image']!=='filter'): ?>
<g transform="rotate(-24 240 120)" fill="none"><ellipse cx="240" cy="120" rx="150" ry="60" stroke="#183849" stroke-width="25"/>
<ellipse cx="240" cy="120" rx="150" ry="60" stroke="#59828a" stroke-width="6" stroke-dasharray="4 5"/></g>
<?php endif; if ($product['image']!=='belt'): ?>
<g transform="translate(<?= $product['image']==='pair'?142:240 ?> 48)">
<rect x="-65" width="130" height="156" rx="21" fill="#006452"/><path d="M-65 60h130v56H-65Z" fill="#dfebe7"/>
<ellipse rx="65" ry="22" fill="#b3c7cb"/><ellipse rx="22" ry="9" fill="#142c39"/>
<text y="98" text-anchor="middle" font-size="29" font-weight="bold" fill="#142c39">ITS</text></g>
<?php endif ?></svg>
<h1><?= esc($product['title']) ?></h1><p><?= nl2br(esc($product['body'])) ?></p>
<h2><?= number_format($product['price']/100,2,',',' ') ?> ₽ · <?= $product['stock'] ?> шт.</h2>
<?php if (!isset($card) && $checkoutEnabled && isset(Checkout::IDS[$sku])): ?>
<section>
<?php if (isset($receipt)): ?>
<p role="status"><?php if (isset($receipt['number'])): ?>
<?= $receipt['repeat']?'Заявка уже принята':'Заявка принята' ?> · № <?= esc($receipt['number']) ?>
<?php if ($actor===11): ?> · <a href="/?id=<?= esc($receipt['number']) ?>">Открыть в CRM</a><?php endif ?>
<?php else: ?><?= $receipt['repeat']?'Товар уже добавлен':'Добавлено в учебную корзину' ?><?php endif ?></p>
<?php endif ?>
<p>В учебной корзине · <?= (int)($_SESSION['basket']['items'][$sku] ?? 0) ?> шт. этого товара</p>
<?php if ($product['stock']>0): ?>
<form method="post" action="<?= esc($path) ?>" data-goal="VKORZINU">
<input type="hidden" name="csrf" value="<?= esc($csrf) ?>">
<?php foreach ($checkout->fields($product,'cart') as $key=>$value): ?>
<input type="hidden" name="<?= $key ?>" value="<?= esc($value) ?>">
<?php endforeach ?>
<label>Количество <input type="number" name="quantity" min="1" max="<?= $product['stock'] ?>" value="1" required></label>
<button>В корзину</button></form>
<h2>Заявка в один клик</h2>
<p>Проверка CRM без звонков, оплаты и резервирования товара.</p>
<form method="post" action="<?= esc($path) ?>" data-lead-form>
<input type="hidden" name="csrf" value="<?= esc($csrf) ?>">
<?php foreach ($checkout->fields($product,'oneclick') as $key=>$value): ?>
<input type="hidden" name="<?= $key ?>" value="<?= esc($value) ?>">
<?php endforeach ?>
<input type="hidden" name="oneclick" value="1">
<label>Количество <input type="number" name="quantity" min="1" max="<?= $product['stock'] ?>" value="1" required></label>
<label>Учебный телефон <input name="tell_modal" value="<?= Checkout::PHONE ?>" readonly></label>
<label><input type="checkbox" name="consent" value="1" required> Использовать учебные данные для проверки</label>
<button>Создать тестовую заявку</button></form>
<?php else: ?>Нет в наличии<?php endif ?>
</section>
<?php endif ?>
<?php try { $catalog->editor($sku); ?><a href="/?catalog=1&amp;sku=<?= esc($sku) ?>">Править карточку</a><?php } catch (DomainException) {} ?>
</html>
