# Tasks — Стратегия продвижения

Пути от корня репозитория. Отметки относятся к локальному пилоту. Веб-формы собраны в cabinet/bin/strategy.php, проверки и фикстуры в cabinet/tests/Strategy/StrategyTest.php и GraphFixture.php. Предлагаемые пути ниже отражают исходный план. [Результаты и оставшиеся проверки](../../docs/cabinet/StrategyAcceptance.md) · [Отключение](../../docs/cabinet/StrategyRollback.md). [План](plan.md) · [Интерфейс](contracts/interface.md) · [Приёмка](quickstart.md)

## Phase 1 — Setup

- [x] T001 Собрать docs/strategy/registry.md из §16 и остальных пунктов программы с постоянными ID, ссылками и семью стартовыми инициативами.
- [x] T002 Описать в docs/strategy/prototype.md проверку трёх представлений, календаря и карточки, оценить P1 и P2 отдельно.

## Phase 2 — Foundation

- [x] T003 После 001/T006 связать проектные разрешения с Core в cabinet/src/Strategy/Policy.php. По data-model.md — Project.team.
- [x] T004 Добавить в cabinet/bin/fixture.php режим strategy с двумя командами, часами и закрытыми объектами CMS, проверок и спецификаций.

## Phase 3 — US1 · План и зависимости (P1)

FR-001 · STR-01, STR-02 · SC-001. Независимая проверка на фикстуре. Для цели и инициативы создать A → B → C. Доступна только A. Попытка связать C → A отклоняется. После приёмки A доступна B лишь с начала её окна.

Параллельно после входа в фазу можно выполнить T005 и T006.

- [x] T005 [P] [US1] Зафиксировать ответы, ошибки и отказы доступа из contracts/interface.md в cabinet/tests/Strategy/GraphContractTest.php.
- [x] T006 [P] [US1] Подготовить независимый набор и ожидаемые результаты US1 из quickstart.md в cabinet/tests/Strategy/GraphFixture.php.
- [x] T007 [US1] Реализовать модель, ограничения и индексы проекции в cabinet/src/Strategy/GraphModel.php и необходимые изменения схемы в cabinet/database/Graph.sql. По data-model.md — Goal.period, Initiative.goals, Work.task, Edge.pair, Work.window.
- [x] T008 [US1] Сериализовать проверку циклов, окна, отмену и пересчёт готовности при изменении графа. Файл cabinet/src/Strategy/GraphService.php.
- [x] T009 [US1] Подключить редактор целей, инициатив и зависимостей через cabinet/src/Strategy/GraphController.php и cabinet/views/Graph.php по contracts/interface.md.
- [x] T010 [US1] Проверить сценарий фазы и граничные случаи в cabinet/tests/Strategy/GraphFlowTest.php, сверить результат с quickstart.md.

## Phase 4 — US2 · Мой день и материалы (P1)

FR-002 · STR-03 · SC-001. Независимая проверка на фикстуре. По одному фильтру сравнить таблицу, календарь и kanban. В «Мой день» разделить свои доступные, заблокированные и просроченные. Открыть страницу CMS, проверку и спецификацию. Скрытый материал недоступен даже по прямой ссылке.

Параллельно после входа в фазу можно выполнить T011 и T012.

- [x] T011 [P] [US2] Зафиксировать ответы, ошибки и отказы доступа из contracts/interface.md в cabinet/tests/Strategy/WorkspaceContractTest.php.
- [x] T012 [P] [US2] Подготовить независимый набор и ожидаемые результаты US2 из quickstart.md в cabinet/tests/Strategy/WorkspaceFixture.php.
- [x] T013 [US2] Реализовать модель, ограничения и индексы проекции в cabinet/src/Strategy/WorkspaceModel.php и необходимые изменения схемы в cabinet/database/Workspace.sql. По data-model.md — Link.target, View.owner.
- [x] T014 [US2] Применять права к поиску, файлам, ссылкам, напоминаниям, экспорту и массовому preview/apply. Файл cabinet/src/Strategy/WorkspaceService.php.
- [x] T015 [US2] Подключить Мой день, фильтры, таблицу, kanban, календарь и карточку материалов через cabinet/src/Strategy/WorkspaceController.php и cabinet/views/Workspace.php по contracts/interface.md.
- [x] T016 [US2] Проверить сценарий фазы и граничные случаи в cabinet/tests/Strategy/WorkspaceFlowTest.php, сверить результат с quickstart.md.

## Phase 5 — US3 · Приёмка результата (P1)

FR-003 · STR-04 · SC-002. Независимая проверка на фикстуре. Без доказательства отправка отклоняется. С отчётом проверяющий возвращает на доработку, затем принимает. Повторное открытие сохраняет обе проверки и изменения срока. Показатель не меняется.

Параллельно после входа в фазу можно выполнить T017 и T018.

- [x] T017 [P] [US3] Зафиксировать ответы, ошибки и отказы доступа из contracts/interface.md в cabinet/tests/Strategy/ReviewContractTest.php.
- [x] T018 [P] [US3] Подготовить независимый набор и ожидаемые результаты US3 из quickstart.md в cabinet/tests/Strategy/ReviewFixture.php.
- [x] T019 [US3] Реализовать модель, ограничения и индексы проекции в cabinet/src/Strategy/ReviewModel.php и необходимые изменения схемы в cabinet/database/Review.sql. По data-model.md — Review.evidence, Review.decision.
- [x] T020 [US3] Проверять доказательство, автора, самопроверку, возврат, приёмку и повторное открытие с историей. Файл cabinet/src/Strategy/ReviewService.php.
- [x] T021 [US3] Подключить форму отправки и журнал решений через cabinet/src/Strategy/ReviewController.php и cabinet/views/Review.php по contracts/interface.md.
- [x] T022 [US3] Проверить сценарий фазы и граничные случаи в cabinet/tests/Strategy/ReviewFlowTest.php, сверить результат с quickstart.md.

