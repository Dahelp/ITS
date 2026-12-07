<?php
namespace app\services;

/** Shared metadata for every equipment model page; independent of product InSEO. */
final class TechnicsMetadata
{
    public static function build(string $type, string $manufacturer, string $model): array
    {
        $type = mb_strtolower(trim($type), 'UTF-8');
        $machine = trim(preg_replace('/\s+/u', ' ', $type.' '.trim($manufacturer).' '.trim($model)));
        return [
            'title' => "Шины на {$machine} — подбор и цены | ИТС-Центр",
            'description' => "Подберите шины на {$machine}: штатные и альтернативные размеры, характеристики и цены. Уточните совместимость и наличие в ИТС-Центре.",
        ];
    }
}
