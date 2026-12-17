# Задачи 009
## Основа
- [x] T001 Зафиксировать границы в specs/009-storefront-intake/research.md.
## Адрес
- [x] T002 [US1] Реализовать FR-001 в cabinet/views/Product.php.
- [x] T003 [US1] Уточнить аудит FR-005 в cabinet/src/Storefront/Audit.php.
## Заявка
- [x] T004 [US2] Реализовать FR-002–003 в cabinet/src/Storefront/Checkout.php.
- [x] T005 [US2] Подключить форму в cabinet/bin/checkout.php и cabinet/views/Product.php.
- [x] T006 [US2] Показать снимок товара в cabinet/views/Qualification.php.
## Корзина
- [x] T007 [US3] Реализовать FR-004 в cabinet/src/Storefront/Checkout.php.
- [x] T008 [US3] Показать локальную цель в cabinet/views/Insights.php.
## Проверка
- [x] T009 Проверить SC-001–003 в cabinet/tests/Storefront/CheckoutTest.php.
- [x] T010 Проверить HTTP и записать результаты в docs/cabinet/CheckoutAcceptance.md.
## Dependencies & Execution Order
T001 → T002 → T003 → T004 → T005 → T006 → T007 → T008 → T009 → T010. Контроль после T006 — одно обращение в CRM.
