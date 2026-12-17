<?php
declare(strict_types=1);

namespace ITS\Automation;

use DomainException;
use ITS\Core\{Access,Outbox,Store,Tasks};
use ITS\CRM\QualificationService;

final class Automation
{
    public const RULES = ['assign'=>'Первый контакт','sla'=>'Напоминание о просрочке'];
    public const LIMIT = 10;
    private Outbox $queue;

    public function __construct(private Store $db, private int $actor)
    {
        $this->queue = new Outbox($db);
    }

    public static function install(Store $db): void
    {
        if (!$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='automation_control'")->fetchColumn()) {
            $db->atomic(fn()=>$db->db->exec(file_get_contents(__DIR__.'/../../database/Automation.sql')));
        }
    }

    private function guard(bool $running=true): bool
    {
        (new Access($this->db))->requireScope($this->actor,['kind'=>'lead','team'=>1,'owner'=>null],'automate');
        $paused = (bool)$this->db->query('SELECT paused FROM automation_control WHERE team=1')->fetchColumn();
        if ($running && $paused) throw new DomainException('Автоматизация приостановлена');
        return $paused;
    }

    private function log(?string $event,string $code): void
    {
        $this->db->query('INSERT INTO automation_log(event_id,actor,happened,outcome) VALUES(?,?,?,?)',
            [$event,$this->actor,time(),$code]);
    }

    private function used(): int
    {
        return $this->db->query("SELECT count(*) FROM automation_log WHERE outcome='done' AND happened>?",[time()-3600])->fetchColumn();
    }

