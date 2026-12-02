<?php
if (PHP_SAPI !== 'cli') exit(1);
define('WWW', dirname(__DIR__) . '/public');
require dirname(__DIR__) . '/app/services/CategoryAssets.php';
function categoryCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
categoryCheck(\app\services\CategoryAssets::enabled(), 'Current build/source hashes must match');
categoryCheck(\app\services\CategoryAssets::supportsContent('<p class="text-inner">Текст</p>'), 'Known content class');
categoryCheck(\app\services\CategoryAssets::supportsContent('<p class="mt-4">Текст посадочной</p>'), 'Editor spacing from all-category crawl');
categoryCheck(!\app\services\CategoryAssets::supportsContent('<p class="future-custom-category">Текст</p>'), 'Unknown editor classes must fall back');
categoryCheck(\app\services\CategoryAssets::supportsContent('<p>Текст без классов</p>'), 'Plain editor HTML');
$css = file_get_contents(WWW . '/css/category.min.css');
foreach (['.breadcrumb-item', '.page-link', '.twitter-typeahead', '.tt-menu', '.modal-backdrop', '.catalog-facets__panel'] as $selector) {
    categoryCheck(str_contains($css, $selector), 'Missing dynamic selector: ' . $selector);
}
echo "Category assets: source integrity, editor fallback, dynamic breadcrumbs/pagination/search/modal/facets OK\n";
