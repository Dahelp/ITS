# Гостевая корзина и публичный кэш — 02.12.2026

Исправлено создание PHP-сессии автоматическим `/cart/show` у чистого гостя.
Ранее этот запрос устанавливал PHPSESSID, после чего следующая категория
получала BYPASS и `private, no-store`.

## Изменения

- `watches.php` передаёт булевый `APP_CONFIG.hasSession` без идентификатора сессии.
- `main.js` автоматически синхронизирует корзину только при существующей сессии.
- `SessionPolicy.php` и `CartController.php` возвращают пустое состояние корзины
  для гостевого GET/HEAD `/cart/show` без запуска сессии. Это защищает и старый JS.
- Добавление товара, существующие сессии, POST и подготовка формы сохраняют
  прежний путь. Приватные ответы корзины остаются `private, no-store`.

## Проверки

Сначала локально прошли SessionPolicyTest, GuestCartReadTest, LazySessionHttpTest,
HtmlPageCacheHttpTest, CartQuantityTest, CartStateTest, CartClearTest,
CartResponseTest, PHP/JS syntax checks и проверка установщика с откатом.

Изолированный Chrome CLI прошёл одинаковый сценарий локально и на боевом сайте:

1. Две категории на мобильном viewport: нет автоматического `/cart/show`,
   нет PHPSESSID, `hasSession=false`.
2. Принудительный запрос, имитирующий старый JS: 200, пустая корзина,
   без создания PHPSESSID. Повтор категории: HIT, без `no-store`.
3. На desktop viewport: добавление товара создаёт сессию; корзина восстанавливается
   на другой категории; количество меняется 1 → 2 → 1.
4. `/cart/view`: BYPASS и `private, no-store`; очистка собственной тестовой корзины.
5. Новый независимый гость получает HIT с пустой корзиной без PHPSESSID.

Ошибок JavaScript нет. Заказы, заявки и письма не отправлялись.
После выкладки внешние LazySessionHttpTest и HtmlPageCacheHttpTest также прошли.

## Выкладка и свидетельства

Commit: `227d37e890ec9806dc363542ef3702abeab0d1a4`.
[Штатная выкладка 46830530987](https://github.com/Dahelp/ITS/actions/runs/46830530987):
success, 4 runtime-файла, резервная копия, smoke passed, database_changed=false.

Подробные локальные артефакты: `tmp/cart-guest-fix/browser-local.json`,
`browser-production.json`, `session-production.json`, `cache-production.json`,
`release/receipt.json` в той же папке. Cookie и идентификаторы сессий не публикуются.

Redis не подключался: эта ошибка устраняется без платного сервиса.
Существующие пользовательские сессии намеренно остаются приватными.
Эта проверка не доказывает выполнение остальных целей PSI/CrUX или восстановление индексации.
