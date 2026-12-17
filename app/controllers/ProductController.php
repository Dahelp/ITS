<?php

namespace app\controllers;

use app\services\ProductCertificationService;
use app\services\CrossReferenceService;

use app\models\admin\Review;
use app\models\Breadcrumbs;
use app\models\Product;
use app\services\admin\AdminActivityLogger;
use ishop\App;
use app\helpers\SchemaHelper;

class ProductController extends AppController
{
    public function viewAction()
    {
        // PDF images are public catalogue data, loaded only after the PDF button is used.
        if (array_key_exists('pdf_assets', $_GET)) {
            header('Content-Type: application/json; charset=UTF-8');
            header('X-Content-Type-Options: nosniff');
            header('X-Robots-Tag: noindex, nofollow');
            header('Cache-Control: public, max-age=300');
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || $_GET['pdf_assets'] !== '1') {
                http_response_code(400);
                echo '{"error":"Invalid asset request"}';
                exit;
            }
            $pdfProduct = \R::findOne('product', 'alias = ? AND hide = ?', [$this->route['alias'] ?? '', 'show']);
            if (!$pdfProduct) {
                http_response_code(404);
                echo '{"error":"Product not found"}';
                exit;
            }
            $pdfCache = \ishop\Cache::instance();
            $pdfKey = 'product_pdf_images_v1_' . (int)$pdfProduct->id;
            $pdfImages = $pdfCache->get($pdfKey);
            if (!is_array($pdfImages)) {
                $pdfImages = \app\helpers\PdfAssets::imagesFor($pdfProduct);
                $pdfCache->set($pdfKey, $pdfImages, 3600);
            }
            echo json_encode(['images' => $pdfImages], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            exit;
        }

        $post = $_POST ?? [];
        $dtmd = md5(date('Y-m-d'));

        $addReview    = !empty($post['addreview']);
        $productId    = isset($post['product_id']) ? (int)$post['product_id'] : 0;
        $content      = isset($post['content']) ? trim((string)$post['content']) : '';
        $point        = isset($post['point']) ? (int)$post['point'] : 0;

        $fio_modal    = isset($post['fio_modal']) ? trim((string)$post['fio_modal']) : '';
        $tell_modal   = isset($post['tell_modal']) ? trim((string)$post['tell_modal']) : '';
        $email_modal  = isset($post['email_modal']) ? trim((string)$post['email_modal']) : '';
        $prim_modal   = isset($post['prim_modal']) ? trim((string)$post['prim_modal']) : '';
        $name_tovar   = isset($post['name_tovar']) ? trim((string)$post['name_tovar']) : '';

        $oneclick     = isset($post['oneclick']) ? (string)$post['oneclick'] : '';
        $request      = isset($post['request']) ? (string)$post['request'] : '';
        $availability = isset($post['availability']) ? (string)$post['availability'] : '';
        $politika     = isset($post['politika']) ? (string)$post['politika'] : '';

        $sessionUser = $_SESSION['user'] ?? null;
        $userId = is_array($sessionUser) ? (int)($sessionUser['id'] ?? 0) : 0;

        if ($email_modal !== '' && !filter_var($email_modal, FILTER_VALIDATE_EMAIL)) {
            $email_modal = '';
        }

        $isValidRuMobile = static function (string $raw): bool {
            $d = preg_replace('/\D+/', '', $raw);
            if (strlen($d) !== 11) {
                return false;
            }
            if ($d[0] === '8') {
                $d[0] = '7';
            }
            return ($d[0] === '7' && $d[1] === '9');
        };

        if ($addReview) {
            $uid = $userId > 0 ? $userId : 0;

            $review = new Review();
            $data = [
                'product_id'   => $productId,
                'content'      => $content,
                'point'        => $point,
                'date_post'    => date('Y-m-d'),
                'hide'         => 'show',
                'finger_up'    => null,
                'finger_down'  => null,
                'user_id'      => $uid,
                'uname'        => '',
            ];

            if ($uid > 0) {
                $user = \R::load('user', $uid);
                $data['uname'] = (string)$user->name;
            }

            $review->load($data);
            if (!$review->validate($data)) {
                $review->getErrors();
                $_SESSION['form_data'] = $data;
                redirect();
            }
            if ($review->save('review')) {
                $_SESSION['success'] = 'Отзыв добавлен';
            }
            redirect();
        }

        $alias = $this->route['alias'];
        App::upRegistrLetter($alias);

        $product = \R::findOne('product', "alias = ? AND hide != 'hide'", [$alias]);
        if (!$product && strpos($alias, 'cepi-tsep-nn-') === 0) {
            $cleanAlias = 'cepi-' . substr($alias, strlen('cepi-tsep-nn-'));
            if (\R::getCell("SELECT id FROM product WHERE alias=? AND article LIKE 'TSEP-%' AND hide != 'hide'", [$cleanAlias])) {
                $this->redirectPermanent(PATH . '/product/' . $cleanAlias);
            }
        }

        if (!$product) {
            throw new \Exception('Страница не найдена', 404);
        }

        $data_create = date('Y-m-d H:i:s');
        if (!isset($this->errors['unique'])) {
            $this->errors['unique'] = [];
        }

        if (isset($post['oneclick'])) {
            if (session_status() !== PHP_SESSION_ACTIVE) session_start();
            try {
                if (class_exists(\app\services\CabinetIntake::class, false) || isset($_SESSION['cabinet_tickets'])) {
                    $number = \app\services\CabinetIntake::submit('oneclick', $post, $product);
                    if ($number !== null) {
                        $_SESSION['success'] = 'Заявка принята. Номер ' . $number;
                        redirect();
                        return;
                    }
                }
                \app\services\LeadForm::guard('oneclick', $post);
                if ($politika !== 'pk') throw new \DomainException('Подтвердите согласие на обработку данных.');
                $tell_modal = \app\services\LeadForm::phone($post['tell_modal'] ?? '');
                $fio_modal = \app\services\LeadForm::text($post['fio_modal'] ?? '', 200);
                $email_modal = \app\services\LeadForm::text($post['email_modal'] ?? '', 254);
                $prim_modal = \app\services\LeadForm::text($post['prim_modal'] ?? '', 3000);
                if ($email_modal !== '' && !filter_var($email_modal, FILTER_VALIDATE_EMAIL)) throw new \DomainException('Укажите корректную почту или оставьте поле пустым.');
                $quantity = \app\services\LeadForm::quantity($post['quantity'] ?? '');
                if (!$product || !(int)$product->id) throw new \DomainException('Товар недоступен для заявки.');
                $name_tovar = (string)$product->name;
                $productId = (int)$product->id;
                $unitPrice = (float)$product->price;
                // Keep a snapshot: changing the catalogue later must not rewrite the enquiry.
                $lead = \R::dispense('mail_oneclick');
                foreach (['user_id'=>$userId,'product_id'=>$productId,'name'=>$name_tovar,'fio_click'=>$fio_modal,'tell_click'=>$tell_modal,'email_click'=>$email_modal,'prim_click'=>$prim_modal,'data_create'=>$data_create,'hide_call'=>'','data_call'=>'','call_uid'=>'','hide_order'=>'','order_id'=>'','hide'=>'0','quantity'=>$quantity,'unit_price'=>$unitPrice,'source_path'=>\app\services\LeadForm::source()] as $key=>$value) $lead->$key=$value;
                $oneClickId = \app\services\LeadForm::withPhoneLock($tell_modal, static function () use ($lead) {
                    return (int)\R::store($lead);
                });
                if (!$oneClickId) throw new \DomainException('Не удалось сохранить заявку. Попробуйте ещё раз.');
                \app\services\LeadForm::consumed('oneclick');
                AdminActivityLogger::incoming(AdminActivityLogger::ACTION_ONECLICK, 'mail_oneclick', $oneClickId, $userId);
                Product::mailZakazClick($name_tovar, $fio_modal, $tell_modal, $email_modal, $prim_modal, $quantity, $unitPrice);
                $_SESSION['success']='Заявка на заказ принята. Менеджер уточнит доставку и подтвердит заказ.';
            } catch (\DomainException $e) { $_SESSION['error']=$e->getMessage(); }
            redirect();
        }

        if ($request === $dtmd) {
            if ($politika === 'pk') {
                if (!$isValidRuMobile($tell_modal)) {
                    $this->errors['unique'][] = "Запрос не обработан! Некорректный номер телефона. Укажите номер мобильного РФ в формате +7 9ХХ ХХХ-ХХ-ХХ.";
                } else {
                    Product::mailRequest($name_tovar, $fio_modal, $tell_modal, $email_modal, $prim_modal);

                    \R::exec(
                        "INSERT INTO mail_request
                        (user_id, product_id, name, fio, tell, email, note, data_create, hide_call, data_call, call_uid, hide_order, order_id, hide)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, '', '', '', '', '', '0')",
                        [$userId, $productId, $name_tovar, $fio_modal, $tell_modal, $email_modal, $prim_modal, $data_create]
                    );
                    $requestId = (int)\R::getCell('SELECT LAST_INSERT_ID()');
                    AdminActivityLogger::incoming(AdminActivityLogger::ACTION_PRODUCT_REQUEST, 'mail_request', $requestId, $userId);

                    setcookie("request-mig", "1house", time() + 3600);
                }
            } else {
                $this->errors['unique'][] = "Запрос не обработан! Вы отказались принимать условия политики конфиденциальности на сайте.";
            }
            redirect();
        }

