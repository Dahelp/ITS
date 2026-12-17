<?php
declare(strict_types=1);

namespace ITS\Tests\CRM;

use ITS\CRM\{QualificationController,QualificationService};
use PHPUnit\Framework\TestCase;

final class QualificationContractTest extends TestCase
{
    public function testVisibilityAndWriteGuards(): void
    {
        $db = QualificationFixture::fresh();
        QualificationFixture::manual($db);
        $api = new QualificationController(new QualificationService($db),'token');
        $assign = ['owner'=>12];
        self::assertSame(401,$api->handle(null,'manual','read')[0]);
        self::assertSame(403,$api->handle(11,'manual','assign',$assign,1,'bad')[0]);
        self::assertSame(404,$api->handle(12,'manual','read')[0]);
        self::assertSame(404,$api->handle(21,'manual','assign',$assign,1,'token')[0]);
        self::assertSame(422,$api->handle(11,'manual','assign',['owner'=>21],1,'token')[0]);
        self::assertSame(200,$api->handle(11,'manual','assign',$assign,1,'token')[0]);
        self::assertSame(409,$api->handle(11,'manual','assign',['owner'=>13],1,'token')[0]);
        self::assertSame(403,$api->handle(12,'manual','assign',['owner'=>13],2,'token')[0]);
        self::assertSame(403,$api->handle(12,'manual','candidates')[0]);
        self::assertSame(403,$api->handle(12,'manual','link-client',['candidateId'=>'one'],2,'token')[0]);
        self::assertSame(422,$api->handle(11,'manual','link-client',['candidateId'=>'other'],2,'token')[0]);
        [$status,$card] = $api->handle(12,'manual','read');
        self::assertSame(200,$status);
        self::assertStringNotContainsString('+79990000000',json_encode($card));
        self::assertSame(12,$card['owner']);
        self::assertNull($card['client_id']);
    }
}
