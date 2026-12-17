<?php
declare(strict_types=1);

namespace ITS\Tests\CRM;

use ITS\Core\Store;
use ITS\Tests\Fixture;

final class QualificationFixture
{
    public static function fresh(): Store
    {
        $db = Fixture::fresh();
        foreach (['Intake','Qualification','Report'] as $name) {
            $db->db->exec(file_get_contents(__DIR__."/../../database/$name.sql"));
        }
        $db->db->exec("INSERT INTO permissions VALUES (1,12,'lead.manager'),(1,13,'lead.manager');
            INSERT INTO clients VALUES ('one',1,'Север'),('two',1,'Восток'),('other',2,'Юг');
            INSERT INTO contacts VALUES
            ('one',1,'phone','8 (999) 000-00-00','+79990000000'),
            ('two',1,'phone','+79990000000','+79990000000'),
            ('two',1,'email','demo@EXAMPLE.test','demo@example.test'),
            ('other',2,'phone','+79990000000','+79990000000')");
        return $db;
    }

    public static function manual(Store $db): void
    {
        $db->query("INSERT INTO contexts VALUES('manual',1,'lead',NULL)");
        $db->query("INSERT INTO leads(number,team,form,intent,digest,created,source,snapshot)
            VALUES('manual',1,'callback','test','test',?,'unknown',?)",
            [time(),json_encode(['phone'=>'+79990000000','email'=>'demo@example.test'])]);
    }
}
