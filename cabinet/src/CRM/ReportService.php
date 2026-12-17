<?php
declare(strict_types=1);

namespace ITS\CRM;

use ITS\Core\{Access,Store};

final class ReportService
{
    public function __construct(private Store $db) {}

    public function snapshot(int $actor, int $team, array $filter, int $asOf, bool $export = false): array
    {
        $scope = ['kind'=>'lead','team'=>$team,'owner'=>$actor];
        $access = new Access($this->db);
        $access->requireScope($actor,$scope,$export ? 'export' : 'read');
        [$from,$to] = ReportModel::range($filter);
        $where = ['l.team=?','l.created>=?','l.created<?'];
        $args = [$asOf,$team,$from,$to];
        try {
            $access->requireScope($actor,$scope,'team');
        } catch (\DomainException) {
            $where[] = 'c.owner=?';
            $args[] = $actor;
        }
        $owner = $filter['owner'] ?? null;
        if ($owner === 'none') {
            $where[] = 'c.owner IS NULL';
        } elseif ($owner !== null) {
            if (!is_int($owner) || $owner < 1) {
                throw new \DomainException('owner');
            }
            $where[] = 'c.owner=?';
            $args[] = $owner;
        }
        if (isset($filter['source'])) {
            if (!is_string($filter['source']) || strlen($filter['source'])>64) {
                throw new \DomainException('source');
            }
            $where[] = 'l.source=?';
            $args[] = $filter['source'];
        }
        $rows = $this->db->query("SELECT l.number,l.status,l.created,l.source,c.owner,
            EXISTS(SELECT 1 FROM tasks t WHERE t.context_id=l.number AND t.due<?
                AND t.state NOT IN ('done','cancelled')) AS overdue
            FROM leads l JOIN contexts c ON c.id=l.number AND c.team=l.team AND c.kind='lead'
            WHERE ".implode(' AND ',$where).' ORDER BY l.created,l.number',$args)->fetchAll();
        $counts = ['working'=>0,'new'=>0,'qualified'=>0,'closed'=>0];
        foreach ($rows as $row) {
            $counts[$row['status']]++;
        }
        return ['rows'=>$rows,'countsByStatus'=>$counts,'overdueLeadCount'=>array_sum(array_column($rows,'overdue')),
            'asOf'=>$asOf,'zone'=>$filter['zone']];
    }
}
