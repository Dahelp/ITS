# План 005 · каталог и CMS
## Summary
Встроить в кабинет отдельный маршрут и учебную витрину. Зависимость от Store и Access пакета 001. Заказы и стратегия не меняют карточки.
## Technical Context
PHP 8.2, SQLite в сессии демо, серверные формы с CSRF, PHPUnit и PHPStan. [Модель](data-model.md) · [Контракт](contracts/interface.md) · [Решения](research.md).
## Constitution Check
Конституция остаётся шаблоном. Рабочие условия до и после проектирования — только учебная база, запрет внешней публикации, контроль доступа и отката.
## Project Structure
cabinet/database/Catalog.sql, cabinet/src/Catalog/Catalog.php, cabinet/bin/catalog.php и cabinet/views/Catalog.php.
## Complexity Tracking
Предварительный срез CMS-01 и CAT-01. Перед подключением настоящего каталога нужны инвентаризация URL, согласование владельцев и отдельные испытания. [Проверка](quickstart.md).
