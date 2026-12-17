<!doctype html><html lang="ru"><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($product['seo']) ?></title><meta name="description" content="<?= esc($product['description']) ?>">
<style>body{font:17px/1.6 system-ui;max-width:820px;margin:5vh auto;padding:16px;color:#142c39}a{color:#06594b}svg{width:100%;background:#eff5f5;border-radius:16px;height:280px}p,h1{overflow-wrap:anywhere}</style>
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
<?php try { $catalog->editor($sku); ?><a href="/?catalog=1&amp;sku=<?= esc($sku) ?>">Править карточку</a><?php } catch (DomainException) {} ?>
</html>
