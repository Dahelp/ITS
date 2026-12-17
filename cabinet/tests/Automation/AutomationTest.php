<?php
declare(strict_types=1);

namespace ITS\Tests\Automation;

use ITS\Automation\Automation;
use ITS\Core\{Store,Outbox};
use ITS\CRM\QualificationService;
use ITS\Tests\CRM\{QualificationFixture,ReportFixture};
use PHPUnit\Framework\TestCase;

final class AutomationTest extends TestCase
{
    private Store $db;
    private Automation $engine;

    protected function setUp(): void
    {
        $this->db = QualificationFixture::fresh();
        ReportFixture::seed($this->db);
        $this->db->query('UPDATE tasks SET due=due-?',[ReportFixture::START]);
        Automation::install($this->db);
        Automation::install($this->db);
        $this->engine = new Automation($this->db,11);
    }

    private function reject(callable $work): void
    {
        try {
            $work();
            self::fail('Expected refusal');
        } catch (\DomainException $error) {
            self::assertNotEmpty($error->getMessage());
        }
    }

    private function one(string $rule='assign'): array
    {
        $preview = $this->engine->preview($rule);
        self::assertSame(1,$this->engine->enqueue($rule,$preview['hash'],1));
        return $this->engine->dashboard()['jobs'][0];
    }

    private function firstSteps(): int
    {
        return $this->db->query("SELECT count(*) FROM tasks WHERE title='Первый контакт'")->fetchColumn();
    }

    public function testPreviewAndAtomicAssignment(): void
    {
        $a = $this->engine;
        $before = $this->db->db->query('SELECT total_changes()')->fetchColumn();
        $preview = $a->preview('assign');
        self::assertCount(5,$preview['rows']);
        self::assertSame($before,$this->db->db->query('SELECT total_changes()')->fetchColumn());
        $j = $this->one();
        $this->reject(fn()=>$a->enqueue('assign',$preview['hash'],1));
        self::assertSame('done',$a->step($j['event_id']));
        $this->reject(fn()=>$a->step($j['event_id']));
        self::assertSame(1,$this->firstSteps());
        $card = (new QualificationService($this->db))->card(11,'9');
        self::assertSame(13,$card['owner']);
        self::assertSame(13,$card['tasks'][0]['owner']);
        self::assertSame($card['created']+3600,$card['tasks'][0]['due']);
        $second = $this->one();
        self::assertSame(12,$second['manager']);
        (new QualificationService($this->db))->change(11,'10',1,'assign',['owner'=>13]);
        self::assertSame('skipped',$a->step($second['event_id']));
        self::assertSame(1,$this->firstSteps());
    }

    public function testReminderAndClosedTask(): void
    {
        $j = $this->one('sla');
        self::assertSame('done',$this->engine->step($j['event_id']));
        self::assertNotContains($j['target'],array_column($this->engine->preview('sla')['rows'],'target'));
        $next = $this->one('sla');
        $this->db->query("UPDATE tasks SET state='done',version=version+1 WHERE id=?",[$next['target']]);
        self::assertSame('skipped',$this->engine->step($next['event_id']));
        self::assertSame(1,$this->db->query("SELECT count(*) FROM activity WHERE change_code='sla.overdue'")->fetchColumn());
    }

    public function testBackoffAndReplay(): void
    {
        $a = $this->engine;
        $id = $this->one()['event_id'];
        for ($i=1;$i<=5;$i++) {
            $start = time();
            self::assertSame($i===5?'dead':'retry',$a->step($id,true));
            $job = $a->dashboard()['jobs'][0];
            self::assertSame($i,$job['attempts']);
            self::assertSame(0,$this->firstSteps());
            self::assertNull($this->db->query("SELECT owner FROM contexts WHERE id='9'")->fetchColumn());
            self::assertGreaterThanOrEqual($start+2**$i,$job['available']);
            $this->reject(fn()=>$a->step($id));
            $this->db->query('UPDATE outbox SET available=0 WHERE event_id=?',[$id]);
        }
        $a->replay($id);
        $this->reject(fn()=>$a->replay($id));
        self::assertSame('done',$a->step($id));
        $this->reject(fn()=>$a->replay($id));
        self::assertSame(1,$this->firstSteps());
        self::assertSame(1,$a->dashboard()['used']);
        self::assertSame([$id],array_values(array_unique(array_column($a->dashboard()['log'],'event_id'))));
    }

    public function testLeaseRecoveryAndIsolation(): void
    {
        $q = new Outbox($this->db);
        $id = $this->one()['event_id'];
        $this->db->query("UPDATE outbox SET state='sent' WHERE event_id<>?",[$id]);
        self::assertNull($q->claim(time()));
        $old = $q->claim(time(),$id);
        $this->reject(fn()=>$this->engine->step($id));
        $this->db->query('UPDATE outbox SET available=0 WHERE event_id=?',[$id]);
        self::assertSame('done',$this->engine->step($id));
        $this->reject(fn()=>$q->finish($old['lease'],true,time()));
        $last = $this->one()['event_id'];
        $q->claim(time(),$last);
        $this->db->query('UPDATE outbox SET available=0,attempts=5 WHERE event_id=?',[$last]);
        self::assertSame('dead',$this->engine->step($last));
        self::assertSame(1,$this->firstSteps());
    }

    public function testPauseAndRole(): void
    {
        $a = $this->engine;
        $id = $this->one()['event_id'];
        foreach ([12,13,21,0] as $actor) {
            $other = new Automation($this->db,$actor);
            $this->reject(fn()=>$other->dashboard());
            $this->reject(fn()=>$other->step($id));
            $this->reject(fn()=>$other->pause(true));
        }
        $a->pause(true);
        $this->reject(fn()=>$a->step($id));
        $this->reject(fn()=>$a->enqueue('sla',$a->preview('sla')['hash'],1));
        self::assertSame(0,$a->dashboard()['jobs'][0]['attempts']);
        $a->pause(false);
        self::assertSame('done',$a->step($id));
    }

    public function testHourlyBudget(): void
    {
        $a = $this->engine;
        foreach (['assign','sla'] as $rule) {
            self::assertSame(5,$a->enqueue($rule,$a->preview($rule)['hash'],5));
            foreach ($a->dashboard()['jobs'] as $j) self::assertSame('done',$a->step($j['event_id']));
        }
        self::assertSame(10,$a->dashboard()['used']);
        $id = $this->one('sla')['event_id'];
        $this->reject(fn()=>$a->step($id));
        $this->db->query('UPDATE automation_log SET happened=happened-3601');
        self::assertSame('done',$a->step($id));
    }
}
