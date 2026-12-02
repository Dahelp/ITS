<?php

$date_update = date('Y-m-d H:i:s');
$cronId = !empty($_GET['id']) ? (int)$_GET['id'] : 2;

$viewcrons = defined('SITEMAP_CLI') && SITEMAP_CLI ? ['url_download'=>'sitemap.xml'] : \R::findOne('cron', 'id = ?', [$cronId]);
if (!$viewcrons) {
    http_response_code(500);
    exit('Cron not found');
}

$fileName = trim($viewcrons['url_download']);
if (!preg_match('/^[a-zA-Z0-9_-]+\.xml$/D', $fileName)) {
    http_response_code(500);
    exit('Empty cron file name');
}

/*
|--------------------------------------------------------------------------
| Пишем сначала во временный файл, потом подменяем основной
|--------------------------------------------------------------------------
*/
$targetDir = WWW . '/cron';
$targetFile = $targetDir . '/' . ltrim(str_replace('\\', '/', $fileName), '/');
$tmpFile = $targetFile . '.tmp';

$urls = [];

/*
|--------------------------------------------------------------------------
| Маленький helper без лишней сложности
|--------------------------------------------------------------------------
*/
$addUrl = function($url) use (&$urls) {
    $url = trim($url);
    if ($url === '') {
        return;
    }
    $urls[$url] = $url;
};

$filterLandingRobotsWhere = '';
try {
    if (\R::getCell("SHOW COLUMNS FROM attribute_value_category_canonical LIKE 'robots'")) {
        $filterLandingRobotsWhere = " AND (avcc.robots IS NULL OR avcc.robots = '' OR avcc.robots NOT LIKE 'noindex%')";
    }
} catch (\Throwable $e) {
    $filterLandingRobotsWhere = '';
}

/*
|--------------------------------------------------------------------------
| 1. Главная
|--------------------------------------------------------------------------
*/
$addUrl(PATH . '/');

