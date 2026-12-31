<?php $banners = \ishop\App::$app->getProperty('banners_front') ?? []; ?>
<!DOCTYPE html>
<html lang="ru">
<head>
	<base href="<?= PATH ?>/">
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />

	<?php
	$controller = $this->route['controller'] ?? '';
	$action     = $this->route['action'] ?? '';
	$usePublicAssets = \app\services\PublicAssets::applies($this->route);
	$catalogFonts = in_array($controller, ['Category','Catalog'], true);

	$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
	$isPaginationPage = $page > 1;

	$robots = 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

	$isLegacyFilterGroupController = false;
	if (!empty($controller) && !in_array($controller, ['Category', 'Product', 'Catalog'], true)) {
		try {
			$filterGroupUrls = \R::getCol("SELECT url_params FROM attribute_group WHERE url_params <> ''");
			foreach ($filterGroupUrls as $filterGroupUrl) {
				$parts = preg_split('#[^a-z0-9]+#i', (string)$filterGroupUrl);
				$parts = array_values(array_filter($parts));
				$filterController = '';
				foreach ($parts as $part) {
					$filterController .= ucfirst($part);
				}

				if (strcasecmp($filterController, (string)$controller) === 0) {
					$isLegacyFilterGroupController = true;
					break;
				}
			}
		} catch (\Throwable $e) {
			$isLegacyFilterGroupController = false;
		}
	}

	if ($controller === 'Error') {
		$robots = 'noindex, nofollow';
	} elseif (($controller === 'Catalog' && $action === 'products') || ($controller === 'Category' && (!empty($_GET['status']) || !empty($_GET['in_stock']) || !empty($_GET['perpage'])))) {
		$robots = 'noindex, follow';
	} elseif ($controller === 'Cart' && $action === 'view') {
		$robots = 'noindex, follow';
	} elseif ($controller === 'Complete' && $action === 'index' && (isset($_GET['category']) || isset($_GET['sort']))) {
		$robots = 'noindex, follow';
	} elseif ($controller === 'Product' && !empty($product) && ($product->hide ?? '') === 'lock') {
		$robots = 'noindex, nofollow';
	} elseif ($isLegacyFilterGroupController) {
		$robots = 'noindex, follow';
	} elseif ($isPaginationPage && ($controller!=='Category' || !preg_match('/^page=[1-9][0-9]*$/D',(string)parse_url($_SERVER['REQUEST_URI'],PHP_URL_QUERY)))) {
		$robots = 'noindex, follow';
	} elseif ($controller === 'Category') {
		$hasExtraFilter = !empty($_GET['filter']);
		foreach (array_keys($_GET) as $queryKey) {
			if (strpos((string)$queryKey, 'filter_') === 0 && $_GET[$queryKey] !== '') {
				$hasExtraFilter = true;
				break;
			}
		}
		$hasSort = !empty($_GET['sort']);

		if ($hasExtraFilter || $hasSort) {
			$robots = 'noindex, follow';
		}
	}

	$manualRobots = trim((string)($metaRobots ?? ''));
	$allowedRobots = [
		'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1',
		'noindex, follow',
		'noindex, nofollow',
	];

	if (
		$manualRobots !== ''
		&& in_array($manualRobots, $allowedRobots, true)
		&& (!$isPaginationPage || str_starts_with($manualRobots,'noindex'))
		&& empty($_GET['filter'])
		&& empty($_GET['sort'])
	) {
		$robots = $manualRobots;
	}
	?>

	<meta name="robots" content="<?= htmlspecialchars($robots, ENT_QUOTES, 'UTF-8'); ?>" />
	<meta http-equiv="Content-Security-Policy" content="upgrade-insecure-requests">

	<link rel="icon" href="/images/favicon.svg" type="image/svg+xml" />
	<link rel="shortcut icon" href="/images/favicon.svg" type="image/svg+xml" />

	<?= $this->getMeta(); ?>
	<?php if($controller==='Main'): ?>
	<link rel="preload" as="image" type="image/avif" href="/images/home/lcp-9.avif" fetchpriority="high">
	<?php elseif(in_array($controller,['Cross','Technics'],true) && !empty($publicHeroPicture)): ?>
	<?= \app\services\ProductImagePreload::render($publicHeroPicture) ?>
	<?php endif; ?>
	<?php if($usePublicAssets): ?><script defer src="/js/jquery-3.8.0.min.js"></script><?php endif; ?>
	<?php if($controller!=='Product'): ?>
	<link rel="preload" as="font" type="font/woff2" crossorigin href="<?= $catalogFonts || in_array($controller,['Main','Cross','Technics'],true) ? '/fonts/site/roboto-public-400.woff2' : '/fonts/Roboto/Roboto-Regular.woff2' ?>">
	<link rel="preload" as="font" type="font/woff2" crossorigin href="<?= $catalogFonts || in_array($controller,['Main','Cross','Technics'],true) ? '/fonts/site/roboto-public-700.woff2' : '/fonts/Roboto/Roboto-Bold.woff2' ?>">
	<?php if($catalogFonts): ?><link rel="preload" as="font" type="font/woff2" crossorigin href="/fonts/site/roboto-public-500.woff2"><?php endif; ?>
	<?php endif; ?>
	<script id="early-ui">
	(function(root){
		root.classList.add('ui-early','facets-early');
		if(/(?:^|;\s*)cookie_accepted=[^;]+/.test(document.cookie))root.classList.add('has-cookie-consent');
		<?php if($usePublicAssets || in_array($controller,['Category','Catalog'],true)): ?>
		// Keep the first action while ordered deferred scripts are still loading.
		var ready=false, actions=new Set();
		document.addEventListener('click',function(event){
			if(ready||event.defaultPrevented||event.button!==0||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
			var target=event.target.closest&&event.target.closest('#catalogToggle,[data-bs-toggle],[data-facets-open],.category-b2b__btn,.add-to-cart-link,.js-wishlist,.js-compare');
			if(!target)return;
			event.preventDefault();event.stopImmediatePropagation();actions.add(target);
		},true);
		document.addEventListener('DOMContentLoaded',function(){setTimeout(function(){
			ready=true;actions.forEach(function(target){if(target.isConnected)target.click();});actions.clear();
		},0);},{once:true});
		<?php endif; ?>
		window.addEventListener('error',function(event){
			var source=(event.target&&event.target.src)||event.filename||'';
			if(source.indexOf('/js/catalog-facets.js')!==-1){
				root.classList.remove('facets-early');
				Array.prototype.forEach.call(document.querySelectorAll('.catalog-facets.is-enhanced'),function(panel){panel.classList.remove('is-enhanced');});
			}
		},true);
	})(document.documentElement);
	</script>
	<?php if($controller==='Product' && !empty($product)): ?>
	<?= \app\services\ProductImagePreload::render(\app\helpers\Img::productPicture('base',$product->img??'', '', ['eager'=>true])); ?>
	<?php endif; ?>

	<link rel="preconnect" href="https://mc.yandex.ru" crossorigin>
	<meta name="yandex-verification" content="881bb639ff32cffe" />
	<meta name="google-site-verification" content="YTzQMjO51p1Hu9bD8voK6ug0RLNL5sswqqgk55ECgV4" />

	<style>
		/* Критические anti-FOUC стили до загрузки основных CSS */
		html.ui-early:not(.has-cookie-consent) #cookie-bar.cookie-bar:has(#accept-cookies) { display: flex !important; }
		#cookie-bar.cookie-bar { backdrop-filter: none; -webkit-backdrop-filter: none; }
		@media(max-width:767px) {
			/* Reserve the SVG box before its intrinsic size arrives. A block link
			   also removes the baseline gap from the mobile header grid row. */
			.site-header--modern .header-logo .header-logo__link { display: block; }
			.site-header--modern .header-logo .header-logo__img { width: min(100%, 218.4px); aspect-ratio: 260 / 50; }
			.site-header--modern .header-search .header-search__form .tt-input,
			.site-header--modern .header-search .header-search__form .tt-hint { height: 44px; }
			.breadcrumb-blok .breadcrumb { font-family: Arial, sans-serif; }
		}
		@media(max-width:991.98px) {
			html.facets-early .catalog-facets:not(.is-open) .catalog-facets__panel { display: none; }
		}
		.collapse:not(.show) {
			display: none !important;
		}

		.modal:not(.show) {
			display: none !important;
		}

		.modal.show {
			display: block !important;
		}

		.dropdown-menu {
			display: none;
		}

		img {
			max-width: 100%;
			height: auto;
		}
	</style>

	<?php
	$productCritical = WWW.'/css/product.critical.css';
	$categoryStyle = WWW.'/css/category.min.css';
	$useCategoryStyle = in_array($controller,['Category','Catalog'],true) && ($useCategoryStyle ?? \app\services\CategoryAssets::enabled());
	$useProductCritical = $controller==='Product' && is_file($productCritical)
		&& hash_file('sha256', WWW.'/css/site.bundle.min.css')==='facbfe5fd8c0a90d00aab2208776ca46aaf579dfe06cec566e625b279e05a4b3';
	?>
	<?php if($usePublicAssets): ?>
	<style id="public-css" data-public-css="<?= \app\services\PublicAssets::mode($content ?? '') ?>"><?= \app\services\PublicAssets::css($content ?? '') ?></style>
	<?php if(in_array($controller,['Main','Cross','Technics'],true)): ?><style id="public-roboto"><?= file_get_contents(WWW.'/css/public-roboto.css') ?>
	.product-flexslider-main>.slides>li:first-child{display:block}
	</style><?php endif; ?>
	<?php elseif($useCategoryStyle): ?>
	<style id="category-css"><?= file_get_contents($categoryStyle) ?></style>
	<?php elseif($useProductCritical): ?>
	<style id="product-critical"><?= file_get_contents($productCritical) ?></style>
	<link rel="stylesheet" media="print" onload="this.media='all'" data-product-css-href="/css/site.bundle.min.css?v=<?= (int)filemtime(WWW.'/css/site.bundle.min.css') ?>">
	<noscript><link rel="stylesheet" href="/css/site.bundle.min.css?v=<?= (int)filemtime(WWW.'/css/site.bundle.min.css') ?>"></noscript>
	<?php else: ?>
	<link rel="stylesheet" href="/css/site.bundle.min.css?v=<?= (int) @filemtime(WWW . '/css/site.bundle.min.css') ?>">
	<?php endif; ?>
	<?php if($controller==='Product'): ?>
	<style id="product-system-font">
		body { --bs-font-sans-serif: system-ui, -apple-system, "Segoe UI", Arial, sans-serif; font-family: system-ui, -apple-system, "Segoe UI", Arial, sans-serif; }
	</style>
	<?php endif; ?>
	<?php if($catalogFonts): ?><style id="catalog-roboto"><?= file_get_contents(WWW.'/css/public-roboto.css') ?></style><?php endif; ?>
	<?php if($controller==='Category' && !$useCategoryStyle): ?>
	<link rel="stylesheet" href="/css/catalog-facets.css?v=<?= (int)filemtime(WWW.'/css/catalog-facets.css') ?>">
	<link rel="stylesheet" href="/css/catalog-controls.css?v=20261026b">
	<?php endif; ?>
	<style id="native-widgets-css"><?= file_get_contents(WWW.'/css/native-widgets.css') ?></style>
	<?php if($controller==='Product'): ?>
	<?php foreach(['checkout-account','product-badges','product-fulfilment','product-gallery','stock-notify'] as $productStyle): if(is_file(WWW.'/css/'.$productStyle.'.css')): ?>
	<?php if($useProductCritical): ?><style data-product-style="<?= $productStyle ?>"><?= file_get_contents(WWW.'/css/'.$productStyle.'.css') ?></style><?php else: ?>
	<link rel="stylesheet" href="/css/<?= $productStyle ?>.css?v=<?= (int)filemtime(WWW.'/css/'.$productStyle.'.css') ?>">
	<?php endif; ?>
	<?php endif; endforeach; ?>
	<?php endif; ?>
	<meta name="geo.placename" content="ул. Комунальная, 26, стр. 2, Климовск, Московская область, Россия, 142184" />
	<meta name="geo.position" content="55.360413;37.562371" />
	<meta name="geo.region" content="RU-Московская область" />
	<meta name="ICBM" content="55.360413, 37.562371" />

	<?php
	$ui = [];
	$options = \R::getAll("SELECT znachenie, alt_name FROM options WHERE tip='Оформление'");
	foreach ($options as $o) {
		$ui[$o['alt_name']] = $o['znachenie'];
	}
	?>

	<style type="text/css">
		:root {
			--body: <?= !empty($ui['body_background']) ? $ui['body_background'] : '#f2f3f8' ?>;
			--category: <?= !empty($ui['font_background']) ? $ui['font_background'] : '#f2f3f8' ?>;
			--footer: <?= !empty($ui['main_backgroun']) ? $ui['main_backgroun'] : '#2d2d39' ?>;
			--a: <?= !empty($ui['a_background']) ? $ui['a_background'] : '#000' ?>;
			--blue: #007bff;
			--indigo: #6610f2;
			--purple: #6f42c1;
			--pink: #e83e8c;
			--red: #dc3545;
			--orange: #fd7e14;
			--yellow: #ffc107;
			--green: #28a745;
			--teal: #20c997;
			--cyan: #17a2b8;
			--white: #fff;
			--gray: #6c757d;
			--gray-dark: #343a40;
			--primary: #C0392B;
			--hov-primary: #C0392B;
			--soft-primary: rgba(230, 46, 4, 0.15);
			--secondary: #8f97ab;
			--soft-secondary: rgba(143, 151, 171, 0.15);
			--success: #198754;
			--soft-success: rgba(10, 187, 117, 0.15);
			--info: #25bcf1;
			--soft-info: rgba(37, 188, 241, 0.15);
			--warning: #ffc519;
			--soft-warning: rgba(255, 197, 25, 0.15);
			--danger: <?= !empty($ui['knp_background']) ? $ui['knp_background'] : '#ef486a' ?>;
			--soft-danger: rgba(239, 72, 106, 0.15);
			--light: #f2f3f8;
			--dark: #111723;
			--soft-dark: rgba(42, 50, 66, 0.15);
			--breakpoint-xs: 0;
			--breakpoint-sm: 576px;
			--breakpoint-md: 768px;
			--breakpoint-lg: 992px;
			--breakpoint-xl: 1200px;
			--font-family-sans-serif: -apple-system, BlinkMacSystemFont, "Segoe UI",
				Roboto, "Helvetica Neue", Arial, "Noto Sans", sans-serif,
				"Apple Color Emoji", "Segoe UI Emoji", "Segoe UI Symbol",
				"Noto Color Emoji";
			--font-family-monospace: SFMono-Regular, Menlo, Monaco, Consolas,
				"Liberation Mono", "Courier New", monospace;
		}
	</style>

	<?= ($jsonLdProduct ?? '') . "\n" ?>
	<?= ($jsonLdBreadcrumbs ?? '') . "\n" ?>
	<?= ($jsonLdCollection ?? '') . "\n" ?>
	<?= ($jsonLdFaq ?? '') . "\n" ?>

	<?php
	use app\helpers\SchemaHelper;

	$orgCfg = \ishop\App::$app->getProperty('org') ?? [];

	$base = \ishop\App::$app->getProperty('base_url') ?: (defined('PATH') ? PATH : '');
	if ($base) {
		$orgCfg['url'] = rtrim($base, '/');
	}

	$ctrl = isset($this->route['controller']) ? mb_strtolower($this->route['controller']) : '';
	$alias = isset($this->route['alias']) ? mb_strtolower($this->route['alias']) : '';
	$isContacts = ($ctrl === 'pages') && preg_match('/contact|kontak|контакт/u', $alias);

	$orgOut = $orgCfg;
	$orgOut['type'] = $isContacts ? 'LocalBusiness' : 'Organization';

	if (!$isContacts) {
		unset($orgOut['openingHours']);
	}

	if (!empty($orgOut)) {
		echo SchemaHelper::renderOrganizationJsonLd($orgOut), "\n";
	}
	?>
</head>
<body>	

<?php require __DIR__ . '/../partials/header.php'; ?>
<?php require __DIR__ . '/../partials/checkout-resume.php'; ?>

<div class="content">
    <?php require __DIR__ . '/../partials/b2b-block.php'; ?>

	<?php if (!empty($_SESSION['success']) || !empty($_SESSION['error']) || !empty($_SESSION['warning']) || !empty($_SESSION['info'])): ?>
		<div class="container">
			<div class="site-flashes">

				<?php if (!empty($_SESSION['success'])): ?>
					<div class="site-flash site-flash--success" role="alert">
						<div class="site-flash__icon"><i class="fas fa-check-circle"></i></div>
						<div class="site-flash__text"><?= htmlspecialchars((string)$_SESSION['success'], ENT_QUOTES, 'UTF-8') ?></div>
					</div>
					<?php unset($_SESSION['success']); ?>
				<?php endif; ?>

				<?php if (!empty($_SESSION['error'])): ?>
					<div class="site-flash site-flash--error" role="alert">
						<div class="site-flash__icon"><i class="fas fa-exclamation-circle"></i></div>
						<div class="site-flash__text"><?= htmlspecialchars((string)$_SESSION['error'], ENT_QUOTES, 'UTF-8') ?></div>
					</div>
					<?php unset($_SESSION['error']); ?>
				<?php endif; ?>

				<?php if (!empty($_SESSION['warning'])): ?>
					<div class="site-flash site-flash--warning" role="alert">
						<div class="site-flash__icon"><i class="fas fa-exclamation-triangle"></i></div>
						<div class="site-flash__text"><?= htmlspecialchars((string)$_SESSION['warning'], ENT_QUOTES, 'UTF-8') ?></div>
					</div>
					<?php unset($_SESSION['warning']); ?>
				<?php endif; ?>

				<?php if (!empty($_SESSION['info'])): ?>
					<div class="site-flash site-flash--info" role="alert">
						<div class="site-flash__icon"><i class="fas fa-info-circle"></i></div>
						<div class="site-flash__text"><?= htmlspecialchars((string)$_SESSION['info'], ENT_QUOTES, 'UTF-8') ?></div>
					</div>
					<?php unset($_SESSION['info']); ?>
				<?php endif; ?>

			</div>
		</div>
	<?php endif; ?>
    <?php if(!empty($main_title[2])) { echo "".$main_title[2].""; } ?>
    <?php if(!empty($content)) { echo $content; } ?>
</div>

<?php require __DIR__ . '/../partials/decide-block.php'; ?>
<?php require __DIR__ . '/../partials/footer.php'; ?>
<?php require __DIR__ . '/../partials/modals.php'; ?>
<?php require __DIR__ . '/../partials/floating-ui.php'; ?>

<noscript>
  <div>
    <img src="https://mc.yandex.ru/watch/<?= (int)\ishop\App::options('yametrika'); ?>" style="position:absolute;left:-9999px" alt="Счётчик Яндекс Метрики" width="1" height="1">
  </div>
</noscript>

<?php $curr = \ishop\App::$app->getProperty('currency'); ?>

<script<?= $usePublicAssets || in_array($controller,['Product','Category','Catalog'],true) ? ' defer' : '' ?> src="/js/traffic-source.js?v=<?= (int)filemtime(WWW . '/js/traffic-source.js') ?>"></script>
<script defer src="/js/native-widgets.js?v=<?= (int)filemtime(WWW.'/js/native-widgets.js') ?>"></script>
<script defer src="/js/lead-forms.js?v=<?= (int)filemtime(WWW . '/js/lead-forms.js') ?>"></script>
<?php if($controller==='Product'): ?>
<script type="application/json" id="product-core-assets"><?= json_encode([
    '/js/jquery-3.8.0.min.js',
    '/js/bootstrap.bundle.min.js',
    '/js/typeahead.bundle.js',
    '/js/guest-favorites.js?v='.(int)filemtime(WWW.'/js/guest-favorites.js'),
    '/js/main.js?v='.(int)filemtime(WWW.'/js/main.js'),
], JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP) ?></script>
<script defer src="/js/product-late-assets.js?v=<?= (int)filemtime(WWW.'/js/product-late-assets.js') ?>"></script>
<?php elseif($usePublicAssets || in_array($controller,['Category','Catalog'],true)): ?>
<?php if(!$usePublicAssets): ?><script defer src="/js/jquery-3.8.0.min.js"></script><?php endif; ?>
<script defer src="/js/bootstrap.bundle.min.js"></script>
<script defer src="/js/typeahead.bundle.js"></script>
<?php if(in_array($controller,['Cross','Technics'],true)): ?>
<script defer src="/js/jquery.flexslider.js"></script>
<?php endif; ?>
<?php else: ?>
<script src="/js/jquery-3.8.0.min.js"></script>
<script src="/js/bootstrap.bundle.min.js"></script>
<script src="/public/adminlte/plugins/select2/js/select2.full.min.js"></script>
<script src="/js/typeahead.bundle.js"></script>
<script defer src="/js/jquery.flexslider.js"></script>


<?php endif; ?>
<script>
window.APP_CONFIG = {
    hasSession: <?= session_id() !== '' ? 'true' : 'false' ?>,
    path: '<?= PATH ?>',
    course: <?= (float)$curr['value'] ?>,
    symboleLeft: '<?= addslashes($curr['symbol_left']) ?>',
    symboleRight: '<?= addslashes($curr['symbol_right']) ?>',
    ymId: <?= (int)\ishop\App::options('yametrika'); ?>
};
window.APP_PATH = window.APP_CONFIG.path;
</script>

<?php require __DIR__ . '/../partials/catalog-menu-shell.php'; ?>
<?php if($controller!=='Product'): ?>
<script<?= $usePublicAssets || in_array($controller,['Category','Catalog'],true) ? ' defer' : '' ?> src="/js/guest-favorites.js?v=<?= (int) @filemtime(WWW . '/js/guest-favorites.js') ?>"></script>
<?php endif; ?>
<?php if (!empty($_SESSION['ecommerce_lead_goal'])): ?>
<script type="application/json" id="ecommerce-lead-goal"><?= \app\services\Ecommerce::json($_SESSION['ecommerce_lead_goal']) ?></script>
<?php unset($_SESSION['ecommerce_lead_goal']); endif; ?>
<script defer src="/js/ecommerce.js?v=<?= (int) @filemtime(WWW . '/js/ecommerce.js') ?>"></script>
<?php if($controller!=='Product'): ?>
<script<?= $usePublicAssets || in_array($controller,['Category','Catalog'],true) ? ' defer' : '' ?> src="/js/main.js?v=<?= (int) @filemtime(WWW . '/js/main.js') ?>"></script>
<?php endif; ?>

</body>
</html>
