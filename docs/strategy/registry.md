# Стратегия продвижения · реестр программы ITS

002/T001 · [Зафиксированный master-план](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md) · [Правила импорта](../../specs/002-promotion-strategy/research.md)

Начальное состояние всех пунктов — backlog. Владелец, срок, бюджет, baseline и целевые цифры пока неизвестны. Привязка к инициативам и критерии ниже предложены для обсуждения. P0–P3 показывают очередь программы. Для P0 сохранить исходный приоритет отдельно и предлагать P1 в Work с пометкой «до пилота». Для пунктов без приоритета оставить выбор до подтверждения импорта.

## Семь инициатив из [§16](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L206-L237)

| ID | Инициатива | Как проверить результат |
|---|---|---|
| I01 | Корректность измерений | Сверить события и лиды за одну неделю, показать расхождения и unknown |
| I02 | Устранение потерь лидов | Проследить каждое намерение до номера и назначения |
| I03 | Качество каталога | Сопоставить обязательные поля и владельцев на выборке SKU |
| I04 | Полезные SEO-посадочные | Проверить канонические URL и квалифицированные обращения по ним |
| I05 | Редактор сайта | Редактор публикует и откатывает контрольную страницу |
| I06 | Единая CRM | Пройти цепочку от обращения до отчёта, отдельно принять проектные задачи |
| I07 | Устойчивость 1С/Avito | При имитации сбоя видна свежесть, после повтора нет дублей |

## Исходные задания

| ID | Инициатива | Очередь и источник | Работа |
|---|---|---|---|
| SYS-01 | I07 | [P0](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L164) | Проверить восстановление копии |
| SEC-01 | I06 | [P0](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L164) | Проверить запросы, CSRF и права на объекты |
| DATA-01 | I06 | [P0](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L164) | Составить карту legacy ID и связей |
| CRM-01 | I02 | [P0](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L164) | Принять обращения без дублей |
| CRM-02 | I02 | [P0](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L164) | Назначить менеджера и следующий шаг |
| INT-01 | I07 | [P0](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L164) | Отслеживать сбои и свежесть 1С и Avito |
| OPS-01 | I07 | [P0](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L164) | Изолировать staging и отключить отправки |
| CRM-03 | I06 | [P1](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L166) | Показать карточку и хронологию |
| CRM-04 | I06 | [P1](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L166) | Сохранить историю этапов сделки |
| CRM-05 | I06 | [P1](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L166) | Версионировать коммерческие предложения |
| CRM-06 | I06 | [P1](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L166) | Разделить заказ и платёжный статус |
| CMS-01 | I05 | [P1](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L166) | Проверить предпросмотр, публикацию и откат |
| CAT-01 | I03 | [P1](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L166) | Назначить владельцев полей каталога |
| SEO-01 | I04 | [P1](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L166) | Сверить URL и sitemap |
| ANA-01 | I01 | [P1](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L166) | Сверить события с обращениями |
| IAM-01 | I06 | [P1](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L166) | Разграничить экспорт и вести журнал |
| SEO-02 | I04 | [P2](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L168) | Управлять посадочными страницами |
| ANA-02 | I01 | [P2](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L168) | Подключить кабинеты провайдеров |
| AUT-01 | I02 | [P2](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L168) | Настроить SLA и назначение |
| AUT-02 | I07 | [P2](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L168) | Проверить повторы и очередь ошибок |
| CMS-02 | I05 | [P2](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L168) | Собрать редактор блоков |
| CRM-07 | I06 | [P2](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L168) | Связать коммуникации с клиентами |
| REP-01 | I01 | [P2](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L168) | Подготовить когортные и финансовые отчёты |
| FUT-01 | I01 | [P3](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L170) | Расширить прогнозирование |
| FUT-02 | I06 | [P3](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L170) | Предлагать менеджеру следующий шаг |
| FUT-03 | I06 | [P3](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L170) | Проверить цепочки удержания |
| FUT-04 | I05 | [P3](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L170) | Провести эксперименты с контентом |
| FUT-05 | I06 | [P3](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L170) | Добавить поиск по базе знаний |
| STR-01 | I06 | [P1](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L237) | Связать цели и инициативы |
| STR-02 | I06 | [P1](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L237) | Подключить общее ядро задач и зависимости |
| STR-03 | I06 | [P1](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L237) | Собрать Мой день, таблицу и kanban |
| STR-04 | I06 | [P1](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L237) | Проверить результат по доказательствам |
| STR-05 | I01 | [P2](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L237) | Вести недельные отчёты и историю измерений |
| STR-06 | I06 | [P1](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L237) | Импортировать реестр программы |
| STR-07 | I07 | [P2](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L237) | Создавать регулярные задания и проблемы проверок |
| RET-01 | I06 | [§17](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L243) | Инвентаризировать ресурсы старой CRM |
| RET-02 | I06 | [§17](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L243) | Проверить восстановление, перенос и сверку |
| RET-03 | I06 | [§17](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L243) | Перевести старую систему в чтение после замены сценариев |
| RET-04 | I06 | [§17](https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L243) | Подготовить отдельное решение по перечню удаляемых ресурсов |

## Связи и проверка импорта

Идентификаторы I, FUT и RET присвоены в реестре ненумерованным элементам. Сохранять их при изменении текста. Ключ в проекте — CRM-MASTER-PLAN.md и ID. Commit хранить как версию. Строки с одинаковым названием и разными ID не объединять. Ссылки на задачи Spec Kit хранить как детализацию исходной строки.

- OPS-01, SYS-01 и SEC-01 входят в основание 001/T003–T006. STR-02 ссылается на него и добавляет граф проекта. CRM-01 → CRM-02 проверяются по [001](../../specs/001-crm-lead-intake/tasks.md).
- STR-01 и STR-02 → STR-03 → STR-04. STR-06 использует реестр и модель STR-01. После P1 отдельно проверяются STR-05 и STR-07 по [002](../../specs/002-promotion-strategy/tasks.md).
- RET-01 → RET-02 → RET-03 → RET-04. Последний пункт требует данных наблюдения, проверенного отката и отдельного решения. Импорт ничего не отключает.

Сначала просмотреть 7 инициатив и 39 заданий. Поскольку у инициатив обязательна цель, до применения выбрать существующую цель проекта либо создать согласованную. Без неё оставить пакет в предпросмотре. На тестовой цели после применения получить 46 объектов, при повторе — 46 пропусков. Изменить локально текст CRM-01 и отдельно входную редакцию того же поля. Ожидать один конфликт без потери правки. Удаление строки из источника не удаляет работу.
