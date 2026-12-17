<?php
declare(strict_types=1);

namespace ITS\Tests\CRM;

use ITS\CRM\{ReportController,ReportService};
use PHPUnit\Framework\TestCase;

final class ReportContractTest extends TestCase
{
    public function testPermissionsAndFilters(): void
    {
        $db = QualificationFixture::fresh();
        ReportFixture::seed($db);
        $api = new ReportController(new ReportService($db));
        $f = ReportFixture::FILTER;
        self::assertSame(401,$api->handle(null,1,$f)[0]);
        self::assertSame(403,$api->handle(21,1,$f)[0]);
        self::assertSame(403,$api->handle(11,1,$f,true)[0]);
        self::assertSame(422,$api->handle(11,1,['from'=>'2026-02-31']+$f)[0]);
        self::assertSame(422,$api->handle(11,1,['zone'=>'bad']+$f)[0]);
        self::assertCount(6,$api->handle(12,1,$f)[1]['rows']);
        self::assertSame([], $api->handle(12,1,['owner'=>13]+$f)[1]['rows']);
        $db->query("INSERT INTO permissions VALUES(1,12,'lead.export')");
        self::assertCount(6,$api->handle(12,1,$f,true)[1]);
        self::assertSame(403,$api->handle(12,2,$f,true)[0]);
    }
}
