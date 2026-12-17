# План 008
## Summary
Инвентаризация config/routes.php, контроль шаблона 005 и сверка снимков. Учитывать noindex и правила 006. [Решения](research.md) · [Данные](data-model.md) · [Контракт](contracts/interface.md)
## Technical Context
PHP 8.2, DOM с LIBXML_NONET, SQLite учебной сессии, PHPUnit и PHPStan.
## Constitution Check
Конституция остаётся шаблоном. Условия до и после проектирования — чтение исходников без исполнения legacy, изоляция сети, запрет переключения.
## Project Structure
cabinet/src/Storefront, cabinet/bin/storefront.php, cabinet/views/Storefront.php.
## Complexity Tracking
ITS_STOREFRONT_DISABLED=1 скрывает экран после перезапуска. Нет миграций и записей в CRM. [Проверки и остановка](quickstart.md).
