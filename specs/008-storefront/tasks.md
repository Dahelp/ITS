# Задачи 008
## Подготовка
- [x] T001 Сверить границы в specs/008-storefront/research.md.
## Инвентаризация
- [x] T002 [US1] Реализовать FR-001 и проверку доступа в cabinet/src/Storefront/Audit.php.
- [x] T003 [US1] Вывести группы и строки в cabinet/views/Storefront.php.
## Карточки
- [x] T004 [US2] Извлечь опубликованную разметку в cabinet/bin/storefront.php.
- [x] T005 [US2] Проверить FR-002 через DOM в cabinet/src/Storefront/Audit.php.
## Снимки
- [x] T006 [US3] Проверить структуру и карту FR-003 в cabinet/src/Storefront/Comparison.php.
- [x] T007 [US3] Сверить FR-004 в cabinet/src/Storefront/Comparison.php.
- [x] T008 [US3] Подключить отчёт и FR-005 в cabinet/bin/demo.php и cabinet/views/Storefront.php.
## Проверки
- [x] T009 Покрыть SC-001–003 в cabinet/tests/Storefront/StorefrontTest.php.
- [x] T010 Пройти HTTP и зафиксировать ограничения в docs/cabinet/StorefrontAcceptance.md.
## Dependencies & Execution Order
T001 → T002 → T003 → T004 → T005 → T006 → T007 → T008 → T009 → T010. Первый контроль после T003 — состав реестра.
