<?php
declare(strict_types=1);

namespace ITS\Tests\Strategy;

use ITS\Strategy\{Policy,ImportService,WorkspaceService};
use PHPUnit\Framework\TestCase;

final class ImportRollbackTest extends TestCase
{
    public function testReversibleBatchAndStableKeys(): void
    {
        $db = GraphFixture::fresh();
        $p = new Policy($db,11,1);
        $service = new ImportService($p);
        $ws = new WorkspaceService($p);
        $rows = ImportService::registry();
        $apply = fn()=> $service->apply($rows,1,$service->preview($rows,1)[0]);
        self::assertSame(46,$apply());
        $keys = array_keys($ws->rows());
        $batch = $service->latest()['id'];
        self::assertSame([],$service->undo($batch));
        self::assertCount(3,$ws->rows());
        self::assertSame(46,$apply());
        self::assertSame($keys,array_keys($ws->rows()));
        self::assertSame(0,$apply());
        $this->expectExceptionCode(409);
        $service->undo($batch);
    }

    public function testIndependentChoicesAndLaterEdit(): void
    {
        $db = GraphFixture::fresh();
        $p = new Policy($db,11,1);
        $service = new ImportService($p);
        $rows = ImportService::registry();
        $service->apply($rows,1,$service->preview($rows,1)[0]);
        $id = $db->query("SELECT object_id FROM origins WHERE code='CRM-01'")->fetchColumn();
        $db->query("UPDATE tasks SET title='mine',version=version+1 WHERE id=?",[$id]);
        $db->query("UPDATE work SET priority='P3' WHERE task=?",[$id]);
        $rows['CRM-01']['title']='upstream';
        $rows['CRM-01']['rank']='P2';
        $rows['CRM-01']['parent']='I03';
        $rows['I01']['effect']='updated';
        [$token,$plan]=$service->preview($rows,1);
        self::assertSame(['title','priority'],$plan['CRM-01'][5]);
        $service->apply($rows,1,$token,['CRM-01'=>['title'=>'local','priority'=>'incoming']]);
        self::assertSame('mine',$p->task($id)['title']);
        self::assertSame('P2',$p->task($id)['priority']);
        self::assertSame('Качество каталога',$p->task($id)['initiative']);
        self::assertSame([],$service->undo($service->latest()['id']));
        self::assertSame('P3',$p->task($id)['priority']);
        self::assertSame('Устранение потерь лидов',$p->task($id)['initiative']);
        $kept = $service->undo($service->latest()['id']);
        self::assertContains('CRM-01',$kept);
        self::assertContains('I02',$kept);
        self::assertSame('mine',$p->task($id)['title']);
    }
}
