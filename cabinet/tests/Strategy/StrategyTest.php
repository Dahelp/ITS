<?php
declare(strict_types=1);

namespace ITS\Tests\Strategy;

use ITS\Strategy\{Policy,GraphService,WorkspaceService,ReviewService,ImportService};
use ITS\Core\Store;
use PHPUnit\Framework\TestCase;

final class StrategyTest extends TestCase
{
    private Store $db;
    private Policy $lead;
    private Policy $worker;
    private array $ids;

    protected function setUp(): void
    {
        $this->db = GraphFixture::fresh();
        $this->lead = new Policy($this->db,11,1);
        $this->worker = new Policy($this->db,12,1);
        $this->ids = array_keys((new WorkspaceService($this->lead))->rows());
    }

    private function reject(callable $fn, ?int $code=null): void
    {
        try {
            $fn();
            self::fail('Expected refusal');
        } catch (\DomainException $e) {
            if ($code!==null) self::assertSame($code,$e->getCode());
            else self::assertNotEmpty($e->getMessage());
        }
    }

    public function testGraphAndReview(): void
    {
        [$a,$b,$c] = $this->ids;
        $ws = new WorkspaceService($this->worker);
        $graph = new GraphService($this->lead);
        self::assertSame(['ready','blocked','blocked'],array_column($ws->rows(),'display'));
        $this->reject(fn()=>$graph->edge($a,$c,1),409);
        $this->reject(fn()=>$graph->edge($a,$a,1),409);
        $worker = new ReviewService($this->worker);
        $review = new ReviewService($this->lead);
        $this->reject(fn()=>$worker->move($b,2,'start'));
        $worker->move($a,1,'start');
        $this->reject(fn()=>$worker->move($a,2,'submit','  '));
        $worker->move($a,2,'submit','one');
        $this->reject(fn()=>$worker->move($a,3,'accept','ok',true));
        $review->move($a,3,'return','more');
        $worker->move($a,4,'submit','two');
        $review->move($a,5,'accept','ok');
        self::assertSame('ready',$ws->rows()[$b]['display']);
        $worker->move($b,2,'start');
        $review->move($a,6,'reopen','changed');
        $this->reject(fn()=>$worker->move($b,3,'submit','proof'));
        self::assertSame(2,$this->db->query('SELECT count(*) FROM reviews')->fetchColumn());
        self::assertSame('blocked',$ws->rows()[$c]['display']);
    }

    public function testPersonalAndWindow(): void
    {
        $base = ['initiative'=>$this->lead->task($this->ids[0])['context_id'],'title'=>'Example',
            'personal'=>1,'owner'=>12,'reviewer'=>12,'opens'=>100,'closes'=>200,'criteria'=>'Proof'];
        $id = (new GraphService($this->lead))->create($base);
        $worker = new ReviewService($this->worker);
        $this->reject(fn()=>$worker->move($id,1,'start','',false,99));
        $worker->move($id,1,'start','',false,100);
        $worker->move($id,2,'submit','Proof',false,110);
        $this->reject(fn()=>$worker->move($id,3,'accept','ok',false,120));
        $this->reject(fn()=>$worker->move($id,3,'accept','ok',true,200));
        $worker->move($id,3,'accept','ok',true,199);
        self::assertSame(1,$this->db->query('SELECT self_check FROM reviews')->fetchColumn());
    }

    public function testWorkspace(): void
    {
        [$a,$b] = $this->ids;
        $other = new Policy($this->db,21,2);
        $this->reject(fn()=>$other->task($a));
        self::assertSame([],(new WorkspaceService($other))->rows());
        $ws = new WorkspaceService($this->lead);
        $own = new WorkspaceService($this->worker);
        self::assertCount(3,$ws->materials($a));
        self::assertCount(2,$own->materials($a));
        self::assertCount(1,$own->rows(['q'=>'сверить']));
        $this->reject(fn()=>$own->bulk([$a],'P3'));
        [$token] = $ws->bulk([$a,$b],'P3');
        (new ReviewService($this->worker))->move($a,1,'start');
        $this->reject(fn()=>$ws->bulk([$a,$b],'P3',$token),409);
        self::assertSame('P1',$this->lead->task($b)['priority']);
        $this->db->query('UPDATE members SET active=0 WHERE actor=12');
        $this->reject(fn()=>$own->materials($a));
    }

    public function testRegistry(): void
    {
        $import = new ImportService($this->lead);
        $rows = ImportService::registry();
        self::assertCount(46,$rows);
        $this->reject(fn()=>(new ImportService($this->worker))->preview($rows,1));
        for ($i=0;$i<=10;$i++) {
            [$token] = $import->preview($rows,1);
            self::assertSame($i===0?46:0,$import->apply($rows,1,$token));
        }
        self::assertSame(39,$this->db->query('SELECT count(*) FROM tasks WHERE owner IS NULL AND due IS NULL')->fetchColumn());
        $this->db->query("UPDATE tasks SET title='local' WHERE id=(SELECT object_id FROM origins WHERE code='CRM-01')");
        $rows['CRM-01']['title'] = 'updated';
        [$token,$plan] = $import->preview($rows,1);
        self::assertSame('conflict',$plan['CRM-01'][0]);
        $this->reject(fn()=>$import->apply($rows,1,$token));
        self::assertSame(1,$import->apply($rows,1,$token,['CRM-01'=>'local']));
        self::assertSame(1,$this->db->query("SELECT count(*) FROM tasks WHERE title='local'")->fetchColumn());
        $this->reject(fn()=>$import->apply($rows,1,$token),409);
    }

    public function testMeasurements(): void
    {
        $service = new \ITS\Strategy\MetricsService($this->lead);
        $data = ['week'=>'2026-01-05','source'=>'Тестовая CRM','method'=>'Доля заявок с подтверждением',
            'note'=>'offline','complete'=>1];
        $service->record(1,$data,0);
        self::assertNull($service->history(1)['2026-01-05']['value']);
        $service->record(1,['week'=>'2026-01-14','value'=>0]+$data,0);
        $this->reject(fn()=>$service->record(1,$data,0),409);
        $service->record(1,['week'=>'2026-01-12','value'=>8,'filters'=>'search']+$data,1);
        $week = $service->history(1)['2026-01-12'];
        self::assertSame(0.0,$week['older'][0]['value']);
        self::assertTrue($week['changed']);
        self::assertNull($week['delta']);
        $this->reject(fn()=>(new \ITS\Strategy\MetricsService($this->worker))->history(1));
    }

    public function testManualRuns(): void
    {
        $service = new \ITS\Strategy\RecurrenceService($this->lead);
        $id = $service->tick($this->ids[0],'2026-12-17');
        for ($i=0;$i<10;$i++) {
            self::assertSame($id,$service->tick($this->ids[0],'2026-12-20'));
            $service->observe('/catalog','http','503','a','failed');
        }
        self::assertNotSame($id,$service->tick($this->ids[0],'2026-12-21'));
        $service->observe('/catalog','http','503','b','failed');
        $service->observe('/catalog','http','503','c','pending');
        self::assertSame(1,$this->db->query('SELECT count(*) FROM issues')->fetchColumn());
        self::assertSame(3,$this->db->query('SELECT count(*) FROM observations')->fetchColumn());
        self::assertSame('pending',$this->db->query('SELECT status FROM issues')->fetchColumn());
        $service->observe('/catalog','http','503','d','confirmed');
        $service->observe('/catalog','http','503','e','failed');
        self::assertSame('failed',$this->db->query('SELECT status FROM issues')->fetchColumn());
    }
}
