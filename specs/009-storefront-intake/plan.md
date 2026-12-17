# План 009
## Summary
Связать Catalog 005 с IntakeService 001. Проверить в 006 и 008. [Решения](research.md) · [Модель](data-model.md) · [Контракт](contracts/interface.md)
## Technical Context
PHP 8.2, SQLite, PHP-сессия, DOM, PHPUnit и PHPStan.
## Constitution Check
Конституция остаётся шаблоном. Условия до и после проектирования — локальный сервер, синтетические данные, запрет внешних отправок.
## Project Structure
cabinet/src/Storefront/Checkout.php, cabinet/bin/checkout.php, cabinet/views/Product.php и проверки 008.
## Complexity Tracking
ITS_CHECKOUT_DISABLED=1 при перезапуске закрывает операции. Существующие обращения остаются в базе. [Проверка](quickstart.md).
