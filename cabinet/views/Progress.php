<?php
if (!$admin) return;
$packages = ['001-crm-lead-intake'=>'CRM · приём обращений','002-promotion-strategy'=>'Стратегия продвижения',
    '003-sales-pipeline'=>'Клиенты и сделки','004-quotes-orders'=>'КП и заказы','005-catalog-cms'=>'Каталог и CMS','006-seo-analytics'=>'SEO и аналитика','007-automation'=>'Автоматизация','008-storefront'=>'Перенос витрины','009-storefront-intake'=>'Заявки с витрины','010-dashboard'=>'Рабочий стол'];
$proof = ['001-crm-lead-intake'=>'CRMAcceptance','002-promotion-strategy'=>'StrategyAcceptance','003-sales-pipeline'=>'SalesAcceptance','004-quotes-orders'=>'OrderAcceptance','005-catalog-cms'=>'CatalogAcceptance','006-seo-analytics'=>'InsightsAcceptance','007-automation'=>'AutomationAcceptance','008-storefront'=>'StorefrontAcceptance','009-storefront-intake'=>'CheckoutAcceptance','010-dashboard'=>'DashboardAcceptance'];
$repo = 'https://github.com/Dahelp/ITS/blob/planning/crm-spec-kit-test/';
?>
<h2>Разработка ITS</h2>
<p>Отметки из рабочих списков Spec Kit отражают реализацию на локальном стенде. Испытания с участниками учитываются отдельно.</p>
<?php foreach ($packages as $slug=>$name):
$path = 'specs/'.$slug.'/tasks.md';
$file = dirname(__DIR__,2).'/'.$path;
if (!is_file($file)) continue;
$items = [];
$complete = 0;
$phase = '';
foreach (file($file,FILE_IGNORE_NEW_LINES) as $line=>$text) {
    if (str_starts_with($text,'## ')) $phase = substr($text,3);
    if (!preg_match('/^- \[([ x])\] (T\d+) (.+)$/u',$text,$m)) continue;
    $checked = $m[1]==='x';
    $complete += (int)$checked;
    $description = preg_replace('/^(?:\[(?:P|US\d+)\] )+/','',$m[3]);
    $items[] = [$checked,$m[2],$description,$phase,$line+1];
}
if (!$items) continue;
$report = 'docs/cabinet/'.$proof[$slug].'.md';
?>
<section>
<h2><?= esc($name) ?> · <?= $complete ?> из <?= count($items) ?></h2>
<progress style="width:100%;accent-color:#066452" value="<?= $complete ?>" max="<?= count($items) ?>"></progress>
<p><a href="<?= esc($repo.$path) ?>">Задачи и зависимости</a>
<?php if (is_file(dirname(__DIR__,2).'/'.$report)): ?> · <a href="<?= esc($repo.$report) ?>">Протокол испытаний</a><?php endif ?></p>
<?php foreach ([false,true] as $done): ?>
<details <?= !$done?'open':'' ?>><summary><?= $done?'Завершено':'Осталось' ?> · <?= $done?$complete:count($items)-$complete ?></summary>
<?php $group = null; foreach ($items as [$checked,$key,$label,$phase,$line]):
if ($checked!==$done) continue;
if ($group!==$phase): $group=$phase; ?><h3><?= esc($phase) ?></h3><?php endif ?>
<p style="overflow-wrap:anywhere"><a href="<?= esc($repo.$path.'#L'.$line) ?>"><?= esc($key) ?></a> · <?= esc($label) ?></p>
<?php endforeach ?></details>
<?php endforeach ?></section>
<?php endforeach ?>
