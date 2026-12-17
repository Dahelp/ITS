<?php
use ITS\Insights\Insights;

$mode = $_GET['mode'] ?? 'local';
$rule = $_GET['rule'] ?? 'allow';
$sku = $_GET['sku'] ?? ($pages[0]['sku'] ?? '');
$xmlLink = '/?'.http_build_query(['insights'=>1,'xml'=>1,'mode'=>$mode,'sku'=>$sku,'rule'=>$rule]);
$included = count(array_filter(array_column($pages,'eligible')));
$sum = static fn($key)=>array_sum(array_column($channels,$key));
$money = static fn($n)=>number_format($n/100,2,',',' ').' ₽';
?>
<h1>SEO и аналитика</h1>
<p>Данные учебной сессии за всё время · расчёт <?= date('d.m.Y H:i:s') ?> МСК</p>
<nav><a href="#urls">Реестр URL</a><a href="#events">События заявок</a><a href="#orders">Заказы и оплаты</a></nav>
<div class="metrics">
<div class="metric">В sitemap<strong><?= $included ?> из <?= count($pages) ?></strong></div>
<div class="metric">Заявки с событием<strong><?= $sum('confirmed') ?></strong></div>
<div class="metric">Без события<strong><?= $sum('missing') ?></strong></div>
<?php if ($ledger): ?><div class="metric">Оплаты за вычетом возвратов<strong><?= $money($ledger['net']) ?></strong></div><?php endif ?>
</div>
<section id="urls"><h2>Реестр URL · <?= $mode==='local'?'Закрытый стенд':'Модель открытой витрины' ?></h2>
<p>Статусы рассчитаны по опубликованным версиям CMS без обхода сайта. Яндекс Вебмастер и Google Search Console не подключены. Фактическая индексация неизвестна.</p>
<form method="get"><input type="hidden" name="insights" value="1">
<label>Режим<select name="mode"><?= options(['local'=>'Закрытый стенд','public'=>'Модель открытой витрины'],$mode) ?></select></label>
<label>Товар для проверки<select name="sku"><?php foreach ($pages as $p): ?><?= options([$p['sku']=>$p['sku']],$sku) ?><?php endforeach ?></select></label>
<label>Правило в модели<select name="rule"><?= options(Insights::RULES,$rule) ?></select></label>
<button>Рассчитать</button><a href="<?= esc($xmlLink) ?>" target="_blank" rel="noopener">Открыть XML</a></form>
<p class="notice"><?= $mode==='local'?'Все страницы стенда закрыты через X-Robots-Tag: noindex. Выберите модель, чтобы проверить исключения.':'Условные адреса catalog.invalid используются только для расчёта. Настройки стенда не изменены.' ?></p>
<table><thead><tr><th>Товар и SEO-заголовок</th><th>HTTP</th><th>Обход</th><th>Индексация</th><th>В карте</th><th>Остаток</th></tr></thead>
<tbody><?php foreach ($pages as $p): ?>
<tr><td style="white-space:normal;overflow-wrap:anywhere"><a href="/?catalog=1&amp;sku=<?= esc($p['sku']) ?>"><?= esc($p['sku']) ?></a> · <?= esc($p['title']) ?><br>
<small>Редакция <?= $p['revision'] ?> · <?= esc($p['lastmod']) ?></small></td>
<td><?= $p['http'] ?></td><td><?= $p['blocked']?'Запрещён':'Разрешён' ?></td>
<td><?= $p['noindex']?'noindex':($p['http']===200?'Без noindex':'—') ?></td>
<td><b><?= $p['eligible']?'Да':'Нет' ?></b></td><td><?= $p['stock'] ?> шт.</td></tr>
<tr><td colspan="6"><small>URL · <?= esc($p['url']) ?> &nbsp; Canonical по модели · <?= $p['http']===200?esc($p['canonical']):'—' ?></small></td></tr>
<?php endforeach ?></tbody></table>
<small>Запрет обхода не заменяет noindex. При запрете робот может не прочитать директиву на странице.</small></section>
<section id="events"><h2>Сверка заявок · CRM и журнал событий</h2>
<?php if ($checkoutEnabled): ?><p>Добавлений в учебную корзину (VKORZINU) · <?= count($_SESSION['basket']['events'] ?? []) ?>. События остаются в этой сессии.</p><?php endif ?>
<p>Заявка учитывается один раз при наличии серверного события lead.created. Начальные учебные записи загружены без событий.</p>
<table><thead><tr><th>Источник</th><th>В CRM</th><th>Подтверждено</th><th>Без события</th><th>Лишние события</th></tr></thead>
<tbody><?php foreach ($channels as $ch): ?><tr><td><?= esc($sources[$ch['channel']] ?? 'Другие') ?></td>
<td><?= $ch['total'] ?></td><td><?= $ch['confirmed'] ?></td><td><?= $ch['missing'] ?></td><td><?= $ch['duplicates'] ?></td></tr><?php endforeach ?></tbody></table>
<p><a href="/">Перейти к обращениям</a> · Яндекс Метрика не подключена. Данных о посещениях нет.</p></section>
<section id="orders"><h2>Заказы и оплаты</h2>
<?php if ($ledger): ?><p>Заказов · <?= $ledger['orders'] ?> на <?= $money($ledger['booked']) ?></p>
<div class="metrics"><?php foreach (['paid'=>'Получено','refunded'=>'Возвращено','net'=>'Итого после возвратов'] as $k=>$label): ?>
<div class="metric"><?= $label ?><strong><?= $money($ledger[$k]) ?></strong></div><?php endforeach ?></div>
<a href="/?orders=1">Проверить журнал заказов</a>
<?php else: ?>Раздел заказов отключён.<?php endif ?></section>
