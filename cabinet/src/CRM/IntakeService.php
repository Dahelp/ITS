<?php
declare(strict_types=1);

namespace ITS\CRM;

use ITS\Core\{Store,Outbox};

final class IntakeService
{
    public function __construct(private Store $store, private int $team, private int $supervisor) {}

    private function existing(array $data, string $digest): ?array
    {
        $row = $this->store->query('SELECT number,digest,team FROM leads WHERE form=? AND intent=?',
            [$data['form'],$data['intent']])->fetch();
        if (!$row) {
            return null;
        }
        return $row['team'] === $this->team && hash_equals($row['digest'],$digest)
            ? [200,['number'=>$row['number']]] : [409,[]];
    }

    public function accept(array $data, bool $limited): array
    {
        $digest = IntakeModel::digest($data);
        $prior = $this->existing($data,$digest);
        if ($prior) {
            return $prior;
        }
        if ($limited) {
            return [429,[]];
        }
        try {
            return $this->store->atomic(function () use ($data,$digest) {
                $id = bin2hex(random_bytes(16));
                $snapshot = array_intersect_key($data,array_flip(['phone','email','name','comment','consent',
                    'product','quantity','path','landing']));
                $this->store->query("INSERT INTO contexts VALUES(?,?,'lead',NULL)",[$id,$this->team]);
                $this->store->query('INSERT INTO leads(number,team,form,intent,digest,created,source,snapshot)
                    VALUES(?,?,?,?,?,?,?,?)',[$id,$this->team,$data['form'],$data['intent'],$digest,time(),
                    trim($data['source'] ?? '') ?: 'unknown',json_encode($snapshot,JSON_THROW_ON_ERROR)]);
                (new Outbox($this->store))->record(0,$id,$this->supervisor,'lead.created','lead');
                return [201,['number'=>$id]];
            });
        } catch (\PDOException $error) {
            if ($error->getCode() === '23000') {
                return $this->existing($data,$digest) ?? throw $error;
            }
            throw $error;
        }
    }

    public function queue(int $actor): array
    {
        (new \ITS\Core\Access($this->store))->requireScope($actor,
            ['kind'=>'lead','team'=>$this->team,'owner'=>null],'read');
        return $this->store->query("SELECT number,created,source FROM leads l JOIN contexts c ON c.id=l.number
            WHERE l.team=? AND c.owner IS NULL AND l.status='new' ORDER BY created DESC,number",[$this->team])->fetchAll();
    }
}
