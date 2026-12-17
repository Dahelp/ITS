<?php
declare(strict_types=1);

namespace ITS\Tests\CRM;

use ITS\Core\{Store,Tasks};

final class ReportFixture
{
    public const FILTER = ['from'=>'2026-12-17','to'=>'2026-12-18','zone'=>'Europe/Moscow'];
    public const START = 1797454800;

    public static function seed(Store $db): void
    {
        for ($i=1; $i<=20; $i++) {
            $status = match(true) {
                $i<=8=>'working', $i<=13=>'new', $i<=17=>'qualified', default=>'closed'
            };
            $owner = $status === 'new' ? null : (in_array($i,[1,2,3,4,14,15],true) ? 12 : 13);
            $db->query("INSERT INTO contexts VALUES(?,1,'lead',?)",[$i,$owner]);
            $db->query("INSERT INTO leads(number,team,form,intent,digest,created,source,snapshot,status,reason,need)
                VALUES(?,1,'callback',?,'test',?,?,?,?,?,?)",
                [$i,$i,self::START+$i-1,$i%2 ? 'unknown' : 'search','{"phone":"+79990000000"}',
                    $status,$status === 'closed' ? 'Resolved' : null,$status === 'qualified' ? 'Parts' : null]);
            if (in_array($i,[2,4,15],true)) {
                foreach (['Call','Confirm'] as $title) {
                    (new Tasks($db))->create(11,(string)$i,$title,$owner,self::START+100);
                }
            } elseif ($status === 'qualified') {
                (new Tasks($db))->create(11,(string)$i,'Review',$owner,self::START+86400);
            }
        }
    }
}
