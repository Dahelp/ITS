<?php
declare(strict_types=1);

namespace ITS\Strategy;

use ITS\Core\{Store,Access,Tasks,Outbox};
use DomainException;

final class WorkspaceService
{
    public function __construct(private Policy $p) {}

    public function rows(array $filters=[], ?int $clock=null): array
    {
        $this->p->check();
        $now = $clock ?? time();
        $graph = new GraphService($this->p);
        $items = [];
        $ids = $this->p->db->query('SELECT t.id FROM tasks t JOIN work w ON t.id=w.task
            WHERE t.team=? ORDER BY w.priority,t.due IS NULL,t.due,t.rowid',[$this->p->team]);
        foreach ($ids as $item) {
            try {
                $t = $this->p->task($item['id']);
            } catch (DomainException) {
                continue;
            }
            $open = !in_array($t['state'],['done','cancelled'],true);
            $blockers = $graph->blockers($t,$now);
            $t['overdue'] = $open && $t['due'] && $t['due']<$now;
            $t['reasons'] = $blockers;
            $t['display'] = match (true) {
                !$open=>$t['state'], $t['state']==='blocked'=>'blocked',
                !$t['owner']=>'backlog', (bool)$blockers=>'blocked',
                $t['state']==='backlog'=>'ready', default=>$t['state']
            };
            $q = trim($filters['q'] ?? '');
            if ($q!=='' && mb_stripos($t['title'].' '.$t['initiative'].' '.$t['description'],$q)===false) continue;
            foreach (['display','owner','priority','direction','context_id'] as $key) {
                if (($filters[$key] ?? '')!=='' && (string)$t[$key] !== (string)$filters[$key]) continue 2;
            }
            if (!empty($filters['late']) && !$t['overdue']) continue;
            if (!empty($filters['day']) && (!$open || $t['owner']!==$this->p->actor)) continue;
            $items[$t['id']] = $t;
        }
        return $items;
    }

    public function materials(string $id): array
    {
        $this->p->task($id);
        return $this->p->db->query('SELECT r.* FROM links l JOIN resources r ON l.resource=r.id
            WHERE l.task=? AND r.team=? AND (r.restricted=0 OR CAST(? AS INTEGER)=1)',
            [$id,$this->p->team,(int)$this->p->has('team')])->fetchAll();
    }

    public function bulk(array $ids, string $priority, ?string $token=null): array
    {
        $this->p->check('bulk');
        $this->p->check('team');
        if (!$ids || !in_array($priority,['P1','P2','P3'],true)) throw new DomainException('Выберите задачи');
        return $this->p->db->atomic(function () use ($ids,$priority,$token) {
            $items = [];
            foreach (array_unique($ids) as $id) {
                $row = $this->p->task($id);
                $items[$id] = [$row['version'],$row['title']];
            }
            $hash = hash('sha256',serialize([$this->p->actor,$priority,$items]));
            if ($token!==null) {
                if (!hash_equals($hash,$token)) throw new DomainException('Предпросмотр устарел',409);
                foreach ($items as $id=>[$version]) {
                    $this->p->lock($id,$version);
                    $this->p->db->query('UPDATE work SET priority=? WHERE task=?',[$priority,$id]);
                    $this->p->log($id,'Приоритет изменён на '.$priority);
                }
            }
            return [$hash,$items];
        });
    }
}
