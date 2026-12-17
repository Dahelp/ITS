<?php
declare(strict_types=1);

namespace ITS\Strategy;

use ITS\Core\{Store,Access,Tasks,Outbox};
use DomainException;

final class Policy
{
    public function __construct(public readonly Store $db, public readonly int $actor, public readonly int $team) {}

    public function check(string $action = 'read', ?int $owner = null): void
    {
        (new Access($this->db))->requireScope($this->actor,[
            'team'=>$this->team,'kind'=>'initiative','owner'=>$owner ?? $this->actor
        ],$action);
    }

    public function has(string $action): bool
    {
        try {
            $this->check($action);
            return true;
        } catch (DomainException) {
            return false;
        }
    }

    public function member(?int $actor): void
    {
        if ($actor !== null) {
            (new self($this->db,$actor,$this->team))->check('write');
        }
    }

    public function task(string $id): array
    {
        $row = $this->db->query('SELECT t.*,w.*,i.title AS initiative FROM tasks t JOIN work w ON t.id=w.task
            JOIN initiatives i ON i.id=t.context_id WHERE t.id=? AND t.team=? AND t.id NOT IN (SELECT object_id FROM archived_imports)',[$id,$this->team])->fetch();
        $this->check();
        if (!$row || (!$this->has('team') && $row['owner'] !== $this->actor
            && !($row['state']==='review' && $row['reviewer']===$this->actor))) {
            throw new DomainException('Нет доступа к задаче');
        }
        return $row;
    }

    public function log(string $id, string $change): void
    {
        $t = $this->db->query('SELECT owner,state FROM tasks WHERE id=?',[$id])->fetch();
        $recipient = $t['state']==='review'
            ? $this->db->query('SELECT reviewer FROM work WHERE task=?',[$id])->fetchColumn() : $t['owner'];
        $this->db->query('INSERT INTO work_log(task,actor,happened,change) VALUES(?,?,?,?)',
            [$id,$this->actor,time(),$change]);
        (new Outbox($this->db))->record($this->actor,$id,$recipient,'strategy.change');
    }

    public function lock(string $id, int $version): array
    {
        $this->check('write');
        $row = $this->task($id);
        if (!$this->db->query('UPDATE tasks SET version=version+1 WHERE id=? AND version=?',[$id,$version])->rowCount()) {
            throw new DomainException('Данные изменились. Обновите карточку.',409);
        }
        return $row;
    }
}