        if ($availability === $dtmd) {
            if ($politika === 'pk') {
                Product::mailAvailability($name_tovar, $email_modal, $userId);

                \R::exec(
                    "INSERT INTO mail_availability
                    (user_id, email, product_id, data_create, status_nalichiya, data_postupleniya, status_otpravki, data_mail)
                    VALUES (?, ?, ?, ?, '0', '', '0', '')",
                    [$userId, $email_modal, $productId, $data_create]
                );
                $availabilityId = (int)\R::getCell('SELECT LAST_INSERT_ID()');
                AdminActivityLogger::incoming(AdminActivityLogger::ACTION_AVAILABILITY, 'mail_availability', $availabilityId, $userId);
            } else {
                $this->errors['unique'][] = "Запрос не обработан! Вы отказались принимать условия политики конфиденциальности на сайте.";
            }
            redirect();
        }

        $breadcrumbs = Breadcrumbs::getBreadcrumbs(
            $product->category_id,
            $product->name,
            $alias,
            mb_strtolower($this->route["controller"])
        );

        $related = \R::findAll(
            'product',
            "id IN (
                SELECT related_id
                FROM related_product
                WHERE product_id = ?
            ) AND hide = ?
            ORDER BY GREATEST(0, quantity + COALESCE((SELECT SUM(m.quantity) FROM modification m WHERE m.product_id = product.id), 0)) DESC, id ASC",
            [$product->id, 'show']
        );

        $similar = \R::findAll(
            'product',
            "id IN (
                SELECT similar_id
                FROM similar_product
                WHERE product_id = ?
            ) AND hide = ?
            ORDER BY GREATEST(0, quantity + COALESCE((SELECT SUM(m.quantity) FROM modification m WHERE m.product_id = product.id), 0)) DESC, id ASC",
            [$product->id, 'show']
        );

        $review = \R::getAll(
            "SELECT *
             FROM review_product
             JOIN review ON review.id = review_product.review_id
             WHERE review_product.product_id = ?
             ORDER BY review.date_post DESC",
            [$product->id]
        );

        $p_model = new Product();
        // The browser records history without making this GET set a cookie.

        $r_viewed = $p_model->getRecentlyViewed();
        $recentlyViewed = null;
        if ($r_viewed) {
            $recentlyViewed = \R::find('product', 'id IN (' . \R::genSlots($r_viewed) . ') LIMIT 3', $r_viewed);
        }

        $cat_prod = \R::findOne('category', "id = ?", [$product->category_id]);
        $vendor = \R::findOne('brand', "id = ?", [$product->brand_id]);

        $attribute_group = \R::getAll(
            "SELECT *
             FROM attribute
             JOIN product_attribute ON product_attribute.attribute_group_id = attribute.id
             WHERE product_attribute.product_id = ?
             GROUP BY product_attribute.attribute_group_id",
            [$product->id]
        );

        $allAttributes = \R::getAll(
            "SELECT
                pa.attribute_group_id,
                pa.attribute_id,
                a.attribute_name,
                a.attribute_position,
                pa.attribute_text
             FROM product_attribute pa
             JOIN attribute a ON pa.attribute_id = a.id
             WHERE pa.product_id = ?
             ORDER BY pa.attribute_group_id, a.attribute_position",
            [$product->id]
        );

        $catalogProfiles = \app\services\CatalogPublishedAttributes::load(\R::getPDO(), (int)$product->id);
        $catalogProjection = \app\services\CatalogPublishedAttributes::project($allAttributes, $catalogProfiles[(int)$product->id] ?? null);
        $allAttributes = $catalogProjection['rows'];
        if ($catalogProjection['changes'] && !array_filter($attribute_group, static fn($g) => (int)$g['attribute_group_id'] === 1)) {
            $attribute_group[] = ['attribute_group_id'=>1, 'attribute_name'=>'Техническая информация'];
        }
        if (\app\services\TsepChainCatalog::isChain($product)) {
            $allAttributes = \app\services\TsepChainCatalog::publicSpecifications($allAttributes);
        }
        $attributesByGroup = [];
        $attributeValueMap = [];
        foreach ($allAttributes as $att) {
            $groupId = (int)$att['attribute_group_id'];
            $attributesByGroup[$groupId][] = $att;
            $attributeValueMap[(int)$att['attribute_id']] = (string)$att['attribute_text'];
        }

        // Preserve legacy gallery rows with duplicate or zero IDs.
        $gallery = array_map(static fn(array $row): object => (object)$row,
            \R::getAll('SELECT id, img FROM gallery WHERE product_id = ? ORDER BY id, img', [$product->id]));
        $mods = \R::findAll('modification', 'product_id = ?', [$product->id]);

        $inseo = \R::findOne(
            'plagins_inseo',
            "tip = ? AND category_id = ? AND hide = 'show'",
            ['product', $product->category_id]
        );

        $dateNow = date("Y-m-d H:i:s");
        $action = \R::findOne(
            'actions',
            "product_id = ? AND hide = 'show' AND date_end > ?",
            [$product->id, $dateNow]
        );

        $administr = null;
        if ($userId > 0) {
            $administr = \R::findOne('user', 'id = ?', [$userId]);
        }

        $productWishlisted = false;
        if ($userId > 0) {
            $productWishlisted = \R::count(
                'product_wishlists',
                'product_id = ? AND user_id = ?',
                [$product->id, $userId]
            ) > 0;
        }

        $reviewStat = [
            'bal' => 0.0,
            'cnt' => 0,
            'rating' => 0.0,
        ];
        if (!empty($review)) {
            $sumBal = 0.0;
            $cnt = 0;
            foreach ($review as $rw) {
                $sumBal += (float)($rw['point'] ?? 0);
                $cnt++;
            }
            $reviewStat['bal'] = $sumBal;
            $reviewStat['cnt'] = $cnt;
            $reviewStat['rating'] = $cnt > 0 ? ($sumBal / $cnt) : 0.0;
        }

        $quickFilters = \R::getAll(
            "SELECT ag.title, ag.url_params, av.value, av.alias
             FROM attribute_group ag
             JOIN attribute_value av ON av.attr_group_id = ag.id
             JOIN attribute_product ap ON ap.attr_id = av.id
             WHERE ap.product_id = ?
             GROUP BY ag.title, ag.url_params, av.value, av.alias
             ORDER BY ag.title, av.value",
            [$product->id]
        );

        $technics = [];
        if (!empty($attributeValueMap[4])) {
            $technics = \R::getAll(
                "SELECT technics.model, technics_manufacturer.name, technics.alias
                 FROM technics_tiposize
                 JOIN attribute_value ON technics_tiposize.value_id = attribute_value.id
                 JOIN technics ON technics.id = technics_tiposize.technics_id
                 JOIN technics_manufacturer ON technics_manufacturer.id = technics.manufacturer_id
                 WHERE attribute_value.value = ?",
                [$attributeValueMap[4]]
            );
        }
        if (CrossReferenceService::productType($product) === 'wheel') {
            $technics = CrossReferenceService::wheelApplicationsForProduct((int)$product->id);
        }

        $complete = \R::getAll(
            "SELECT DISTINCT pc.complete_id AS id, c.name, c.alias, c.img, c.description
             FROM plagins_complete_product pc
             JOIN plagins_complete c ON pc.complete_id = c.id
             WHERE pc.product_id = ?",
            [$product->id]
        );

        $completeItemsById = [];
        if (!empty($complete)) {
            $completeIds = array_values(array_filter(array_map(static fn($row) => (int)$row['id'], $complete)));
            if (!empty($completeIds)) {
                $slots = implode(',', array_fill(0, count($completeIds), '?'));

                $completeItems = \R::getAll(
                    "SELECT
                        pcp.complete_id,
                        p.name,
                        p.price AS price,
                        p.quantity,
                        p.reserve,p.hide,
                        COALESCE((SELECT SUM(m.quantity) FROM modification m WHERE m.product_id=p.id),0) AS modification_quantity,
                        pcp.product_id,
                        pcp.qty,
                        pcp.price AS price_complete,
                        pcp.discount
                     FROM plagins_complete_product pcp
                     JOIN product p ON pcp.product_id = p.id
                     WHERE pcp.complete_id IN ($slots)
                     ORDER BY pcp.complete_id, p.name",
                    $completeIds
                );

                foreach ($completeItems as $item) {
                    $cid = (int)$item['complete_id'];
                    $completeItemsById[$cid][] = $item;
                }
            }
        }

        $cross = CrossReferenceService::forProduct((int)$product->id);
        $crossAnalog = array_values(array_filter($cross, static function ($item) {
            return ($item['relation_type'] ?? '') !== 'oem';
        }));
        $crossOem = array_values(array_filter($cross, static function ($item) {
            return ($item['relation_type'] ?? '') === 'oem';
        }));
        $crossProductType = CrossReferenceService::productType($product);

        $services = [];
        $servicesWidgetContext = [];

        if (!in_array((int)$product->category_id, [38, 39, 40, 42], true)) {
            $services = \R::getAll(
                "SELECT p.*
                FROM service_product sp
                JOIN product p ON p.id = sp.service_id
                WHERE sp.product_id = ?
                AND p.category_id = 38
                AND p.hide = 'show'
                ORDER BY GREATEST(0, p.quantity + COALESCE((SELECT SUM(m.quantity) FROM modification m WHERE m.product_id = p.id), 0)) DESC, sp.id ASC",
                [(int)$product->id]
            );

            $serviceProduct = $product->export();
            $services = array_values(array_filter($services, static fn($service) => \app\services\ProductRelationPlanner::canRecommendService($serviceProduct, $service)));

            $servicesWidgetContext = !empty($services)
                ? \app\widgets\product\Product::buildContext($services)
                : [];
        }

        $reviewGalleryByReviewId = [];
        if (!empty($review)) {
            $reviewIds = array_values(array_filter(array_map(static fn($row) => (int)$row['id'], $review)));
            if (!empty($reviewIds)) {
                $slots = implode(',', array_fill(0, count($reviewIds), '?'));

                $reviewGalleryRows = \R::getAll(
                    "SELECT id, review_id, img
                     FROM review_gallery
                     WHERE review_id IN ($slots)
                     ORDER BY id",
                    $reviewIds
                );

                foreach ($reviewGalleryRows as $row) {
                    $rid = (int)$row['review_id'];
                    $reviewGalleryByReviewId[$rid][] = $row;
                }
            }
        }

        $relatedWidgetContext = \app\widgets\product\Product::buildContext(array_values($related ?: []));
        $similarWidgetContext = \app\widgets\product\Product::buildContext(array_values($similar ?: []));

        $title = $product->title ?: \ishop\App::seoreplace($inseo->title ?? '', $product->id);
        $title=\app\services\CatalogNaming::apply((int)$product->id,'title',(string)$title);
        $description = $product->description ?: \ishop\App::seoreplace($inseo->description ?? '', $product->id);
        $keywords = $product->keywords ?: \ishop\App::seoreplace($inseo->keywords ?? '', $product->id);

        $path_controller = $this->route["controller"] ? "/" . mb_strtolower($this->route["controller"]) : "";
        $path_alias = $this->route["alias"] ? "/" . $this->route["alias"] : "";

        if ($product->img) {
            $product_img = PATH . "/images/product/mini/" . $product->img;
        } else {
            $product_img = PATH . "/images/" . App::$app->getProperty('og_logo');
        }

        $this->setMeta(
            $title,
            $description,
            $keywords,
            (string)App::$app->getProperty('shop_name'),
            $product_img,
            PATH . $path_controller . $path_alias
        );

        $reviewCount = is_array($review) ? count($review) : 0;
        $ratingValue = $reviewStat['rating'];

        $curr = App::$app->getProperty('currency');

        $priceForJsonLd = (float)$product->price;
        if ($action) {
            if ((string)$action->type_id === "1") {
                $priceForJsonLd = $product->price - ($product->price / 100 * (float)$action->znachenie);
            } elseif ((string)$action->type_id === "2") {
                $priceForJsonLd = $product->price - (float)$action->znachenie;
            }
        }
        if ($priceForJsonLd < 0) {
            $priceForJsonLd = 0.0;
        }

        $jsonLdProduct = SchemaHelper::renderProductJsonLd(
            $product,
            $vendor,
            $gallery ? (array)$gallery : [],
            $mods ? (array)$mods : [],
            $curr,
            (float)$priceForJsonLd,
            $inseo ?? null,
            $ratingValue,
            $reviewCount,
            true,
            $review ?? [],
            20
        );

        $breadcrumbsArr = [];
        $breadcrumbsArr[] = ['name' => 'Главная', 'link' => PATH];
        $breadcrumbsArr[] = ['name' => 'Каталог', 'link' => PATH . '/catalog'];

        $cats = App::$app->getProperty('cats');
        $parts = \app\models\Breadcrumbs::getParts($cats, $product->category_id);
        if ($parts) {
            foreach ($parts as $catAlias => $namePart) {
                $caturl = \R::findOne('category', 'alias = ?', [$catAlias]);
                $link = (string)PATH . (($caturl && (string)$caturl['type_id'] === "1")
                    ? "/catalog/{$catAlias}"
                    : "/category/{$catAlias}");
                $breadcrumbsArr[] = ['name' => (string)$namePart, 'link' => $link];
            }
        }
        $breadcrumbsArr[] = ['name' => (string)$product->name, 'link' => (string)PATH . '/product/' . (string)$product->alias];
        $jsonLdBreadcrumbs = SchemaHelper::renderBreadcrumbsJsonLd($breadcrumbsArr);

        $ratingDistribution = [1=>0,2=>0,3=>0,4=>0,5=>0];

        foreach ($review as $rw) {
            $point = (int)$rw['point'];
            if ($point >= 1 && $point <= 5) {
                $ratingDistribution[$point]++;
            }
        }

        $totalReviews = count($review);

        $needFancybox = true;
        $certification = ProductCertificationService::forProduct($product);

        $this->set(compact(
            'product',
            'related',
            'similar',
            'gallery',
            'recentlyViewed',
            'breadcrumbs',
            'mods',
            'attribute_group',
            'attributesByGroup',
            'attributeValueMap',
            'cat_prod',
            'vendor',
            'inseo',
            'action',
            'review',
            'reviewStat',
            'quickFilters',
            'technics',
            'complete',
            'completeItemsById',
            'cross',
            'crossAnalog',
            'crossOem',
            'crossProductType',
            'reviewGalleryByReviewId',
            'administr',
            'productWishlisted',
            'relatedWidgetContext',
            'similarWidgetContext',
            'jsonLdProduct',
            'jsonLdBreadcrumbs',
            'ratingDistribution',
            'totalReviews',
            'services',
            'servicesWidgetContext',
            'needFancybox',
            'certification'
        ));


    }

    public function comparisonAction()
    {
        if ($_GET) {
            $product_id = $_GET["product_id"];
            $_SESSION['comparison'][$product_id] = $product_id;
        }
        $this->setMeta('Сравнение товаров');
    }

    public function addReviewAction()
    {
    }
}
