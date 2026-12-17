<?php
declare(strict_types=1);

namespace ITS\Tests\CRM;

use ITS\Core\Store;
use ITS\CRM\{SalesService,QualificationService,OrderService};
use PHPUnit\Framework\TestCase;

final class OrderTest extends TestCase
{
    private Store $db;
    private OrderService $service;
    private OrderService $anna;
    private int $id;
    private const LINE = ['name'=>'A','qty'=>2,'price'=>'625,00','discount'=>20,'stock'=>2];

    protected function setUp(): void
    {
        $this->db = QualificationFixture::fresh();
        ReportFixture::seed($this->db);
        SalesService::install($this->db);
        OrderService::install($this->db);
        OrderService::install($this->db);
        (new QualificationService($this->db))->change(11,'14',1,'link-client',['candidateId'=>'one']);
        $task = $this->db->query("SELECT * FROM tasks WHERE context_id='14' LIMIT 1")->fetch();
        $this->id = (new SalesService($this->db,11))->create('14',2,[
            'subject'=>'Test','expected'=>'2027-01-15','task'=>$task['id'],'taskVersion'=>$task['version']]);
        $this->service = new OrderService($this->db,11);
        $this->anna = new OrderService($this->db,12);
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

    public function testVersionsAndScope(): void
    {
        $s = $this->service;
        $d = $this->id;
        $first = $this->anna->issue($d,0,'2099-01-01',[['price'=>'500']+self::LINE]);
        $this->reject(fn()=>$this->anna->act($d,$first,'approve'));
        $this->reject(fn()=>$s->act($d,$first,'order'));
        $s->act($d,$first,'approve');
        $this->reject(fn()=>$s->issue($d,0,'2099-01-01',[self::LINE]));
        $q = $s->issue($d,1,'2099-01-01',[self::LINE]);
        $this->reject(fn()=>$s->act($d,$first,'order'));
        self::assertSame(80000,$s->printable($first)['total']);
        self::assertSame(100000,$s->printable($q)['total']);
        $s->act($d,$q,'approve');
        for ($i=0;$i<10;$i++) $s->act($d,$q,'simulate');
        self::assertSame(1,$this->db->query('SELECT count(*) FROM quote_delivery')->fetchColumn());
        $this->reject(fn()=>(new OrderService($this->db,21))->printable($q));
        (new QualificationService($this->db))->change(11,'14',2,'assign',['owner'=>13]);
        $this->reject(fn()=>$this->anna->printable($q));
        self::assertCount(2,(new OrderService($this->db,13))->documents($d)[0]);
    }

    public function testExpiryAndStock(): void
    {
        $s = $this->service;
        $d = $this->id;
        $this->reject(fn()=>$s->issue($d,0,'2099-02-29',[self::LINE]));
        $this->reject(fn()=>$s->issue($d,0,'2099-01-01',[['price'=>'1.001']+self::LINE]));
        $q = $s->issue($d,0,'2099-01-01',[['stock'=>1]+self::LINE]);
        $s->act($d,$q,'approve');
        $this->reject(fn()=>$s->act($d,$q,'order'));
        $q = $s->issue($d,1,'2099-01-01',[self::LINE]);
        $s->act($d,$q,'approve');
        $this->db->query("UPDATE quotes SET expires='2000-01-01'");
        $this->reject(fn()=>$s->act($d,$q,'order'));
        self::assertFalse($s->documents($d)[1]);
    }

    public function testOrderEvents(): void
    {
        $s = $this->service;
        $d = $this->id;
        $q = $s->issue($d,0,'2099-01-01',[self::LINE]);
        $s->act($d,$q,'approve');
        for ($i=0;$i<10;$i++) self::assertSame(1,$s->act($d,$q,'order'));
        $order = fn()=>$s->documents($d)[1];
        self::assertSame(0,$order()['paid']);
        self::assertSame($s->printable($q)['lines'],$order()['lines']);
        $this->reject(fn()=>$s->issue($d,1,'2099-01-01',[self::LINE]));
        $key = bin2hex(random_bytes(16));
        $this->reject(fn()=>$this->anna->event($d,1,$key,'payment','400'));
        $this->reject(fn()=>$s->event($d,1,$key,'shipped'));
        for ($i=0;$i<10;$i++) $s->event($d,1,$key,'payment','400');
        $this->reject(fn()=>$s->event($d,2,$key,'payment','401'));
        $key = bin2hex(random_bytes(16));
        $this->reject(fn()=>$s->event($d,1,$key,'payment','600'));
        $this->reject(fn()=>$s->event($d,2,$key,'payment','600.01'));
        $this->reject(fn()=>$s->event($d,2,$key,'refund','401'));
        $s->event($d,2,$key,'payment','600');
        $s->event($d,3,bin2hex(random_bytes(16)),'refund','250');
        self::assertSame(75000,$order()['paid']);
        self::assertSame('new',$order()['delivery']);
        foreach (['reserved','shipped','delivered','returned'] as $i=>$kind) {
            $this->anna->event($d,4+$i,bin2hex(random_bytes(16)),$kind);
            self::assertSame($kind,$order()['delivery']);
        }
        self::assertCount(7,$order()['events']);
        self::assertSame(75000,$order()['paid']);
    }
}
