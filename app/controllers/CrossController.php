<?php

namespace app\controllers;

use app\models\Breadcrumbs;
use app\models\Cross;
use app\services\admin\AdminActivityLogger;
use app\services\CrossReferenceService;
use ishop\App;

class CrossController extends AppController {

    public function viewAction(){
        // alias + проверка регистра
        $alias = rawurldecode((string)$this->route['alias']);
        $up_registr = App::upRegistrLetter($alias);

        $routeKind = isset($this->route['kind']) ? (string)$this->route['kind'] : null;
        $crossMatches = CrossReferenceService::findMatches($alias, $routeKind);
        if (!$crossMatches) {
            throw new \Exception('Страница не найдена', 404);
        }

        $cross = $crossMatches[0];

        // связанные сущности
        $crossvendor = (object)['name' => (string)($cross['vendor_name'] ?? '')];
        $product     = \R::findOne('product', "id = ? AND hide != 'hide'", [(int)$cross['product_id']]);
        if(!$product){
            throw new \Exception('Страница не найдена', 404);
        }
        // Prepare public PDF images only on an explicit request, bound to this cross.
        if (array_key_exists('pdf_assets', $_GET)) {
            header('Content-Type: application/json; charset=UTF-8');
            header('X-Content-Type-Options: nosniff');
            header('X-Robots-Tag: noindex, nofollow');
            header('Cache-Control: public, max-age=300');
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || $_GET['pdf_assets'] !== '1') {
                http_response_code(400); echo '{"error":"Invalid asset request"}'; exit;
            }
            $pdfId = filter_var($_GET['pdf_product_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $allowedIds = array_map(static fn($row) => (int)$row['product_id'], $crossMatches);
            $pdfProduct = $pdfId && in_array($pdfId, $allowedIds, true)
                ? \R::findOne('product', 'id = ? AND hide != ?', [$pdfId, 'hide']) : null;
            if (!$pdfProduct) { http_response_code(404); echo '{"error":"Product not found"}'; exit; }
            $pdfCache = \ishop\Cache::instance();
            $pdfKey = 'product_pdf_images_v1_' . $pdfId;
            $pdfImages = $pdfCache->get($pdfKey);
            if (!is_array($pdfImages)) {
                $pdfImages = \app\helpers\PdfAssets::imagesFor($pdfProduct);
                $pdfCache->set($pdfKey, $pdfImages, 3600);
            }
            echo json_encode(['images'=>$pdfImages], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR); exit;
        }
        $productType = (string)($cross['product_type'] ?? CrossReferenceService::productType($product));
        $crossContext = CrossReferenceService::context($product, $cross, $productType);
        $crossProductData = CrossReferenceService::productContextData((int)$product->id);
        $technics = $productType === 'wheel'
            ? CrossReferenceService::wheelApplicationsForCross($cross)
            : [];
        $productCrosses = CrossReferenceService::forProduct((int)$product->id);
        $crossAnalog = array_values(array_filter($productCrosses, static function ($item) use ($cross) {
            return ($item['relation_type'] ?? '') !== 'oem'
                && ($item['cross_abbreviated_name'] ?? '') !== ($cross['cross_abbreviated_name'] ?? '');
        }));
        $crossOem = array_values(array_filter($productCrosses, static function ($item) use ($cross) {
            return ($item['relation_type'] ?? '') === 'oem'
                && ($item['cross_abbreviated_name'] ?? '') !== ($cross['cross_abbreviated_name'] ?? '');
        }));

        // --- безопасные чтения POST/SESSION ---
        $post = $_POST ?? [];
        $oneclickToken = md5(date('Y-m-d'));

        $fio_click   = isset($post['fio_click'])   ? trim((string)$post['fio_click'])   : '';
        $tell_click  = isset($post['tell_click'])  ? preg_replace('~[^0-9+]+~u', '', (string)$post['tell_click']) : '';
        $email_click = isset($post['email_click']) ? trim((string)$post['email_click']) : '';
        $prim_click  = isset($post['prim_click'])  ? trim((string)$post['prim_click'])  : '';

        $name_tovar  = isset($post['name_tovar'])  ? trim((string)$post['name_tovar'])  : '';
        $product_id  = isset($post['product_id'])  ? (int)$post['product_id']          : 0;

        $oneclick    = isset($post['oneclick'])    ? (string)$post['oneclick']          : '';
        $politika    = isset($post['politika'])    ? (string)$post['politika']          : '';

        $sessionUser = $_SESSION['user'] ?? null;
        $user_id     = is_array($sessionUser) ? ($sessionUser['id'] ?? null) : null;

        if ($email_click !== '' && !filter_var($email_click, FILTER_VALIDATE_EMAIL)) {
            $email_click = '';
        }

        $data_create = date('Y-m-d H:i:s');

        // --- обработка OneClick ---
        if (isset($post['oneclick'])) { $_SESSION['error']='Обновите страницу товара и отправьте заявку повторно.'; redirect('/product/' . $product->alias); }

        // хлебные крошки
        $breadcrumbs = Breadcrumbs::getBreadcrumbs($product->category_id, $product->name);

        // связанные товары
        $related = \R::getAll("
            SELECT *
            FROM related_product
            JOIN product ON product.id = related_product.related_id
            WHERE related_product.product_id = ?
        ", [$product->id]);

        // похожие товары
        $similar = \R::getAll("
            SELECT *
            FROM similar_product
            JOIN product ON product.id = similar_product.similar_id
            WHERE similar_product.product_id = ? AND product.hide = ?
            ORDER BY product.quantity DESC
        ", [$product->id, 'show']);

        // запись в куки запрошенного товара
        $p_model = new Cross();
        // History is recorded by the browser, as on Product; public GET sets no cookie.

        // просмотренные товары
        $r_viewed = $p_model->getRecentlyViewed();
        $recentlyViewed = null;
        if($r_viewed){
            $recentlyViewed = \R::find(
                'product',
                'id IN (' . \R::genSlots($r_viewed) . ') LIMIT 3',
                $r_viewed
            );
        }

        $cat_prod = \R::findOne('category', "id = ?", [$product->category_id]);
        $vendor   = \R::findOne('brand',    "id = ?", [$product->brand_id]);

        // группа атрибутов товаров (исправлен GROUP BY)
        $attribute_group = \R::getAll("
            SELECT *
            FROM attribute
            JOIN product_attribute ON product_attribute.attribute_group_id = attribute.id
            WHERE product_attribute.product_id = ?
            GROUP BY product_attribute.attribute_group_id
        ", [$product->id]);

        // атрибуты товаров
        $attributs = \R::getAll("
            SELECT *
            FROM attribute
            JOIN product_attribute ON product_attribute.attribute_id = attribute.id
            WHERE product_attribute.product_id = ?
            ORDER BY attribute_position
        ", [$product->id]);

        // галерея и модификации
        $gallery = \R::findAll('gallery', 'product_id = ?', [$product->id]);
        $mods    = \R::findAll('modification', 'product_id = ?', [$product->id]);

        // SEO-тексты
        $title = $crossContext['title'];
        $description = $crossContext['description'];
        $keywords = $crossContext['keywords'];

        $date = date("Y-m-d H:i:s");
        $action = \R::findOne('actions', "product_id = ? AND hide = 'show' AND date_end > ?", [$product->id, $date]);

        // InSEO (чтобы не было compact() notice)
        $inseo = \R::findOne('plagins_inseo', "tip = ? AND category_id = ? AND hide = 'show'", ['product', $product->category_id]);

        /* SEO мета */
        $path_controller = $this->route["controller"] ? "/".mb_strtolower($this->route["controller"]) : "";
        $path_alias      = $this->route["alias"] ? "/".$this->route["alias"] : "";
        $product_img     = $product->img
                           ? PATH."/images/product/mini/".$product->img
                           : PATH."/images/".App::$app->getProperty('og_logo');

        $this->setMeta(
            $title,
            $description,
            $keywords,
            (string)App::$app->getProperty('shop_name'),
            $product_img,
            PATH . CrossReferenceService::url($cross, $productType)
        );
        /* END SEO */

        $this->set(compact(
            'product', 'related', 'similar', 'gallery', 'recentlyViewed', 'breadcrumbs',
            'mods', 'attribute_group', 'attributs', 'cat_prod', 'vendor', 'inseo', 'action',
            'cross', 'crossvendor', 'crossContext', 'crossMatches', 'crossProductData', 'technics',
            'crossAnalog', 'crossOem', 'productType'
        ));
    }

}