    public function dashboard(): array
    {
        $paused = $this->guard(false);
        $used = $this->used();
        $jobs = $this->db->query("SELECT j.*,o.state,o.attempts,o.available FROM automation_jobs j
            JOIN outbox o USING(event_id) WHERE j.team=1 AND j.result IS NULL ORDER BY o.available,j.event_id")->fetchAll();
        $log = $this->db->query('SELECT l.*,j.rule,j.lead,j.revision,j.manager FROM automation_log l
            LEFT JOIN automation_jobs j USING(event_id) ORDER BY l.id DESC LIMIT 100')->fetchAll();
        return compact('paused','used','jobs','log');
    }

    public function pause(bool $pause): void
    {
        $this->db->atomic(function () use ($pause) {
            $this->guard(false);
            $this->db->query('UPDATE automation_control SET paused=? WHERE team=1',[(int)$pause]);
            $this->log(null,$pause?'pause':'resume');
        });
    }

    private function candidates(string $rule): iterable
    {
        $sql = match ($rule) {
            'assign'=>"SELECT l.number AS lead,l.number AS target,l.version,
                CASE WHEN l.source='search' THEN 12 ELSE 13 END AS manager,l.created+3600 AS due
                FROM leads l JOIN contexts c ON c.id=l.number AND c.team=l.team
                WHERE l.team=1 AND c.kind='lead' AND c.owner IS NULL AND l.status='new'
                AND NOT EXISTS (SELECT 1 FROM tasks WHERE context_id=l.number AND state NOT IN ('done','cancelled'))
                ORDER BY l.created,l.number",
            'sla'=>"SELECT l.number AS lead,t.id AS target,t.version,t.owner AS manager,t.due,t.title
                FROM tasks t JOIN contexts c ON t.context_id=c.id AND t.team=c.team
                JOIN leads l ON l.number=c.id AND l.team=c.team
                WHERE t.team=1 AND c.kind='lead' AND c.owner=t.owner AND l.status!='closed'
                AND t.state NOT IN ('done','cancelled') AND t.due<? ORDER BY t.due,t.id",
            default=>throw new DomainException('Неизвестное правило')
        };
        foreach ($this->db->query($sql,$rule==='sla'?[time()]:[]) as $row) {
            $key = $rule==='assign'?[$rule,$row['target'],$row['version']]:[$rule,$row['target'],$row['manager'],$row['due']];
            $row['fingerprint'] = hash('sha256',json_encode($key,JSON_THROW_ON_ERROR));
            yield $row;
        }
    }

    public function preview(string $rule): array
    {
        $this->guard(false);
        $rows = [];
        foreach ($this->candidates($rule) as $row) {
            if ($this->db->query("SELECT 1 FROM automation_jobs WHERE team=1 AND fingerprint=?
                AND (result IS NULL OR result='done')",[$row['fingerprint']])->fetchColumn()) continue;
            $rows[] = $row;
            if (count($rows)===5) break;
        }
        $hash = hash('sha256',json_encode([$rule,1,$rows],JSON_THROW_ON_ERROR));
        return compact('rows','hash');
    }

    public function enqueue(string $rule,string $hash,int $size): int
    {
        return $this->db->atomic(function () use ($rule,$hash,$size) {
            $this->guard();
            $preview = $this->preview($rule);
            if (!in_array($size,[1,5],true) || !$preview['rows'] || !hash_equals($preview['hash'],$hash)) {
                throw new DomainException('Список изменился. Проверьте предпросмотр.');
            }
            $rows = array_slice($preview['rows'],0,$size);
            foreach ($rows as $r) {
                $event = $this->queue->record($this->actor,$r['lead'],$this->actor,'automation.dispatch','lead');
                $this->db->query('INSERT INTO automation_jobs(event_id,team,rule,revision,lead,target,version,manager,due,fingerprint)
                    VALUES(?,1,?,1,?,?,?,?,?,?)',[$event,$rule,$r['lead'],$r['target'],$r['version'],$r['manager'],$r['due'],$r['fingerprint']]);
                $this->log($event,'queued');
            }
            return count($rows);
        });
    }

    public function replay(string $event): void
    {
        $this->db->atomic(function () use ($event) {
            $this->guard();
            $n = $this->db->query("UPDATE outbox SET state='pending',attempts=0,available=? WHERE event_id=? AND state='dead'
                AND event_id IN (SELECT event_id FROM automation_jobs WHERE team=1 AND result IS NULL)",[time(),$event]);
            if (!$n->rowCount()) throw new DomainException('Повтор недоступен');
            $this->log($event,'replay');
        });
    }

    private function apply(array $job): string
    {
        foreach ($this->candidates($job['rule']) as $r) {
            if ($r['fingerprint']!==$job['fingerprint']) continue;
            if ($job['revision']!==1 || $job['version']!==$r['version'] || $job['manager']!==$r['manager']
                || $job['due']!==$r['due'] || $job['lead']!==$r['lead']) return 'skipped';
            if ($job['rule']==='assign') {
                (new QualificationService($this->db))->change($this->actor,$r['lead'],$r['version'],'assign',['owner'=>$r['manager']]);
                (new Tasks($this->db))->create($this->actor,$r['lead'],'Первый контакт',$r['manager'],$r['due']);
            } else {
                (new Access($this->db))->task($r['manager'],$r['target'],'read');
                $this->queue->record($this->actor,$r['target'],$r['manager'],'sla.overdue');
            }
            return 'done';
        }
        return 'skipped';
    }

    public function step(string $event,bool $simulate=false): string
    {
        $lease = $this->db->atomic(function () use ($event) {
            $this->guard();
            if ($this->used()>=self::LIMIT) throw new DomainException('Достигнут часовой лимит');
            if (!$this->db->query('SELECT 1 FROM automation_jobs WHERE team=1 AND result IS NULL AND event_id=?',[$event])->fetchColumn()) {
                throw new DomainException('Команда недоступна');
            }
            $expired = $this->db->query("UPDATE outbox SET state='dead',lease=NULL WHERE event_id=?
                AND state='leased' AND attempts>=5 AND available<=?",[$event,time()]);
            if ($expired->rowCount()) {
                $this->log($event,'timeout');
                $this->log($event,'dead');
                return null;
            }
            $claim = $this->queue->claim(time(),$event);
            if (!$claim) throw new DomainException('Команда занята или ещё не готова');
            $this->log($event,'claimed');
            return $claim['lease'];
        });
        if ($lease===null) return 'dead';
        try {
            return $this->db->atomic(function () use ($event,$lease,$simulate) {
                $this->guard();
                if ($this->used()>=self::LIMIT) throw new DomainException('limit');
                $job = $this->db->query('SELECT * FROM automation_jobs WHERE event_id=? AND team=1 AND result IS NULL',[$event])->fetch();
                if (!$job) throw new DomainException('stale');
                $result = $this->apply($job);
                if ($simulate) throw new DomainException('simulation');
                $this->queue->finish($lease,true,time());
                $this->db->query('UPDATE automation_jobs SET result=? WHERE event_id=?',[$result,$event]);
                $this->log($event,$result);
                return $result;
            });
        } catch (DomainException | \PDOException $error) {
            return $this->db->atomic(function () use ($lease,$event,$error) {
                $this->queue->finish($lease,false,time());
                $state = $this->db->query('SELECT state FROM outbox WHERE event_id=?',[$event])->fetchColumn();
                $this->log($event,match ($error->getMessage()) {
                    'simulation'=>'simulation','invalid manager','denied'=>'denied','limit'=>'limit',default=>'failed'
                });
                $this->log($event,$state);
                return $state;
            });
        }
    }
}
