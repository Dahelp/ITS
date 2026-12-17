<?php
declare(strict_types=1);

namespace ITS\Tests\CRM;

use ITS\Core\Tasks;
use ITS\CRM\QualificationService;
use PHPUnit\Framework\TestCase;

final class QualificationFlowTest extends TestCase
{
    public function testCandidatesAndReassignment(): void
    {
        $db = QualificationFixture::fresh();
        QualificationFixture::manual($db);
        $service = new QualificationService($db);
        $matches = $service->candidates(11,'manual');
        self::assertSame(['one','two'],array_column($matches,'id'));
        self::assertSame(['phone','email'],$matches[1]['matches']);
        $card = $service->change(11,'manual',1,'link-client',['candidateId'=>'two']);
        self::assertSame('two',$card['client_id']);
        self::assertSame('link.two',$card['history'][0]['change_code']);
        $service->change(11,'manual',2,'assign',['owner'=>12]);
        $service->change(12,'manual',3,'transition',['status'=>'working']);
        $task = ['owner'=>12,'title'=>'Call','due'=>100];
        $service->change(12,'manual',4,'transition',['status'=>'qualified','need'=>'Parts','nextTask'=>$task]);
        $service->change(11,'manual',5,'assign',['owner'=>13]);
        $tasks = new Tasks($db);
        self::assertSame([],$tasks->day(12,101));
        $item = $tasks->day(13,101)[0];
        self::assertTrue($item['overdue']);
        self::assertSame(2,$item['version']);
        $tasks->transition(13,$item['id'],2,'active');
        $tasks->transition(13,$item['id'],3,'done','Called');
        $closed = $service->change(13,'manual',6,'transition',['status'=>'closed','reason'=>'Resolved']);
        self::assertSame('Resolved',$closed['reason']);
        $this->expectExceptionMessage('hidden');
        $service->card(12,'manual');
    }

    public function testInvalidChangesAreAtomic(): void
    {
        $db = QualificationFixture::fresh();
        QualificationFixture::manual($db);
        $service = new QualificationService($db);
        $lead = $service->change(11,'manual',1,'link-client',['newClient'=>'Test']);
        self::assertCount(3,$service->candidates(11,'manual'));
        self::assertNotNull($lead['client_id']);
        $service->change(11,'manual',2,'assign',['owner'=>12]);
        $service->change(12,'manual',3,'transition',['status'=>'working']);
        foreach ([['status'=>'closed','reason'=>' '],['status'=>'qualified'],
            ['status'=>'qualified','need'=>'x','nextTask'=>['owner'=>12,'title'=>'','due'=>101]]] as $invalid) {
            try {
                $service->change(12,'manual',4,'transition',$invalid);
                self::fail('change accepted');
            } catch (\DomainException) {
                $card = $service->card(12,'manual');
                self::assertSame(4,$card['version']);
                self::assertNull($card['need']);
                self::assertSame([],$card['tasks']);
                self::assertCount(3,$card['history']);
            }
        }
    }
}
