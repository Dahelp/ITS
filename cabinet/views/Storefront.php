<h1>Перенос витрины</h1>
<p class="notice">Трафик не переключён. Проверка читает локальные шаблоны и учебные данные. Реальные URL и доставка заявок ещё не проверены.</p>
<nav><a href="#cards">Карточки</a><a href="#compare">Сравнить снимки</a><a href="#routes">Маршруты</a></nav>
<div class="metrics">
<div class="metric">Явных правил<strong><?= count($routes) ?></strong></div>
<div class="metric">Учебных товаров<strong><?= count($checks) ?></strong></div>
<div class="metric">Карточек с расхождениями<strong><?= count(array_filter(array_column($checks,'issues'))) ?></strong></div>
</div>
<section id="cards"><h2>Проверка карточек</h2>
<p>Title, H1 и описание сравниваются с первой учебной редакцией. В старом шаблоне есть форма oneclick и маркер корзины VKORZINU. Учебные адреса пока не связаны со старыми URL.</p>
<table><tr><th>Товар</th><th>HTTP по модели</th><th>Что проверить до переноса</th></tr>
<?php foreach ($checks as $check): ?><tr><td><a href="/?catalog=1&amp;sku=<?= esc($check['sku']) ?>"><?= esc($check['sku']) ?></a>
<?php if (isset($check['revision'])): ?><br><a href="/?store=1&amp;sku=<?= esc($check['sku']) ?>">Версия <?= $check['revision'] ?></a><?php endif ?></td>
<td><?= $check['status'] ?></td><td class="late" style="white-space:normal"><?= esc(implode(' · ',$check['issues']) ?: 'Нет отличий по выбранным признакам') ?></td></tr><?php endforeach ?></table>
<p>Стенд закрыт от индексации через noindex. <a href="/?insights=1">Проверить модель sitemap</a></p></section>
<section id="compare"><h2>Сравнение снимков</h2>
<p>Вставьте обезличенный JSON до 64 КиБ, до 50 страниц в каждом списке. Укажите имена полей без значений. Используйте пути без домена и параметров. Данные не сохраняются в базе.</p>
<?php if ($problem): ?><p class="late" role="alert"><?= esc($problem) ?></p>
<?php else: ?><h3><?= $submitted?'Результат сверки':'Пример с прямым 301' ?></h3>
<table><tr><th>Было</th><th>Цель</th><th>Расхождения</th></tr>
<?php foreach ($comparison as $pair): ?><tr><td><?= esc($pair['path']) ?></td><td><?= esc($pair['dest']) ?></td>
<td style="white-space:normal" class="<?= $pair['issues']?'late':'' ?>"><?= esc(implode(' · ',$pair['issues']) ?: 'Не обнаружены в выборке') ?></td></tr><?php endforeach ?></table><?php endif ?>
<form method="post" action="/?storefront=1#compare"><?= fields('compare') ?>
<label style="width:100%">Снимки до и после и карта 301<textarea style="width:100%;padding:12px" required name="snapshot" rows="12" spellcheck="false"><?= esc($snapshot) ?></textarea></label>
<button>Сравнить</button><a href="/?storefront=1#compare">Вернуть пример</a></form></section>
<section id="routes"><h2>Явные маршруты витрины</h2>
<p>Источник — config/routes.php. В таблице указаны правила выбранных публичных контроллеров. Общий динамический маршрут и служебные обработчики исключены. Количество реальных страниц неизвестно.</p>
<table><tr><th>Строка</th><th>Обработчик</th><th>Шаблон</th></tr>
<?php foreach ($routes as $route): ?><tr><td><?= $route['line'] ?></td><td><?= esc($route['controller'].'.'.$route['action']) ?></td>
<td style="white-space:normal;overflow-wrap:anywhere"><code><?= esc($route['pattern']) ?></code></td></tr><?php endforeach ?></table></section>
