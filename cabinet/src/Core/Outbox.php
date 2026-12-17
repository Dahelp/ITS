<?php
declare(strict_types=1);

namespace ITS\Core;

final class Outbox
{
    public function __construct(private Store $store) {}

    public function record(int $actor, string $task, ?int $owner, string $change, string $kind = 'task'): string
    {
        $event = bin2hex(random_bytes(16));
        $this->store->query('INSERT INTO activity VALUES(?,?,?,?,?,?)', [$event,$kind === 'task' ? $task : null,$kind === 'lead' ? $task : null,$actor,time(),$change]);
        if ($owner !== null) {
            $this->store->query("INSERT INTO outbox(event_id,recipient,state,available) VALUES(?,?,'pending',?)",
                [$event,$owner,time()]);
        }
        return $event;
    }

    public function claim(int $now, ?string $command = null): ?array
    {
        return $this->store->atomic(function () use ($now,$command) {
            $scope = $command===null
                ? "event_id NOT IN (SELECT event_id FROM activity WHERE change_code='automation.dispatch')"
                : "event_id=? AND event_id IN (SELECT event_id FROM activity WHERE change_code='automation.dispatch')";
            $row = $this->store->query("SELECT * FROM outbox WHERE state IN ('pending','retry','leased')
                AND available<=? AND $scope ORDER BY available,event_id LIMIT 1", $command===null?[$now]:[$now,$command])->fetch();
            if (!$row) {
                return null;
            }
            $token = bin2hex(random_bytes(16));
            $count = $this->store->query("UPDATE outbox SET state='leased', attempts=attempts+1, lease=?, available=?
                WHERE event_id=? AND recipient=? AND state=? AND available<=? AND attempts=?",
                [$token,$now+30,$row['event_id'],$row['recipient'],$row['state'],$now,$row['attempts']])->rowCount();
            return $count ? ['key'=>$row['event_id'].'.'.$row['recipient'],'lease'=>$token] : null;
        });
    }

    public function finish(string $lease, bool $success, int $now): void
    {
        $row = $this->store->query("SELECT attempts FROM outbox WHERE lease=? AND state='leased'", [$lease])->fetch();
        if (!$row) {
            throw new \DomainException('expired lease');
        }
        $status = $success ? 'sent' : ($row['attempts'] >= 5 ? 'dead' : 'retry');
        $updated = $this->store->query('UPDATE outbox SET state=?,available=?,lease=NULL WHERE lease=? AND available>?',
            [$status,$now + 2 ** min(5,$row['attempts']),$lease,$now])->rowCount();
        if ($updated !== 1) {
            throw new \DomainException('expired lease');
        }
    }
}
