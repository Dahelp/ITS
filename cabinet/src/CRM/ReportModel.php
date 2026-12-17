<?php
declare(strict_types=1);

namespace ITS\CRM;

final class ReportModel
{
    public static function range(array $filter): array
    {
        $zone = $filter['zone'] ?? null;
        if (!is_string($zone) || !in_array($zone,\DateTimeZone::listIdentifiers(),true)) {
            throw new \DomainException('zone');
        }
        $bounds = [];
        foreach (['from','to'] as $field) {
            $day = $filter[$field] ?? null;
            if (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day)) {
                throw new \DomainException('date');
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d',$day,new \DateTimeZone($zone));
            if (!$date || $date->format('Y-m-d') !== $day) {
                throw new \DomainException('date');
            }
            $bounds[] = $date->getTimestamp();
        }
        if ($bounds[0] >= $bounds[1]) {
            throw new \DomainException('range');
        }
        return $bounds;
    }
}
