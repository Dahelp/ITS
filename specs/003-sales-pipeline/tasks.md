# Tasks — Клиенты и сделки

## Phase 1 — Setup
- [x] T001 Проверить зависимости 001 и описать границы в specs/003-sales-pipeline/research.md.

## Phase 2 — Foundation
- [x] T002 Подключить локальную миграцию cabinet/database/Sales.sql в cabinet/bin/demo.php и cabinet/tests/CRM/SalesTest.php.

## Phase 3 — US1 · Клиенты P1

FR-001–002, SC-001. Проверить карточку одним сотрудником и отказ другим.

- [x] T003 [P] [US1] Задать тесты команд, общего телефона и маскирования в cabinet/tests/CRM/SalesTest.php.
- [x] T004 [P] [US1] Добавить Client.profile из data-model.md в cabinet/database/Sales.sql.
- [x] T005 [US1] Ограничить список и историю видимыми лидами в cabinet/src/CRM/SalesService.php и отобразить в cabinet/views/Sales.php.

## Phase 4 — US2 · Сделка P1

FR-003–004, SC-002. Проверить повтор на одной открытой задаче.

- [x] T006 [P] [US2] Проверить повтор и передачу в cabinet/tests/CRM/SalesTest.php.
- [x] T007 [P] [US2] Задать ограничения Deal.lead, Deal.amount, Deal.probability из data-model.md в cabinet/database/Sales.sql.
- [x] T008 [US2] Добавить создание сделки в cabinet/src/CRM/SalesService.php и форму в cabinet/views/Sales.php.

## Phase 5 — US3 · Воронка P2

FR-005–006, SC-003. Сверить три сделки и конфликт версий.

- [x] T009 [P] [US3] Закрепить контрольную сводку и отказ при конфликте в cabinet/tests/CRM/SalesTest.php.
- [x] T010 [P] [US3] Реализовать Deal.stage, Deal.version и Event.sequence из data-model.md в cabinet/database/Sales.sql.
- [x] T011 [US3] Реализовать смену этапа и агрегаты в cabinet/src/CRM/SalesService.php и cabinet/views/Sales.php.

## Phase 6 — Polish
- [x] T012 Зафиксировать проверки и границы в docs/cabinet/SalesAcceptance.md.

## Dependencies & Execution Order

T001 → T002 → US1 → US2 → US3 → T012. В каждой истории параллельно выполняются тест и схема. Следующая задача зависит от обоих.

## Implementation Strategy

Первое демо — US1, затем создание сделки, затем сводка на одной команде.