/*
|--------------------------------------------------------------------------
| 2. Фильтр-лендинги НОВОЙ структуры:
|    /category/{category_alias}/{value_alias}
|--------------------------------------------------------------------------
|
| Берём:
| - только активные записи
| - только mode = landing
| - если есть redirect_category_id, используем его
| - иначе category_id
|--------------------------------------------------------------------------
*/
$sm_filter_landings = \R::getAll("
    SELECT DISTINCT
        c.id AS category_id,
        c.alias AS category_alias,
        av.id AS value_id,
        av.alias AS value_alias
    FROM attribute_value_category_canonical avcc
    INNER JOIN category c
        ON c.id = IFNULL(avcc.redirect_category_id, avcc.category_id)
       AND c.hide = 'show'
    INNER JOIN attribute_value av
        ON av.id = avcc.attr_value_id
       AND av.hide = 'show'
    WHERE avcc.is_active = 1
      AND avcc.mode = 'landing'
      {$filterLandingRobotsWhere}
      AND c.alias <> ''
      AND av.alias <> ''
");

if ($sm_filter_landings) {
    $categoryChildren = [];
    foreach (\R::getAll('SELECT id, parent_id FROM category') as $categoryRow) {
        $categoryChildren[(int)$categoryRow['parent_id']][] = (int)$categoryRow['id'];
    }
    $collectCategoryIds = function (int $categoryId) use (&$collectCategoryIds, &$categoryChildren): array {
        $ids = [$categoryId];
        foreach ($categoryChildren[$categoryId] ?? [] as $childId) {
            $ids = array_merge($ids, $collectCategoryIds($childId));
        }
        return $ids;
    };

    $available=[];
    $relation=\app\services\CatalogFacetBridge::relationSql();
    foreach(\R::getAll("SELECT DISTINCT p.category_id, ap.attr_id FROM product p JOIN {$relation} ap ON ap.product_id=p.id WHERE p.hide='show'") as $edge)$available[(int)$edge['category_id']][(int)$edge['attr_id']]=true;
    foreach ($sm_filter_landings as $row) {
        $categoryId = (int)$row['category_id'];
        $valueId = (int)$row['value_id'];

        if ($categoryId <= 0 || $valueId <= 0) {
            continue;
        }

        $hasProducts=false;
        foreach($collectCategoryIds($categoryId) as $subCategory)if(!empty($available[$subCategory][$valueId])){$hasProducts=true;break;}
        if (!$hasProducts) {
            continue;
        }

        $addUrl(\app\services\filters\FilterUrlHelper::buildCategoryFilterUrl(
            (string)$row['category_alias'],
            (string)$row['value_alias']
        ));
    }
}

/*
|--------------------------------------------------------------------------
| 3. Товары
|--------------------------------------------------------------------------
*/
$sm_product = \R::getAll("SELECT alias FROM product WHERE hide = 'show' AND alias <> ''");
if ($sm_product) {
    foreach ($sm_product as $smp) {
        $addUrl(PATH . '/product/' . $smp['alias']);
    }
}

/*
|--------------------------------------------------------------------------
| 4. Контентные страницы
|--------------------------------------------------------------------------
*/
$sm_content_type = \R::getAll("SELECT id, param_url FROM content_type WHERE hide = 'show' AND param_url <> ''");
if ($sm_content_type) {
    foreach ($sm_content_type as $type) {
        $sm_content = \R::getAll("
            SELECT alias
            FROM contents
            WHERE type_id = ?
              AND hide = 'show'
              AND alias <> ''
        ", [$type['id']]);

        if ($sm_content) {
            foreach ($sm_content as $cont) {
                $addUrl(PATH . '/' . $type['param_url'] . '/' . $cont['alias']);
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| 5. Категории
|--------------------------------------------------------------------------
*/
$sm_category = \R::getAll("SELECT c.alias, c.type_id, EXISTS(SELECT 1 FROM category child WHERE child.parent_id=c.id AND (child.hide='show' OR child.hide='' OR child.hide IS NULL)) AS has_children FROM category c WHERE c.hide = 'show' AND alias <> ''");
if ($sm_category) {
    foreach ($sm_category as $smc) {
        $addUrl(PATH . (((int)$smc['type_id']===1 && $smc['has_children'])?'/catalog/':'/category/') . $smc['alias']);
    }
}

/*
|--------------------------------------------------------------------------
| 6. Cross
|--------------------------------------------------------------------------
*/
$sm_cross = \app\services\CrossReferenceService::hasUnifiedSchema()
    ? \R::getAll("SELECT DISTINCT cr.slug AS cross_abbreviated_name, pc.product_type
                  FROM cross_reference cr
                  JOIN product_cross pc ON pc.cross_id = cr.id AND pc.is_active = 1
                  JOIN product p ON p.id = pc.product_id AND p.hide != 'hide'
                  WHERE cr.slug <> ''")
    : \R::getAll("SELECT DISTINCT pc.cross_abbreviated_name, 'filter' AS product_type
                  FROM plagins_cross pc JOIN product p ON p.id = pc.product_id AND p.hide != 'hide'
                  WHERE pc.cross_abbreviated_name <> ''");
if ($sm_cross) {
    foreach ($sm_cross as $cross) {
        $cross_abbreviated_name = mb_strtolower(trim($cross['cross_abbreviated_name']));
        if ($cross_abbreviated_name !== '') {
            $kind = ($cross['product_type'] ?? '') === 'wheel' ? 'diski/' : '';
            $addUrl(PATH . '/cross/' . $kind . strtolower(rawurlencode($cross_abbreviated_name)));
        }
    }
}

/*
|--------------------------------------------------------------------------
| 7. Техника
|--------------------------------------------------------------------------
*/
$sm_technics = \R::getAll("SELECT alias FROM technics WHERE hide = 'show' AND alias <> ''");
if ($sm_technics) {
    foreach ($sm_technics as $technics) {
        $addUrl(PATH . '/technics/' . $technics['alias']);
    }
}

/*
|--------------------------------------------------------------------------
| 8. Генерация XML
|--------------------------------------------------------------------------
*/
$text = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
$text .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" ';
$text .= 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" ';
$text .= 'xsi:schemaLocation="http://www.sitemaps.org/schemas/sitemap/0.9 ';
$text .= 'http://www.sitemaps.org/schemas/sitemap/0.9/sitemap.xsd">' . PHP_EOL;

foreach ($urls as $url) {
    $text .= '  <url><loc>' . htmlspecialchars($url, ENT_XML1 | ENT_COMPAT, 'UTF-8') . '</loc></url>' . PHP_EOL;
}

$text .= '</urlset>';

/*
|--------------------------------------------------------------------------
| 9. Запись во временный файл
|--------------------------------------------------------------------------
*/
if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
    http_response_code(500);
    exit('Cannot create sitemap directory');
}

if (file_put_contents($tmpFile, $text, LOCK_EX) === false) {
    http_response_code(500);
    exit('Cannot write tmp sitemap');
}

if (!file_exists($tmpFile) || filesize($tmpFile) <= 0) {
    @unlink($tmpFile);
    http_response_code(500);
    exit('Tmp sitemap is empty');
}

/*
|--------------------------------------------------------------------------
| 10. Подмена основного файла
|--------------------------------------------------------------------------
*/
if (!@rename($tmpFile, $targetFile)) {
    @unlink($tmpFile);
    http_response_code(500);
    exit('Cannot replace sitemap');
}

/*
|--------------------------------------------------------------------------
| 11. Обновление cron + история
|--------------------------------------------------------------------------
*/
if(defined('SITEMAP_CLI') && SITEMAP_CLI){echo json_encode(['urls'=>count($urls),'file'=>$fileName,'bytes'=>strlen($text)],JSON_UNESCAPED_SLASHES).PHP_EOL;return;}
\R::exec("UPDATE cron SET date_update = ? WHERE id = ?", [$date_update, $cronId]);

if (!empty($_SESSION['user']['id'])) {
    \R::exec("
        INSERT INTO admin_last_history
            (gh_id, ah_id, name_tbl, id_tbl, date_modified, customer_id)
        VALUES
            ('2','49','cron', ?, ?, ?)
    ", [$cronId, date('Y-m-d H:i:s'), (int)$_SESSION['user']['id']]);
} else {
    \R::exec("
        INSERT INTO admin_last_history
            (gh_id, ah_id, name_tbl, id_tbl, date_modified, customer_id)
        VALUES
            ('2','51','cron', ?, ?, NULL)
    ", [$cronId, date('Y-m-d H:i:s')]);
}

$_SESSION['success'] = 'Задание "' . $viewcrons['name'] . '" выполнено!';
redirect(PATH . '/admin/cron');
?>
