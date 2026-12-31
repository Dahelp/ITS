# Карта проекта: проверенный участок аналитики

Базовый ecommerce/runtime проверен и опубликован 31.12.2026, ревизия `bfcbd9bdc60ee299fba827b842ef05f4c4fe743f`, workflow 53024741012. Первоначальный HEAD основного дерева: `54fad5308c699b448e8b3214bee4534f534f8a15`.
Исходный master первого выпуска: `1edeaaba2dd2e981d6093742df0611fb06a740ad` (историческая база). Текущий проверенный JS-runtime: `acfc2b841067e6e2453bf143cb893bd3763aaf32`, 01.01.2027, workflow 53054436294.
Это частичная карта по исходникам, семантический индекс не создавался. В рабочем дереве есть многочисленные посторонние изменения; они не входят в задачу.

- PHP MVC: `app/controllers`, `app/models`, шаблоны `app/views/itscenter`; автозагрузка PSR-4 в `composer.json`, ядро `vendor/ishop/core`.
- [Корзина и оформление](../app/controllers/CartController.php): серверная сессия, AJAX HTML-фрагменты, транзакция создания заказа, `/cart/complete`, POST `/cart/ecommerce-claim`.
- [Модель корзины](../app/models/Cart.php): SKU/модификации, строки комплектов, промо, пересчёт количества и цен. [Order](../app/models/Order.php) сохраняет состав из серверной корзины.
- [Серверная аналитика](../app/services/Ecommerce.php): разрешённые поля, разницы подтверждённых состояний, неизменяемый снимок покупки, одноразовая выдача под блокировкой сессии.
- [Клиентская аналитика](../public/js/ecommerce.js): согласие, `dataLayer`, размеры пакетов, IntersectionObserver, контекст перехода, цели, получение покупки. [main.js](../public/js/main.js) подключает подтверждения AJAX и этапы оформления.
- Общая карточка товара: [card.php](../app/widgets/product/card.php); адаптер комплекта: [Complete.php](../app/widgets/complete/Complete.php). Карточки товара и комплекта имеют отдельные данные `detail` в соответствующих `view.php`.
- [LeadForm](../app/services/LeadForm.php): подтверждение сохранённой заявки; быстрый заказ является заявкой, а не покупкой. Содержимое форм в аналитику не передаётся.
- Границы: [SessionPolicy](../app/services/SessionPolicy.php), [HtmlPageCache](../app/services/HtmlPageCache.php), [CheckoutPayment](../app/services/CheckoutPayment.php), [CheckoutAccount](../app/services/CheckoutAccount.php). `/cart/*` требует сессию; покупка выдаётся только в исходной сессии по непубличному проверяемому значению.
- Проверки: `tests/EcommerceTest.php`, `tests/EcommerceTest.cjs`, `tests/EcommerceClaimTest.php`, `tests/EcommerceClaimTest.cjs`, существующие тесты корзины/оформления/заявок/избранного.
- [Карта событий и ограничения](metrika-ecommerce.md), [отчёт безопасности](ecommerce-security-report.md), [правила публикации](deployment-protection.md).

При следующем update сверять HEAD/master, diff и перечисленные исходники; эта карта не описывает остальные административные и интеграционные модули.

## Согласованное исправление безопасности

Кандидат в отдельном worktree на master 1edeaaba2: AdminActionSecurity (CSRF/пути), AdminCrossImport (параметры/транзакция), SafeRemoteFile (DNS/IP/TLS/XML), mail/SwiftCompatibility (Symfony Mailer), CronController и Cron/rss-content (CLI-only). PHP-зависимости требуют PHP 8.2.

Публичный layout использует jQuery 3.8.0; PDFMake/шрифты 0.2.23 закреплены в .github/security-ecommerce/frontend-assets.json. Нативный ecommerce.js подключён и при отложенной загрузке Product.

Ограниченный пакет, preflight, backup/rollback: .github/security-ecommerce. Режим audit|publish изолирован в существующем защищённом deploy-beget.yml. Основное дерево с пользовательскими изменениями не заменялось.

Update выпуска: установщик сравнивает версии/source/dist refs и сохраняет неизменённые пакеты вместе с локальными patch/config; переносит live-права, проверяет владельца. health-check.cjs проверяет HEAD трёх фиксированных страниц; workflow вызывает приватный rollback.php при неуспехе. SecurityReleaseTest/HealthTest покрывают эти границы. Первый неуспешный HTTP-выпуск откачен; окончательная версия опубликована 22:24:04 МСК после успешного web preflight и HTTP-приёмки.

Проверка хостинга: stage находится в закрытом site/tmp; права app/vendor наследуются от live. web-preflight-template.php принимает GET с одноразовым случайным секретом в заголовке (SHA256 в файле), expiry 120s, без bootstrap/БД; web-preflight.php создаёт/удаляет файл и обращается только к фиксированному HTTPS origin. Workflow включает эту проверку до первого изменения рабочих файлов. Второй HTTP-выпуск автоматически откачен. Окончательный bfcbd9bdc опубликован; web preflight, HEAD трёх страниц и браузерное подключение jQuery/ecommerce подтверждены, JS-ошибок нет.

## Навигационные цели корзины и поиска

main.js: navigateSearch и openCart отмечают подтверждённое намерение; ecommerce.js: navigationGoal и одноразовый flushNavigation передают только goal/path/at через sessionStorage (TTL 30s), проверяют согласие/маршрут/историю и ждут поздний ym. Товарные события неизменны. Проверки: EcommerceNavigationTest.cjs, CartSearchBrowserTest.mjs, CartSearchReleaseTest.cjs. Ограниченный выпуск двух JS: .github/cart-search и navigation_* режимы защищённого workflow. [Отчёт](cart-search-release.md); G-05 отчётов Метрики остаётся открытой до фактического подтверждения.

Навигационный runtime acfc2b841 опубликован 01.01.2027 02:19:36 МСК через workflow 53054436294 (2 JS). Серверный audit без записей, публичные хеши/HTTP и 14 production-проверок вызовов успешны; локально 62 браузерных сценария и связанные регрессии. Сквозная G-05 открыта из-за ERR_CONNECTION_CLOSED загрузки tag.js и отсутствия подтверждения отчётов.
