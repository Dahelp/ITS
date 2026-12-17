<?php
declare(strict_types=1);

namespace ITS\Tests\Dashboard;

use ITS\Automation\Automation;
use ITS\Catalog\Catalog;
use ITS\Core\Store;
use ITS\CRM\{SalesService,QualificationService,OrderService};
use ITS\Dashboard\Overview;
use ITS\Strategy\{Policy,WorkspaceService};
use ITS\Tests\CRM\{QualificationFixture,ReportFixture};
use ITS\Tests\Strategy\GraphFixture;
use PHPUnit\Framework\TestCase;

final class OverviewTest extends TestCase
{
    private Store $db;
    private const ENABLED = ['sales'=>true,'orders'=>true,'strategy'=>true,'catalog'=>true,'insights'=>true,'automation'=>true];
    private const NOW = ReportFixture::START+3600;

    protected function setUp(): void
    {
        $this->db = QualificationFixture::fresh();
        ReportFixture::seed($this->db);
        GraphFixture::install($this->db);
        SalesService::install($this->db);
        OrderService::install($this->db);
        Catalog::install($this->db);
        Automation::install($this->db);
    }

    private function read(int $actor,int $page=1): array
    {
        return (new Overview($this->db,$actor))->read(self::ENABLED,self::NOW,$page);
    }

    public function testCountsAndLinks(): void
    {
        $before = $this->db->query('SELECT total_changes()')->fetchColumn();
        $d = $this->read(11);
        self::assertSame(20,$d['total']);
        self::assertSame(5,$d['counts']['new']);
        self::assertSame(5,$d['free']);
        self::assertSame(3,$d['lateLeads']);
        self::assertSame(6,$d['lateCrm']);
        self::assertSame(6+$d['strategy']['late'],$d['lists']['late']['count']);
        self::assertSame(0,$d['lists']['mine']['count']);
        self::assertSame(2,$d['catalog']['live']);
        self::assertSame(20,$d['events']['missing']);
        self::assertSame(0,$d['orders']['net']);
        $first = $d['lists']['all'];
        $last = $this->read(11,999)['lists']['all'];
        self::assertSame(2,$last['page']);
        self::assertCount(12,array_unique(array_column(array_merge($first['items'],$last['items']),'id')));
        self::assertSame($before,$this->db->query('SELECT total_changes()')->fetchColumn());
    }

    public function testStrategyAndRoles(): void
    {
        foreach ([11,12,13] as $actor) {
            $d = $this->read($actor);
            $rows = (new WorkspaceService(new Policy($this->db,$actor,1)))->rows([],self::NOW);
            self::assertSame(array_count_values(array_column($rows,'display')),$d['strategy']['stages']);
            if ($actor!==11) {
                foreach (['queue','events','orders'] as $key) self::assertArrayNotHasKey($key,$d);
                self::assertFalse($d['team']);
                self::assertSame(0,$d['free']);
                foreach ($d['lists']['mine']['items'] as $row) self::assertSame($actor,$row['owner']);
            }
        }
        self::assertArrayNotHasKey('catalog',$this->read(13));
        self::assertArrayHasKey('catalog',$this->read(12));
        $this->expectException(\DomainException::class);
        $this->read(21);
    }

    public function testDealTransferAndTotals(): void
    {
        $api = new QualificationService($this->db);
        $sales = new SalesService($this->db,11);
        foreach ([14=>'1250.50',15=>''] as $id=>$amount) {
            $api->change(11,(string)$id,1,'link-client',['candidateId'=>'one']);
            $task = $this->db->query('SELECT * FROM tasks WHERE context_id=? LIMIT 1',[$id])->fetch();
            $sales->create((string)$id,2,['task'=>$task['id'],'taskVersion'=>$task['version'],
                'subject'=>'Test','expected'=>'2027-01-15','amount'=>$amount]);
        }
        $d = $this->read(12);
        self::assertSame(2,$d['sales']['open']);
        self::assertSame(1,$d['sales']['missing']);
        self::assertSame(125050,$d['sales']['sum']);
        self::assertSame(0,$this->read(13)['sales']['sum']);
        $api->change(11,'14',2,'assign',['owner'=>13]);
        self::assertSame(0,$this->read(12)['sales']['sum']);
        self::assertSame(125050,$this->read(13)['sales']['sum']);
        self::assertSame(125050,$this->read(11)['sales']['sum']);
    }

    public function testDisabledModulesAndRevocation(): void
    {
        $d = (new Overview($this->db,11))->read([],self::NOW);
        foreach (['strategy','catalog','events','queue','orders','sales'] as $key) self::assertArrayNotHasKey($key,$d);
        self::assertSame(6,$d['lists']['late']['count']);
        $this->db->query('UPDATE members SET active=0 WHERE actor=11');
        $this->expectException(\DomainException::class);
        $this->read(11);
    }
}
