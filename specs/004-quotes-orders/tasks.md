# Tasks — КП и заказы

## Phase 1 — Setup
- [x] T001 Сверить границы 003 в specs/004-quotes-orders/research.md.

## Phase 2 — Foundation
- [x] T002 Добавить права и миграцию в cabinet/database/Orders.sql. Проверять FR-006 через контекст лида.

## Phase 3 — US1 · КП P1

FR-001–002, SC-001. Две версии и одна доставка.

- [x] T003 [P] [US1] Задать проверки старой цены и прав в cabinet/tests/CRM/OrderTest.php.
- [x] T004 [P] [US1] Реализовать Quote.revision, Quote.snapshot и Quote.expires из data-model.md в cabinet/src/CRM/OrderService.php.
- [x] T005 [US1] Добавить выпуск, согласование и печать в cabinet/views/Orders.php.

## Phase 4 — US2 · Заказ P1

FR-003–004, SC-002. Один заказ при десяти повторах.

- [x] T006 [P] [US2] Проверить повторы и срок в cabinet/tests/CRM/OrderTest.php.
- [x] T007 [P] [US2] Реализовать Order.quote, Order.delivery, Order.version из data-model.md в cabinet/src/CRM/OrderService.php.
- [x] T008 [US2] Подключить заказ и поставку в cabinet/views/Orders.php.

## Phase 5 — US3 · Оплаты P2

FR-005, SC-003. Проверить нетто и независимость поставки.

- [x] T009 [P] [US3] Проверить возврат и переплату в cabinet/tests/CRM/OrderTest.php.
- [x] T010 [P] [US3] Реализовать Event.key, Event.amount из data-model.md в cabinet/src/CRM/OrderService.php.
- [x] T011 [US3] Добавить журнал и остаток в cabinet/views/Orders.php.

## Phase 6 — Polish
- [x] T012 Зафиксировать результаты в docs/cabinet/OrderAcceptance.md.

## Dependencies & Execution Order

T001 → T002 → US1 → US2 → US3 → T012. В каждой истории первые две задачи независимы, затем подключается экран.

## Implementation Strategy

Первое демо — версии и печать. Затем проверить полный путь на одной учебной сделке.
