<?php
declare(strict_types=1);

namespace ITS\CRM;

use ITS\Core\{Access,Outbox,Store,Tasks};
use DomainException;

final class QualificationService
{
    private Access $access;

    public function __construct(private Store $db)
    {
        $this->access = new Access($db);
    }

    private function lead(int $actor, string $id, string $action = 'read'): array
    {
        $row = $this->db->query("SELECT l.*,c.kind,c.owner,k.name AS client_name FROM leads l
            LEFT JOIN clients k ON k.id=l.client_id AND k.team=l.team JOIN contexts c
            ON c.id=l.number AND c.team=l.team WHERE l.number=? AND c.kind='lead'",[$id])->fetch();
        if (!$row) {
            throw new DomainException('hidden');
        }
        try {
            $this->access->requireScope($actor,$row,'read');
        } catch (DomainException) {
            throw new DomainException('hidden');
        }
        $this->access->requireScope($actor,$row,$action);
        $row['snapshot'] = json_decode($row['snapshot'],true,16,JSON_THROW_ON_ERROR);
        return $row;
    }

    public function card(int $actor, string $id): array
    {
        $lead = $this->lead($actor,$id);
        $data = $lead['snapshot'];
        unset($lead['snapshot'],$lead['intent'],$lead['digest']);
        $lead['phone'] = '••• '.substr($data['phone'] ?? '',-4);
        $lead['product'] = $data['product'] ?? null;
        $lead['quantity'] = $data['quantity'] ?? null;
        $order = $this->db->db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'a.rowid' : 'a.event_id';
        $lead['history'] = $this->db->query('SELECT a.actor,a.happened,a.change_code FROM activity a
            LEFT JOIN tasks t ON t.id=a.task_id WHERE a.lead_id=? OR t.context_id=?
            ORDER BY a.happened,'.$order,[$id,$id])->fetchAll();
        $lead['tasks'] = $this->db->query('SELECT id,title,owner,due,state,version FROM tasks
            WHERE context_id=? ORDER BY due,id',[$id])->fetchAll();
        return $lead;
    }

    public function candidates(int $actor, string $id): array
    {
        $lead = $this->lead($actor,$id,'team');
        $matches = [];
        foreach (QualificationModel::contacts($lead['snapshot']) as $kind=>$value) {
            $rows = $this->db->query('SELECT c.id,c.name FROM clients c JOIN contacts k
                ON c.id=k.client_id AND c.team=k.team WHERE c.team=? AND k.kind=? AND k.normalized=?
                ORDER BY c.id',[$lead['team'],$kind,$value]);
            foreach ($rows as $row) {
                $matches[$row['id']] ??= $row;
                $matches[$row['id']]['matches'][] = $kind;
            }
        }
        return array_values($matches);
    }

    public function change(int $actor, string $id, int $version, string $action, array $data): array
    {
        return $this->db->atomic(function () use ($actor,$id,$version,$action,$data) {
            $lead = $this->lead($actor,$id,'write');
            if ($action !== 'transition') {
                $this->access->requireScope($actor,$lead,'team');
            }
            if ($this->db->query('UPDATE leads SET version=version+1 WHERE number=? AND version=?',
                [$id,$version])->rowCount() !== 1) {
                throw new DomainException('conflict');
            }
            if ($lead['status'] === 'closed') {
                throw new DomainException('closed');
            }
            $owner = $lead['owner'];
            if ($action === 'assign') {
                $owner = $data['owner'] ?? null;
                if (!is_int($owner)) {
                    throw new DomainException('invalid');
                }
                try {
                    $scope = array_replace($lead,['owner'=>$owner]);
                    $this->access->requireScope($owner,$scope,'manager');
                    $this->access->requireScope($owner,$scope,'write');
                } catch (DomainException) {
                    throw new DomainException('invalid manager');
                }
                $this->db->query('UPDATE contexts SET owner=? WHERE id=?',[$owner,$id]);
                $this->db->query("UPDATE tasks SET owner=?, version=version+1 WHERE context_id=?
                    AND state NOT IN ('done','cancelled')",[$owner,$id]);
                $change = 'assign.'.($lead['owner'] ?? 'none').'>'.$owner;
            } elseif ($action === 'link-client') {
                $change = $this->link($actor,$lead,$data);
            } elseif ($action === 'transition') {
                $change = $this->transition($actor,$lead,$data);
            } else {
                throw new DomainException('invalid action');
            }
            (new Outbox($this->db))->record($actor,$id,$owner,$change,'lead');
            return $this->card($actor,$id);
        });
    }

    private function link(int $actor, array $lead, array $data): string
    {
        $id = $lead['number'];
        $team = $lead['team'];
        $candidate = $data['candidateId'] ?? null;
        if (($candidate === null) === !isset($data['newClient'])) {
            throw new DomainException('choose one');
        }
        if ($candidate !== null) {
            if (!in_array($candidate,array_column($this->candidates($actor,$id),'id'),true)) {
                throw new DomainException('invalid candidate');
            }
            $event = 'link.';
        } else {
            $event = 'create.';
            $candidate = bin2hex(random_bytes(16));
            $name = QualificationModel::required($data['newClient'],160);
            $this->db->query('INSERT INTO clients VALUES(?,?,?)',[$candidate,$team,$name]);
            foreach (QualificationModel::contacts($lead['snapshot']) as $kind=>$value) {
                $this->db->query('INSERT INTO contacts VALUES(?,?,?,?,?)',
                    [$candidate,$team,$kind,$lead['snapshot'][$kind],$value]);
            }
        }
        $this->db->query('UPDATE leads SET client_id=? WHERE number=?',[$candidate,$id]);
        return $event.$candidate;
    }

    private function transition(int $actor, array $lead, array $data): string
    {
        $id = $lead['number'];
        $from = $lead['status'];
        $to = $data['status'] ?? '';
        if ($to === 'working' && $from === 'new' && $lead['owner'] !== null) {
            $this->db->query("UPDATE leads SET status='working' WHERE number=?",[$id]);
        } elseif ($to === 'qualified' && $from === 'working') {
            $need = QualificationModel::required($data['need'] ?? null);
            $task = $data['nextTask'] ?? null;
            if (!is_array($task) || !is_int($task['due'] ?? null) || $task['due'] <= 0
                || ($task['owner'] ?? null) !== $lead['owner'] || $lead['owner'] === null) {
                throw new DomainException('invalid next task');
            }
            $this->db->query("UPDATE leads SET status='qualified',need=? WHERE number=?",[$need,$id]);
            (new Tasks($this->db))->create($actor,$id,QualificationModel::required($task['title'] ?? null,240),
                $task['owner'],$task['due']);
        } elseif ($to === 'closed') {
            $reason = QualificationModel::required($data['reason'] ?? null);
            if ($this->db->query("SELECT 1 FROM tasks WHERE context_id=? AND state NOT IN ('done','cancelled')",
                [$id])->fetchColumn()) {
                throw new DomainException('open tasks');
            }
            $this->db->query("UPDATE leads SET status='closed',reason=? WHERE number=?",[$reason,$id]);
        } else {
            throw new DomainException('invalid transition');
        }
        return $from.'>'.$to;
    }
}
