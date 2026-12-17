# Задачи 005
## Подготовка
- [x] T001 Описать владельцев в specs/005-catalog-cms/data-model.md.
- [x] T002 Создать таблицы и права в cabinet/database/Catalog.sql.
## US1 · Редактор
- [x] T003 [US1] Реализовать FR-001–002 и проверку версии в cabinet/src/Catalog/Catalog.php.
- [x] T004 [US1] Подключить редактор и просмотр в cabinet/bin/catalog.php и cabinet/views/Catalog.php.
## US2 · Выпуск
- [x] T005 [US2] Ограничить согласование и выпуск по сроку в cabinet/src/Catalog/Catalog.php (FR-003).
- [x] T006 [US2] Добавить управление сроком и выпуском в cabinet/views/Catalog.php.
## US3 · Восстановление
- [x] T007 [US3] Реализовать журнал, архив и откат в cabinet/src/Catalog/Catalog.php (FR-004).
- [x] T008 [US3] Показать историю и восстановление в cabinet/views/Catalog.php.
## Проверки
- [x] T009 Проверить SC-001–003 в cabinet/tests/Catalog/CatalogTest.php.
- [x] T010 Сверить HTTP и записать результаты в docs/cabinet/CatalogAcceptance.md.
## Dependencies & Execution Order
Выполнять последовательно T001 → T010. Первый проверяемый результат после T004 — черновик без изменения витрины.
