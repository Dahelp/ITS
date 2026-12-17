<?php
declare(strict_types=1);

namespace ITS\Strategy;

use ITS\Core\{Store,Access,Tasks,Outbox};
use DomainException;

final class MetricsService
{
    public function __construct(private Policy $p) {}

    public static function monday(string $day): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d',$day,new \DateTimeZone('Europe/Moscow'));
        if (!$date || $date->format('Y-m-d')!==$day) throw new DomainException('Укажите дату недели');
        return $date->modify('monday this week')->format('Y-m-d');
    }

    private function goal(int $id): array
    {
        $this->p->check('team');
        $row = $this->p->db->query('SELECT * FROM goals WHERE id=? AND team=?',[$id,$this->p->team])->fetch();
        if (!$row) throw new DomainException('Цель недоступна');
        return $row;
    }

    public function record(int $goal, array $data, int $previous): void
    {
        $g = $this->goal($goal);
        $week = self::monday($data['week'] ?? '');
        $value = GraphModel::number($data['value'] ?? null);
        $note = trim($data['note'] ?? '');
        if ($value===null || $previous>0) GraphModel::text($note);
        $complete = $value!==null && !empty($data['complete']);
        $next = (new \DateTimeImmutable($week,new \DateTimeZone('Europe/Moscow')))->modify('+7 days');
        if ($complete && $next->getTimestamp()>time()) throw new DomainException('Неделя ещё не завершена');
        $db = $this->p->db;
        $db->atomic(function () use ($db,$g,$goal,$data,$week,$value,$note,$complete,$previous) {
            $last = $db->query('SELECT MAX(revision) FROM measurements WHERE goal=? AND week=?',[$goal,$week])->fetchColumn();
            if ((int)$last !== $previous) throw new DomainException('Обновите редакцию недели',409);
            $db->query('INSERT INTO measurements(goal,week,revision,value,complete,source,method,filters,received,author,note,zone,unit)
                VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$goal,$week,$previous+1,$value,(int)$complete,
                GraphModel::text($data['source'] ?? null),GraphModel::text($data['method'] ?? null),
                trim($data['filters'] ?? ''),time(),$this->p->actor,$note,'Europe/Moscow',$g['unit']]);
        });
    }

    public function history(int $goal): array
    {
        $g = $this->goal($goal);
        $rows = $this->p->db->query('SELECT * FROM measurements WHERE goal=? ORDER BY week,revision DESC',[$goal])->fetchAll();
        $result = [];
        $prev = null;
        foreach ($rows as $row) {
            $week = $row['week'];
            if (isset($result[$week])) {
                $result[$week]['older'][] = $row;
                continue;
            }
            $row['older'] = [];
            $row['changed'] = $prev && ($prev['method']!==$row['method'] || $prev['source']!==$row['source']
                || $prev['filters']!==$row['filters']);
            $row['delta'] = $row['complete'] && $g['baseline']!==null && $row['source']===$g['source']
                && $row['method']===$g['method'] && $row['filters']==='' ? $row['value']-$g['baseline'] : null;
            $result[$week] = $prev = $row;
        }
        return $result;
    }
}
