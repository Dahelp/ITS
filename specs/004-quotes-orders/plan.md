# Implementation Plan: КП и заказы

planning/crm-spec-kit-test · [Требования](spec.md) · [Порядок](tasks.md)

## Summary

Расширить 003 отдельными документами и журналом. Сначала версия КП и согласование, затем заказ и поставка, затем оплаты.

## Technical Context

PHP 8.2, SQLite, PDO, серверные формы, PHPUnit и PHPStan. Тесты на синтетических записях двух команд. [Решения](research.md) · [Модель](data-model.md)

## Constitution Check

Конституция остаётся шаблоном. До и после проектирования применены условия программы о локальном стенде, изоляции отправок, проверках действий и истории.

## Project Structure

cabinet/src/CRM/OrderService.php, cabinet/database/Orders.sql и cabinet/views/Orders.php. [Контракт](contracts/interface.md) · [Проверка](quickstart.md)

## Complexity Tracking

Флаг ITS_ORDERS_DISABLED скрывает раздел без удаления данных. При расхождении сверить версию, заказ и сумму событий. Реальные операции за пределами стенда.
