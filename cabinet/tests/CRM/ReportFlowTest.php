<?php
declare(strict_types=1);

namespace ITS\Tests\CRM;

use ITS\CRM\{IntakeService,QualificationService,ReportService};
use PHPUnit\Framework\TestCase;

final class ReportFlowTest extends TestCase
{
    public function testFullFixtureAndBoundaries(): void
    {
        $db = QualificationFixture::fresh();
        ReportFixture::seed($db);
        $service = new ReportService($db);
        $report = fn(array $f) => $service->snapshot(11,1,$f+ReportFixture::FILTER,ReportFixture::START+101);
        $all = $report([]);
        self::assertSame(['working'=>8,'new'=>5,'qualified'=>4,'closed'=>3],$all['countsByStatus']);
        self::assertSame(3,$all['overdueLeadCount']);
        self::assertCount(20,$all['rows']);
        self::assertCount(5,$report(['owner'=>'none'])['rows']);
        self::assertCount(10,$report(['source'=>'search'])['rows']);
        self::assertCount(6,$report(['owner'=>12])['rows']);
        $both = $report(['owner'=>12,'source'=>'search']);
        self::assertSame(['2','4','14'],array_column($both['rows'],'number'));
        self::assertSame(2,$both['overdueLeadCount']);
        self::assertSame([],$report(['from'=>'2026-12-18','to'=>'2026-12-19'])['rows']);
        self::assertSame([],$report(['from'=>'2026-12-16','to'=>'2026-12-17'])['rows']);
    }

    public function testFormToReport(): void
    {
        $db = QualificationFixture::fresh();
        $intake = new IntakeService($db,1,11);
        $request = IntakeFixture::request(1);
        [, $result] = $intake->accept($request,false);
        $id = $result['number'];
        self::assertSame($id,$intake->queue(11)[0]['number']);
        $q = new QualificationService($db);
        $q->change(11,$id,1,'assign',['owner'=>12]);
        self::assertSame([],$intake->queue(11));
        $q->change(12,$id,2,'transition',['status'=>'working']);
        $q->change(12,$id,3,'transition',['status'=>'qualified','need'=>'Parts',
            'nextTask'=>['owner'=>12,'title'=>'Call','due'=>time()-1]]);
        self::assertSame([200,$result],$intake->accept($request,false));
        $report = (new ReportService($db))->snapshot(11,1,
            ['zone'=>'UTC','from'=>gmdate('Y-m-d',time()-86400),'to'=>gmdate('Y-m-d',time()+86400)],time());
        self::assertSame([$id],array_column($report['rows'],'number'));
        self::assertSame(1,$report['countsByStatus']['qualified']);
        self::assertSame(1,$report['overdueLeadCount']);
    }
}
