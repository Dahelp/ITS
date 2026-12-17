# Модель чтения
По SKU используются catalog_pages.live и соответствующая catalog_revisions. Последнее publish, rollback или restore задаёт lastmod. Черновик и согласование не влияют. Адрес строится из SKU по единому шаблону. Ограничение robots.txt и директива noindex проверяются отдельно.

Локальная схема v1. lead_submitted соответствует activity.lead.created, ключ event_id, объект lead_id, время happened. Одна конверсия на лид. order_created определяется sales_orders.id и created. payment_received и refund определяются парой order_id и token, временем happened и знаковой суммой в копейках RUB. Все источники серверные. Внешнего received_at нет, события не пересылаются. Согласие на внешнюю передачу не предполагается. Отчёт ограничен командой 1.
