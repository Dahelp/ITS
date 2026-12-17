# Задачи 010
## Подготовка
- [x] T001 Описать охват в specs/010-dashboard/data-model.md.
## Действия
- [x] T002 [US1] Проверить права FR-001 в cabinet/src/Dashboard/Overview.php.
- [x] T003 [US1] Собрать списки задач FR-002 в cabinet/src/Dashboard/Overview.php.
- [x] T004 [US1] Подключить маршрут и смену роли в cabinet/bin/demo.php.
## Продажи
- [x] T005 [US2] Сверить стадии и нетто FR-003 в cabinet/src/Dashboard/Overview.php.
- [x] T006 [US2] Добавить переходы к выборкам в cabinet/views/Report.php.
## Проект и сайт
- [x] T007 [US3] Собрать статусы и показатели FR-004 в cabinet/src/Dashboard/Overview.php.
- [x] T008 [US3] Вывести сводку FR-005 в cabinet/views/Dashboard.php.
## Проверка
- [x] T009 Проверить SC-001–003 в cabinet/tests/Dashboard/OverviewTest.php.
- [x] T010 Пройти HTTP и зафиксировать результаты в docs/cabinet/DashboardAcceptance.md.
## Dependencies & Execution Order
T001 → T002 → T003 → T004 → T005 → T006 → T007 → T008 → T009 → T010. Первый контроль после T003 — права на записи.
