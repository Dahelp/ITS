<?php
declare(strict_types=1);

namespace ITS\Tests\CRM;

final class IntakeFixture
{
    public static function request(int $index): array
    {
        $one = $index % 2 === 1;
        return [
            'form'=>$one ? 'oneclick' : 'callback',
            'intent'=>hash('sha256','intent-'.$index),
            'session'=>hash('sha256','session-'.($index % 10)),
            'phone'=>'+79990000000', 'consent'=>true,
            'product'=>$one ? ['id'=>7,'name'=>'Demo','price'=>'150.00'] : null,
            'quantity'=>$one ? 2 : null,
        ];
    }
}
