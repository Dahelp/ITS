<?php
declare(strict_types=1);

namespace ITS\Strategy;

use ITS\Core\{Store,Access,Tasks,Outbox};
use DomainException;

final class GraphModel
{
    public const DIRECTIONS = ['SEO','Аналитика','Контент','Каталог','Продажи','UX','Разработка','Интеграции','Эксплуатация'];
    public const STATES = ['backlog'=>'В плане','ready'=>'К работе','active'=>'В работе','review'=>'На проверке',
        'done'=>'Выполнено','blocked'=>'Заблокировано','cancelled'=>'Отменено'];

    public static function text(mixed $value): string
    {
        if (!is_string($value) || trim($value)==='') {
            throw new DomainException('Заполните обязательные поля');
        }
        return trim($value);
    }

    public static function date(mixed $value): ?int
    {
        if ($value === null || $value === '') return null;
        if (is_int($value)) return $value;
        $date = is_string($value) ? strtotime($value) : false;
        if ($date === false) throw new DomainException('Проверьте дату');
        return $date;
    }

    public static function number(mixed $value): ?float
    {
        if ($value === null || $value === '') return null;
        if (!is_numeric($value) || !is_finite((float)$value)) throw new DomainException('Проверьте число');
        return (float)$value;
    }
}
