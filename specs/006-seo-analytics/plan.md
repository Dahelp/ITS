# План 006
## Summary
Использовать данные 005 для SEO-01, 001 и 004 для ANA-01. Общий доступ через Access. Только чтение.
## Technical Context
PHP 8.2, SQLite, PHPUnit и PHPStan. [Модель](data-model.md) · [Решения](research.md) · [Контракт](contracts/interface.md).
## Constitution Check
Конституция остаётся шаблоном. Проектные ограничения до и после проектирования — локальный стенд, синтетические данные, запрет исходящих запросов.
## Project Structure
cabinet/src/Insights/Insights.php, cabinet/bin/insights.php, cabinet/views/Insights.php. [Проверка](quickstart.md).
## Complexity Tracking
Отключение через ITS_INSIGHTS_DISABLED=1 при перезапуске. Схема хранения не меняется.
