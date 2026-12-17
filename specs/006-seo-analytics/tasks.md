# Задачи 006
## Подготовка
- [x] T001 Сверить источники в specs/006-seo-analytics/data-model.md.
- [x] T002 Настроить командные права FR-005 в cabinet/src/Insights/Insights.php.
## Реестр
- [x] T003 [US1] Построить проекцию опубликованных версий FR-001 в cabinet/src/Insights/Insights.php.
- [x] T004 [US1] Вывести реестр в cabinet/views/Insights.php.
## Карта
- [x] T005 [US2] Реализовать правила и XML FR-002 в cabinet/src/Insights/Insights.php.
- [x] T006 [US2] Подключить сценарии и выдачу XML в cabinet/bin/insights.php.
## Аналитика
- [x] T007 [US3] Реализовать FR-003–004 в cabinet/src/Insights/Insights.php.
- [x] T008 [US3] Показать сверку и источники в cabinet/views/Insights.php.
## Проверка
- [x] T009 Проверить SC-001–003 в cabinet/tests/Insights/InsightsTest.php.
- [x] T010 Пройти HTTP-сценарий и записать результаты в docs/cabinet/InsightsAcceptance.md.
## Dependencies & Execution Order
T001 → T002 → T003 → T004 → T005 → T006 → T007 → T008 → T009 → T010. Первый контроль — чтение опубликованной версии после T003.
