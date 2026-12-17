<?php
declare(strict_types=1);

namespace ITS\Tests\Core;

use ITS\Core\{Access, Outbox, Store, Tasks};
use ITS\Tests\Fixture;
use PHPUnit\Framework\TestCase;

final class IsolationTest extends TestCase
{
    private function rejected(callable $work, string $reason = 'denied'): void
    {
        try {
            $work();
            self::fail('Expected '.$reason);
        } catch (\DomainException $error) {
            self::assertSame($reason,$error->getMessage());
        }
    }

    public function testRevocationAndIsolation(): void
    {
        $db = Fixture::fresh();
        $tasks = new Tasks($db);
        $id = $tasks->create(11,'a','Confirm',12,100);
        $file = $tasks->attach(12,$id,'file','private text');
        self::assertSame('private text',$tasks->material(11,$file));
        foreach ([13,21,99] as $actor) {
            $this->rejected(fn() => $tasks->material($actor,$file));
            $this->rejected(fn() => $tasks->transition($actor,$id,1,'active'));
        }
        $this->rejected(fn() => (new Access($db))->task(11,$id,'export'));
        $this->rejected(fn() => $tasks->attach(12,$id,'file','<html>bad</html>'),'invalid material');
        $db->query('UPDATE members SET active=0 WHERE actor=12');
        $this->rejected(fn() => $tasks->material(12,$file));
        self::assertSame([], $tasks->day(12,101));
    }

    public function testTransitionsAndRollback(): void
    {
        $db = Fixture::fresh();
        $tasks = new Tasks($db);
        $id = $tasks->create(11,'a','Confirm',12,100);
        self::assertFalse($tasks->day(12,100)[0]['overdue']);
        self::assertTrue($tasks->day(12,101)[0]['overdue']);
        $tasks->transition(12,$id,1,'active');
        $this->rejected(fn() => $tasks->transition(12,$id,1,'done','ok'),'conflict');
        $this->rejected(fn() => $tasks->transition(12,$id,2,'done'),'invalid material');
        $tasks->transition(12,$id,2,'done','resolved');
        self::assertSame([], $tasks->day(12,101));
        $db->db->exec("CREATE TRIGGER fail_queue BEFORE INSERT ON outbox BEGIN SELECT RAISE(ABORT,'offline'); END");
        try {
            $tasks->transition(12,$id,3,'active','reopen');
            self::fail('missing rollback');
        } catch (\PDOException $error) {
            self::assertStringContainsString('offline',$error->getMessage());
        }
        self::assertSame('done',$db->query('SELECT state FROM tasks')->fetchColumn());
        self::assertSame(1,$db->query('SELECT count(*) FROM materials')->fetchColumn());
        self::assertSame(3,$db->query('SELECT count(*) FROM activity')->fetchColumn());
    }

    public function testReplayAfterCrash(): void
    {
        $db = Fixture::fresh();
        (new Tasks($db))->create(11,'a','Confirm',12,100);
        $queue = new Outbox($db);
        $now = time();
        $first = $queue->claim($now);
        $sink = [$first['key']=>true];
        self::assertNull($queue->claim($now+1));
        $second = $queue->claim($now+31);
        $sink[$second['key']] = true;
        self::assertCount(1,$sink);
        $this->rejected(fn() => $queue->finish($first['lease'],true,$now+32),'expired lease');
        $queue->finish($second['lease'],true,$now+32);
        self::assertNull($queue->claim($now+100));
    }

    public function testFailedDeliveryStops(): void
    {
        $db = Fixture::fresh();
        (new Tasks($db))->create(11,'a','Confirm',12,100);
        $queue = new Outbox($db);
        $now = time();
        for ($i=0; $i<5; $i++) {
            $lease = $queue->claim($now);
            $queue->finish($lease['lease'],false,$now);
            self::assertNull($queue->claim($now));
            $now += 60;
        }
        self::assertSame('dead',$db->query('SELECT state FROM outbox')->fetchColumn());
        self::assertNull($queue->claim($now));
    }

    public function testRestore(): void
    {
        $db = Fixture::fresh();
        $tasks = new Tasks($db);
        $id = $tasks->create(11,'a','Confirm',12,100);
        $file = $tasks->attach(12,$id,'check','evidence');
        $path = tempnam(sys_get_temp_dir(),'its');
        try {
            $db->query('VACUUM INTO ?',[$path]);
            $tasks->transition(12,$id,1,'active');
            $start = hrtime(true);
            $restored = new Store(new \PDO('sqlite:'.$path));
            $restored->db->exec('PRAGMA foreign_keys=ON');
            self::assertSame('ok',$restored->query('PRAGMA integrity_check')->fetchColumn());
            self::assertSame([],$restored->query('PRAGMA foreign_key_check')->fetchAll());
            $copy = new Tasks($restored);
            self::assertSame('ready',$copy->day(12,101)[0]['state']);
            self::assertSame('evidence',$copy->material(12,$file));
            $this->rejected(fn() => $copy->material(21,$file));
            foreach (['outbox','activity'] as $table) {
                self::assertSame(2,$restored->query("SELECT count(*) FROM $table")->fetchColumn());
            }
            fprintf(STDERR,"Restore and verify: %.2f ms\n",(hrtime(true)-$start)/1e6);
        } finally {
            unset($copy,$restored);
            unlink($path);
        }
    }
}
