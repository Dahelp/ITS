<?php
declare(strict_types=1);

namespace ITS\Strategy;

use ITS\Core\{Store,Access,Tasks,Outbox};
use DomainException;

final class GraphService
{
    private Store $db;

    public function __construct(private Policy $p)
    {
        $this->db = $p->db;
    }

    public function goal(array $d): int
    {
        $this->p->check('team');
        $start = GraphModel::date($d['starts'] ?? null);
        $end = GraphModel::date($d['ends'] ?? null);
        $target = GraphModel::number($d['target'] ?? null);
        if (!$start || !$end || $start >= $end || $target===null) throw new DomainException('Проверьте период и цель');
        $this->db->query('INSERT INTO goals(team,owner,title,starts,ends,baseline,target,unit,method,source,refreshed)
            VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$this->p->team,$this->p->actor,GraphModel::text($d['title'] ?? null),
            $start,$end,GraphModel::number($d['baseline'] ?? null),$target,GraphModel::text($d['unit'] ?? null),
            GraphModel::text($d['method'] ?? null),GraphModel::text($d['source'] ?? null),time()]);
        return (int)$this->db->db->lastInsertId();
    }

    public function initiative(array $d): string
    {
        $this->p->check('team');
        return $this->db->atomic(function () use ($d) {
            $goals = array_unique((array)($d['goals'] ?? []));
            if (!$goals) throw new DomainException('Выберите цель');
            $id = bin2hex(random_bytes(16));
            $this->db->query("INSERT INTO contexts VALUES(?,?,'initiative',?)",[$id,$this->p->team,$this->p->actor]);
            $this->db->query('INSERT INTO initiatives VALUES(?,?,?,?,?,?,?)',[$id,GraphModel::text($d['title'] ?? null),
                $d['hypothesis'] ?? '',$d['effect'] ?? '',$d['effort'] ?? null,$d['risk'] ?? null,null]);
            foreach ($goals as $goal) {
                if (!$this->db->query('INSERT INTO objectives SELECT ?,id FROM goals WHERE id=? AND team=?',
                    [$id,$goal,$this->p->team])->rowCount()) throw new DomainException('Цель недоступна');
            }
            return $id;
        });
    }

    public function create(array $d): string
    {
        $this->p->check('team');
        return $this->db->atomic(function () use ($d) {
            $context = $d['initiative'] ?? '';
            if (!$this->db->query('SELECT 1 FROM initiatives i JOIN contexts c ON i.id=c.id WHERE i.id=? AND c.team=? AND i.id NOT IN (SELECT object_id FROM archived_imports)',
                [$context,$this->p->team])->fetchColumn()) throw new DomainException('Выберите инициативу');
            $owner = empty($d['owner']) ? null : (int)$d['owner'];
            $reviewer = empty($d['reviewer']) ? null : (int)$d['reviewer'];
            $this->p->member($owner);
            $this->p->member($reviewer);
            $opens = GraphModel::date($d['opens'] ?? null);
            $closes = GraphModel::date($d['closes'] ?? null);
            if ($opens && $closes && $opens >= $closes) throw new DomainException('Проверьте окно выполнения');
            $direction = $d['direction'] ?? 'Разработка';
            $priority = $d['priority'] ?? 'P2';
            if (!in_array($direction,GraphModel::DIRECTIONS,true) || !in_array($priority,['P1','P2','P3'],true)) {
                throw new DomainException('Проверьте направление и приоритет');
            }
            $parent = ($d['parent'] ?? '') ?: null;
            $id = (new Tasks($this->db))->create($this->p->actor,$context,GraphModel::text($d['title'] ?? null),
                $owner,GraphModel::date($d['due'] ?? null),$parent);
            $this->db->query('INSERT INTO work(task,reviewer,criteria,direction,priority,description,opens,closes,personal,estimate)
                VALUES(?,?,?,?,?,?,?,?,?,?)',[$id,$reviewer,trim($d['criteria'] ?? ''),$direction,$priority,
                $d['description'] ?? '',$opens,$closes,(int)!empty($d['personal']),GraphModel::number($d['estimate'] ?? null)]);
            if ($parent) $this->edge($parent,$id,$this->p->task($parent)['version']);
            if (!empty($d['predecessor'])) $this->edge($id,$d['predecessor'],1);
            $this->p->log($id,'Задача создана');
            return $id;
        });
    }

    public function edge(string $id, string $before, int $version, bool $remove=false): void
    {
        $this->p->check('team');
        $this->db->atomic(function () use ($id,$before,$version,$remove) {
            $row = $this->p->lock($id,$version);
            $this->p->task($before);
            if (in_array($row['state'],['done','cancelled'],true)) throw new DomainException('Сначала откройте задачу');
            if ($remove) {
                $this->db->query('DELETE FROM edges WHERE predecessor=? AND dependent=?',[$before,$id]);
            } else {
                $cycle = $this->db->query('WITH RECURSIVE reach(x) AS (SELECT ? UNION
                    SELECT dependent FROM edges JOIN reach ON predecessor=x)
                    SELECT 1 FROM reach WHERE x=?',[$id,$before])->fetchColumn();
                if ($cycle) throw new DomainException('Зависимость образует цикл',409);
                $this->db->query('INSERT INTO edges VALUES(?,?) ON CONFLICT DO NOTHING',[$before,$id]);
            }
            $this->p->log($id,$remove?'Зависимость снята':'Добавлена зависимость');
        });
    }

    public function blockers(array $t, int $now): array
    {
        $reasons = [];
        if (!$t['owner'] || !$t['reviewer'] || trim($t['criteria'])==='') $reasons[]='Заполнить назначение и критерии';
        if ($t['owner'] && $t['reviewer']===$t['owner'] && !$t['personal']) $reasons[]='Нужен другой проверяющий';
        if ($t['opens'] && $now<$t['opens']) $reasons[]='Рано начинать';
        if ($t['closes'] && $now>=$t['closes']) $reasons[]='Окно закрыто';
        if ($this->db->query("WITH RECURSIVE deps(x) AS (SELECT predecessor FROM edges WHERE dependent=?
            UNION SELECT predecessor FROM edges JOIN deps ON dependent=x)
            SELECT 1 FROM deps JOIN tasks ON tasks.id=x WHERE state<>'done'",[$t['id']])->fetchColumn()) {
            $reasons[]='Ожидает предыдущую задачу';
        }
        return $reasons;
    }

    public function edit(string $id, int $version, array $d): void
    {
        $this->p->check('team');
        $this->db->atomic(function () use ($id,$version,$d) {
            $t = $this->p->lock($id,$version);
            if (!in_array($t['state'],['backlog','blocked','ready','active'],true)) throw new DomainException('Редактирование закрыто');
            $owner = (int)($d['owner'] ?? 0);
            $reviewer = (int)($d['reviewer'] ?? 0);
            $this->p->member($owner);
            $this->p->member($reviewer);
            $due = GraphModel::date($d['due'] ?? null);
            $title = GraphModel::text($d['title'] ?? '');
            if (mb_strlen($title)>240) throw new DomainException('Сократите название');
            $this->db->query('UPDATE tasks SET owner=?,due=?,title=? WHERE id=?',[$owner,$due,$title,$id]);
            $this->db->query('UPDATE work SET reviewer=?,criteria=? WHERE task=?',
                [$reviewer,GraphModel::text($d['criteria'] ?? ''),$id]);
            $fmt = static fn($stamp)=>$stamp ? date('d.m.Y H:i',$stamp) : 'без срока';
            $this->p->log($id,'Правка · срок '.$fmt($t['due']).' → '.$fmt($due).' · исполнитель '.$owner);
        });
    }
}
