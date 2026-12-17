<?php
declare(strict_types=1);

namespace ITS\Tests\CRM;

use ITS\Core\Store;
use ITS\CRM\{SalesService,QualificationService};
use PHPUnit\Framework\TestCase;

final class SalesTest extends TestCase
{
    private Store $db;
    private SalesService $sales;

    protected function setUp(): void
    {
        $this->db = QualificationFixture::fresh();
        ReportFixture::seed($this->db);
        SalesService::install($this->db);
        $this->sales = new SalesService($this->db,11);
        foreach ([14,15,16] as $number) {
            (new QualificationService($this->db))->change(11,(string)$number,1,'link-client',
                ['candidateId'=>$number===16?'two':'one']);
        }
    }

    private function input(int $number): array
    {
        $task = $this->db->query('SELECT * FROM tasks WHERE context_id=? LIMIT 1',[$number])->fetch();
        return ['task'=>$task['id'],'taskVersion'=>$task['version'],'subject'=>'Test','expected'=>'2027-01-15'];
    }

    private function reject(callable $action): void
    {
        try {
            $action();
            self::fail('Expected refusal');
        } catch (\DomainException $e) {
            self::assertNotEmpty($e->getMessage());
        }
    }

    public function testScopeAndTransfer(): void
    {
        $anna = new SalesService($this->db,12);
        $other = new SalesService($this->db,21);
        self::assertCount(2,$anna->list()[0]);
        self::assertSame([], $anna->list(['q'=>'Восток'])[0]);
        self::assertSame([[],[]],$other->list());
        self::assertStringNotContainsString('+79990000000',json_encode($anna->list()));
        $profile = ['kind'=>'company','details'=>'Test record'];
        $this->sales->profile('14','one',0,$profile);
        $this->reject(fn()=>$this->sales->profile('14','one',0,$profile));
        $this->reject(fn()=>$anna->profile('14','one',1,$profile));
        self::assertNull($anna->list()[0][0]['details']);
        self::assertSame('Test record',$this->sales->list(['client'=>'one'])[0][0]['details']);
        $data = $this->input(14);
        $this->reject(fn()=>$other->create('14',2,$data));
        $this->reject(fn()=>$anna->create('14',2,['taskVersion'=>0]+$data));
        $id = $anna->create('14',2,$data);
        for ($i=0;$i<10;$i++) self::assertSame($id,$anna->create('14',2,$data));
        self::assertSame(1,$this->db->query('SELECT count(*) FROM deal_events')->fetchColumn());
        (new QualificationService($this->db))->change(11,'14',2,'assign',['owner'=>13]);
        self::assertCount(1,$anna->list()[0]);
        $this->reject(fn()=>$anna->advance($id,1,'selection'));
        self::assertSame(1,$this->db->query("SELECT count(*) FROM tasks WHERE context_id='14' AND owner=13")->fetchColumn());
        (new SalesService($this->db,13))->advance($id,1,'selection');
    }

    public function testPipeline(): void
    {
        foreach ([14=>'1250,50',15=>'0',16=>''] as $n=>$amount) {
            $ids[$n]=$this->sales->create((string)$n,2,['amount'=>$amount]+$this->input($n));
        }
        self::assertSame(['count'=>3,'sum'=>125050,'missing'=>1],$this->sales->list()[1]['need']);
        $this->sales->advance($ids[14],1,'selection');
        $this->reject(fn()=>$this->sales->advance($ids[14],1,'lost','stale'));
        $this->reject(fn()=>$this->sales->advance($ids[15],1,'lost'));
        $this->sales->advance($ids[15],1,'lost','price');
        [$rows,$counts]=$this->sales->list();
        self::assertCount(3,$rows);
        self::assertSame(125050,$counts['selection']['sum']);
        self::assertSame(1,$counts['need']['missing']);
        self::assertSame(0,$counts['lost']['missing']);
        self::assertSame('price',$this->sales->list(['stage'=>'lost'])[0][0]['reason']);
        self::assertSame(5,$this->db->query('SELECT count(*) FROM deal_events')->fetchColumn());
        foreach (["client_id='two'","status='closed'"] as $set) {
            try {
                $this->db->query("UPDATE leads SET $set WHERE number='14'");
                self::fail('inconsistent lead');
            } catch (\PDOException $e) {
                self::assertSame('23000',$e->getCode());
            }
        }
    }
}
