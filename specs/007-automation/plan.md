# План 007
## Summary
Связать QualificationService, Tasks, Access и Outbox пакета 001. Обрабатывать по одной команде с локального экрана. [Решения](research.md) · [Данные](data-model.md) · [Контракт](contracts/interface.md)
## Technical Context
PHP 8.2, SQLite учебной сессии, PHPUnit и PHPStan.
## Constitution Check
Конституция остаётся шаблоном. До и после проектирования действуют условия локального пилота без фоновых процессов и исходящих сообщений.
## Project Structure
cabinet/database/Automation.sql, cabinet/src/Automation/Automation.php, cabinet/bin/automation.php, cabinet/views/Automation.php.
## Complexity Tracking
Аварийная пауза в интерфейсе. ITS_AUTOMATION_DISABLED=1 отключает модуль при запуске. Существующие назначения сохраняются, исправление через карточку. [Проверки](quickstart.md).
