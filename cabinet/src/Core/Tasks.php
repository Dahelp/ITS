<?php
declare(strict_types=1);

namespace ITS\Core;

use DomainException;

final class Tasks
{
    private Access $access;
    private Outbox $outbox;

    public function __construct(private Store $store)
    {
        $this->access = new Access($store);
        $this->outbox = new Outbox($store);
    }

    public function create(int $actor, string $context, string $title, ?int $owner, ?int $due, ?string $parent = null): string
    {
        return $this->store->atomic(function () use ($actor,$context,$title,$owner,$due,$parent) {
            $c = $this->store->query('SELECT * FROM contexts WHERE id=?', [$context])->fetch();
            if (!$c) {
                throw new DomainException('denied');
            }
            $this->access->requireScope($actor,$c,'write');
            if ($parent !== null && $this->access->task($actor,$parent,'write')['context_id'] !== $context) {
                throw new DomainException('invalid parent');
            }
            if ($c['kind'] === 'lead' && ($due === null || $owner === null || $owner !== $c['owner'])) {
                throw new DomainException('invalid assignment');
            }
            if ($owner !== null) {
                $this->access->requireScope($owner,array_replace($c,['owner'=>$owner]),'read');
            }
            if (trim($title) === '' || mb_strlen($title) > 240) {
                throw new DomainException('invalid title');
            }
            $id = bin2hex(random_bytes(16));
            $this->store->query(
                'INSERT INTO tasks(id,context_id,team,parent_id,owner,due,title,state) VALUES(?,?,?,?,?,?,?,?)',
                [$id,$context,$c['team'],$parent,$owner,$due,$title,$c['kind'] === 'lead' ? 'ready' : 'backlog']
            );
            $this->outbox->record($actor,$id,$owner,'created');
            return $id;
        });
    }

    public function transition(int $actor, string $id, int $version, string $next, string $note = ''): void
    {
        $this->store->atomic(function () use ($actor,$id,$version,$next,$note) {
            $task = $this->access->task($actor,$id,'write');
            if ($task['version'] !== $version) {
                throw new DomainException('conflict');
            }
            // Strategy must enforce dependencies and review before changing a project task.
            if ($task['kind'] !== 'lead') {
                throw new DomainException('project policy required');
            }
            $edges = [
                'ready'=>['active','blocked','cancelled'], 'active'=>['done','blocked','cancelled'],
                'blocked'=>['ready','cancelled'], 'done'=>['active']
            ];
            $from = $task['state'];
            if (!in_array($next,$edges[$from] ?? [],true)) {
                throw new DomainException('invalid transition');
            }
            if ($next === 'done' && $actor !== $task['owner']) {
                throw new DomainException('denied');
            }
            if (in_array($next,['done','blocked','cancelled'],true) || $from === 'done') {
                $this->saveMaterial($actor,$id,$next === 'done' ? 'result' : 'reason',$note);
            }
            if ($this->store->query('UPDATE tasks SET state=?,version=version+1 WHERE id=? AND version=?',
                [$next,$id,$version])->rowCount() !== 1) {
                throw new DomainException('conflict');
            }
            $this->outbox->record($actor,$id,$task['owner'],$from.'>'.$next);
        });
    }

    private function saveMaterial(int $actor, string $id, string $kind, string $body): string
    {
        if (trim($body) === '' || strlen($body) > 1048576 || !mb_check_encoding($body,'UTF-8')
            || ($kind === 'file' && (new \finfo(FILEINFO_MIME_TYPE))->buffer($body) !== 'text/plain')) {
            throw new DomainException('invalid material');
        }
        $key = bin2hex(random_bytes(16));
        $this->store->query('INSERT INTO materials VALUES(?,?,?,?,?,?)', [$key,$id,$actor,time(),$kind,$body]);
        return $key;
    }

    public function attach(int $actor, string $id, string $kind, string $body): string
    {
        return $this->store->atomic(function () use ($actor,$id,$kind,$body) {
            $task = $this->access->task($actor,$id,'write');
            if (!in_array($kind,['comment','file','check'],true)) {
                throw new DomainException('invalid material');
            }
            $key = $this->saveMaterial($actor,$id,$kind,$body);
            $this->outbox->record($actor,$id,$task['owner'],'added.'.$kind);
            return $key;
        });
    }

    public function material(int $actor, string $key): string
    {
        $row = $this->store->query('SELECT task_id,body FROM materials WHERE id=?', [$key])->fetch();
        if (!$row) {
            throw new DomainException('denied');
        }
        $this->access->task($actor,$row['task_id'],'read');
        return $row['body'];
    }

    public function day(int $actor, int $now): array
    {
        $items = [];
        foreach ($this->store->query("SELECT id FROM tasks WHERE owner=? AND state NOT IN ('done','cancelled')
            ORDER BY due IS NULL,due,id", [$actor])->fetchAll() as $row) {
            try {
                $task = $this->access->task($actor,$row['id'],'read');
                $task['overdue'] = $task['due'] !== null && $task['due'] < $now;
                $items[] = $task;
            } catch (DomainException) {
                continue;
            }
        }
        return $items;
    }
}