## Phase 6 — US4 · Перенос программы (P1)

FR-004 · STR-06 · SC-003. Независимая проверка на фикстуре. Загрузить одну версию дважды, затем новую после ручной правки. Дублей нет, конфликт виден до применения, неизвестные сроки и исполнители пусты.

Параллельно после входа в фазу можно выполнить T023 и T024.

- [x] T023 [P] [US4] Зафиксировать ответы, ошибки и отказы доступа из contracts/interface.md в cabinet/tests/Strategy/ImportContractTest.php.
- [x] T024 [P] [US4] Подготовить независимый набор и ожидаемые результаты US4 из quickstart.md в cabinet/tests/Strategy/ImportFixture.php.
- [x] T025 [US4] Реализовать модель, ограничения и индексы проекции в cabinet/src/Strategy/ImportModel.php и необходимые изменения схемы в cabinet/database/Import.sql. По data-model.md — Origin.key.
- [ ] T026 [US4] Сверять три версии по полям, применять подтверждённый пакет идемпотентно и сохранять журнал отката. Файл cabinet/src/Strategy/ImportService.php.
- [ ] T027 [US4] Подключить предпросмотр с выбором конфликтов и итогом пакета через cabinet/src/Strategy/ImportController.php и cabinet/views/Import.php по contracts/interface.md.
- [x] T028 [US4] Проверить сценарий фазы и граничные случаи в cabinet/tests/Strategy/ImportFlowTest.php, сверить результат с quickstart.md.

## Phase 7 — US5 · Недельный эффект (P2)

FR-005 · STR-05 · SC-004. Независимая проверка на фикстуре. При пропуске показать «Нет данных». Ввести недельное значение, исправить его и увидеть обе версии, источник, свежесть и отметку о смене фильтра на графике и в отчёте.

Параллельно после входа в фазу можно выполнить T029 и T030.

- [x] T029 [P] [US5] Зафиксировать ответы, ошибки и отказы доступа из contracts/interface.md в cabinet/tests/Strategy/MetricsContractTest.php.
- [x] T030 [P] [US5] Подготовить независимый набор и ожидаемые результаты US5 из quickstart.md в cabinet/tests/Strategy/MetricsFixture.php.
- [x] T031 [US5] Реализовать модель, ограничения и индексы проекции в cabinet/src/Strategy/MetricsModel.php и необходимые изменения схемы в cabinet/database/Metrics.sql. По data-model.md — Metric.week, Metric.value.
- [x] T032 [US5] Считать недельные границы и разницу с baseline, хранить ревизии и исключать несопоставимые периоды. Файл cabinet/src/Strategy/MetricsService.php.
- [x] T033 [US5] Подключить отчёт и график с источником, свежестью и разрывами через cabinet/src/Strategy/MetricsController.php и cabinet/views/Metrics.php по contracts/interface.md.
- [x] T034 [US5] Проверить сценарий фазы и граничные случаи в cabinet/tests/Strategy/MetricsFlowTest.php, сверить результат с quickstart.md.

## Phase 8 — US6 · Регулярная работа (P2)

FR-006 · STR-07 · SC-003. Независимая проверка на фикстуре. Дважды запустить один период и дважды зарегистрировать одинаковый сбой. Получить одну задачу и одну проблему. При восстановлении показать предложение закрытия до проверки.

Параллельно после входа в фазу можно выполнить T035 и T036.

- [x] T035 [P] [US6] Зафиксировать ответы, ошибки и отказы доступа из contracts/interface.md в cabinet/tests/Strategy/RecurrenceContractTest.php.
- [x] T036 [P] [US6] Подготовить независимый набор и ожидаемые результаты US6 из quickstart.md в cabinet/tests/Strategy/RecurrenceFixture.php.
- [x] T037 [US6] Реализовать модель, ограничения и индексы проекции в cabinet/src/Strategy/RecurrenceModel.php и необходимые изменения схемы в cabinet/database/Recurrence.sql. По data-model.md — Occurrence.key, Issue.fingerprint.
- [x] T038 [US6] Создавать задания по периоду и обновлять проблему по fingerprint без автоматического закрытия. Файл cabinet/src/Strategy/RecurrenceService.php.
- [x] T039 [US6] Подключить ручной запуск tick/observe и очередь предложений проверки через cabinet/src/Strategy/RecurrenceController.php и cabinet/views/Recurrence.php по contracts/interface.md.
- [x] T040 [US6] Проверить сценарий фазы и граничные случаи в cabinet/tests/Strategy/RecurrenceFlowTest.php, сверить результат с quickstart.md.

## Phase 9 — Polish

- [ ] T041 Выполнить все SC из quickstart.md, записать фактические результаты, ошибки и замеры в docs/cabinet/StrategyAcceptance.md.
- [ ] T042 Отрепетировать отключение и сверку по plan.md, зафиксировать условия остановки и восстановления в docs/cabinet/StrategyRollback.md.

## Dependencies & Execution Order

Внутри фазы порядок по ID, обе [P] завершаются до модели. Setup и 001/T006 → Foundation → US1 → US2 → US3 → US4 → US5 и US6 → Polish. Порядок P1 выбран для последовательной приёмки. US4 можно начать после US1 на фикстурах. US5 и US6 независимы после P1.

## Implementation Strategy

Сначала показать граф на трёх задачах. Принимать P1 после US1–4, P2 после US5–6. При провале проверки исправить причину до сдачи.
