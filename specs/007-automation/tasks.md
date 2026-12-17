# Задачи 007
## Основа
- [x] T001 Сверить источники в specs/007-automation/data-model.md.
- [x] T002 Добавить команды и журнал в cabinet/database/Automation.sql.
- [x] T003 Разделить выборки в cabinet/src/Core/Outbox.php (FR-005).
## Назначение
- [x] T004 [US1] Настроить права и снимок в cabinet/src/Automation/Automation.php (FR-001).
- [x] T005 [US1] Связать назначение и первый шаг в cabinet/src/Automation/Automation.php (FR-002).
## Сроки
- [x] T006 [US2] Проверять просрочку и фиксировать напоминание в cabinet/src/Automation/Automation.php (FR-003).
- [x] T007 [US2] Вывести напоминание в cabinet/views/Report.php.
## Восстановление
- [x] T008 [US3] Реализовать остановку, лимит и повторы в cabinet/src/Automation/Automation.php (FR-004–005).
- [x] T009 [US3] Подключить управление в cabinet/bin/automation.php и cabinet/views/Automation.php.
## Проверки
- [x] T010 Проверить SC-001–003 в cabinet/tests/Automation/AutomationTest.php.
- [x] T011 Пройти HTTP и записать результаты в docs/cabinet/AutomationAcceptance.md.
## Dependencies & Execution Order
T001 → T002 → T003 → T004 → T005 → T006 → T007 → T008 → T009 → T010 → T011. Контрольная точка после T005 — одно назначение с задачей.
