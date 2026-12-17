# Tasks — CRM-пилот

Пути от корня репозитория. Отметки T002–T025 и T027 относятся к локальному стенду. Утверждение production-стека, сетевое подключение и пользовательская приёмка не проводились. См. [стек](../../docs/cabinet/stack.md), [проверки](../../cabinet/README.md) и [восстановление](../../docs/cabinet/restore.md). [План](plan.md) · [Интерфейс](contracts/interface.md) · [Приёмка](quickstart.md)

## Phase 1 — Setup

- [x] T001 Зафиксировать в docs/cabinet/discovery.md инвентарь маршрутов, источников, 1С, внешней CRM, URL и baseline без предположений о production.
- [x] T002 В docs/cabinet/stack.md проверить ADR-01, согласовать правила, выбрать стек и прототип UI, подготовить cabinet/composer.json и lock.

## Phase 2 — Foundation

- [x] T003 Подготовить изолированный стенд и CI в cabinet/ci/check.php с lint, анализом, audit, PHPUnit, проверкой миграций, запретом исходящих вызовов и синтетическим cabinet/bin/fixture.php.
- [x] T004 Создать миграцию cabinet/database/Core.sql и политику cabinet/src/Core/Access.php с отказом по умолчанию, привязкой сотрудников и аудитом. По data-model.md — Member.scope, Task.context, Task.owner, Task.due, Task.state, Task.version, Activity.subject, Material.task, Outbox.key.
- [x] T005 Реализовать общие переходы, обсуждения, файлы, чек-листы, уведомления, повторы доставки и выборку дня в cabinet/src/Core/Tasks.php и cabinet/src/Core/Outbox.php.
- [x] T006 Доказать в cabinet/tests/Core/IsolationTest.php восстановление стенда, разделение команд, отзыв доступа, безопасный replay и отключение отправок. Записать время восстановления в docs/cabinet/restore.md.

## Phase 3 — US1 · Сохранить обращение (P1)

FR-001, FR-002, FR-003, FR-009 · SC-001, SC-002. Независимая проверка на фикстуре. Обе формы после сбоя и повторов дают по одному номеру на намерение.

Параллельно после входа в фазу можно выполнить T007 и T008.

- [x] T007 [P] [US1] Зафиксировать ответы, ошибки и отказы доступа из contracts/interface.md в cabinet/tests/CRM/IntakeContractTest.php.
- [x] T008 [P] [US1] Подготовить независимый набор и ожидаемые результаты US1 из quickstart.md в cabinet/tests/CRM/IntakeFixture.php.
- [x] T009 [US1] Реализовать модель, ограничения и индексы проекции в cabinet/src/CRM/IntakeModel.php и необходимые изменения схемы в cabinet/database/Intake.sql. По data-model.md — Intent.key, Lead.contact, Lead.snapshot, Lead.source, Lead.team.
- [x] T010 [US1] Атомарно принять намерение, снимок, историю и outbox с обработкой гонки и потери ответа. Файл cabinet/src/CRM/IntakeService.php.
- [x] T011 [US1] Подключить приём от адаптера и очередь руководителя через cabinet/src/CRM/IntakeController.php и cabinet/views/Intake.php по contracts/interface.md.
- [x] T012 [US1] В app/controllers/UserController.php и app/controllers/ProductController.php подключить app/services/CabinetIntake.php до guard по ADR-02, проверить старый путь при выключенном флаге и отсутствие двойной записи.
- [x] T013 [US1] Проверить сценарий фазы и граничные случаи в cabinet/tests/CRM/IntakeFlowTest.php, сверить результат с quickstart.md.

## Phase 4 — US2 · Назначить и квалифицировать (P2)

FR-004, FR-005, FR-006, FR-007, FR-008, FR-011, FR-012 · SC-002, SC-003, SC-005. Независимая проверка на фикстуре. На ручном лиде назначить сотрудника, выбрать клиента, создать следующий шаг и отклонить устаревшую правку.

Параллельно после входа в фазу можно выполнить T014 и T015.

- [x] T014 [P] [US2] Зафиксировать ответы, ошибки и отказы доступа из contracts/interface.md в cabinet/tests/CRM/QualificationContractTest.php.
- [x] T015 [P] [US2] Подготовить независимый набор и ожидаемые результаты US2 из quickstart.md в cabinet/tests/CRM/QualificationFixture.php.
- [x] T016 [US2] Реализовать модель, ограничения и индексы проекции в cabinet/src/CRM/QualificationModel.php и необходимые изменения схемы в cabinet/database/Qualification.sql. По data-model.md — Lead.owner, Lead.status, Lead.version, Client.contact, Lead.client.
- [x] T017 [US2] Проверять назначение, сопоставление клиента, квалификацию с задачей, закрытие и конфликт версий. Файл cabinet/src/CRM/QualificationService.php.
- [x] T018 [US2] Подключить карточку с историей, назначением, кандидатами и задачами дня через cabinet/src/CRM/QualificationController.php и cabinet/views/Qualification.php по contracts/interface.md.
- [x] T019 [US2] Проверить сценарий фазы и граничные случаи в cabinet/tests/CRM/QualificationFlowTest.php, сверить результат с quickstart.md.

## Phase 5 — US3 · Контролировать обработку (P3)

FR-008, FR-010 · SC-004, SC-005. Независимая проверка на фикстуре. Сверить список и отчёт на 20 записях, включая совместный фильтр и три обращения с просрочкой.

Параллельно после входа в фазу можно выполнить T020 и T021.

- [x] T020 [P] [US3] Зафиксировать ответы, ошибки и отказы доступа из contracts/interface.md в cabinet/tests/CRM/ReportContractTest.php.
- [x] T021 [P] [US3] Подготовить независимый набор и ожидаемые результаты US3 из quickstart.md в cabinet/tests/CRM/ReportFixture.php.
- [x] T022 [US3] Реализовать проекцию без собственной таблицы в cabinet/src/CRM/ReportModel.php и индексы исходных таблиц в cabinet/database/Report.sql. По data-model.md — Report.range.
- [x] T023 [US3] Построить общую выборку списка, отчёта и разрешённого экспорта с подсчётом уникальных лидов. Файл cabinet/src/CRM/ReportService.php.
- [x] T024 [US3] Подключить фильтры, переход из счётчика в список и экспорт через cabinet/src/CRM/ReportController.php и cabinet/views/Report.php по contracts/interface.md.
- [x] T025 [US3] Проверить сценарий фазы и граничные случаи в cabinet/tests/CRM/ReportFlowTest.php, сверить результат с quickstart.md.

## Phase 6 — Polish

[Протокол приёмки](../../docs/cabinet/CRMAcceptance.md) · SC-002 и SC-003 ожидают измерений. [Репетиция отключения](../../docs/cabinet/CRMRollback.md).

- [ ] T026 Выполнить все SC из quickstart.md, записать фактические результаты, ошибки и замеры в docs/cabinet/CRMAcceptance.md.
- [x] T027 Отрепетировать отключение и сверку по plan.md, зафиксировать условия остановки и восстановления в docs/cabinet/CRMRollback.md.

## Dependencies & Execution Order

Внутри фазы порядок по ID, обе [P] завершаются до модели. Setup → Foundation → US1 → US2 → US3 → Polish. После T006 параллельно доступна Foundation пакета 002. Для проверки US2 и US3 можно загрузить фикстуры без вызова форм.

## Implementation Strategy

Первое демо ограничить US1. Сдать пилот после сквозной проверки всех трёх историй. При провале проверки исправить причину до сдачи.
