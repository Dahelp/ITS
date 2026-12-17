<?php
declare(strict_types=1);

namespace ITS\Dashboard;

use ITS\Automation\Automation;
use ITS\Core\{Access,Store};
use ITS\CRM\{ReportService,SalesService};
use ITS\Insights\Insights;
use ITS\Strategy\{Policy,WorkspaceService};

final class Overview
{
    public function __construct(private Store $db, private int $actor) {}

    private function allowed(string $kind,string $action): bool
    {
        try {
            (new Access($this->db))->requireScope($this->actor,['team'=>1,'kind'=>$kind,'owner'=>null],$action);
            return true;
        } catch (\DomainException) {
            return false;
        }
    }

    public function read(array $enabled,int $now,int $page=1): array
    {
        return $this->db->atomic(fn()=>$this->snapshot($enabled,$now,$page));
    }

    private function snapshot(array $enabled,int $now,int $page): array
    {
        $team = $this->allowed('lead','team');
        $report = (new ReportService($this->db))->snapshot($this->actor,1,
            ['from'=>'1970-01-01','to'=>'9999-12-31','zone'=>'Europe/Moscow'],$now);
        $leads = array_column($report['rows'],null,'number');
        $dates = array_column($report['rows'],'created') ?: [$now];
        $zone = new \DateTimeZone('Europe/Moscow');
        $date = static fn($ts)=>(new \DateTimeImmutable('@'.$ts))->setTimezone($zone);
        $period = ['from'=>$date(min($dates))->format('Y-m-d'),'to'=>$date(max($dates))->modify('+1 day')->format('Y-m-d')];
        $free = array_values(array_filter($leads,static fn($l)=>$l['owner']===null && $l['status']!=='closed'));
        $data = ['team'=>$team,'now'=>$now,'period'=>$period,'total'=>count($leads),'counts'=>$report['countsByStatus'],
            'lateLeads'=>$report['overdueLeadCount'],'free'=>count($free),'first'=>$free[0]['number'] ?? null];
        $work = [];
        $lateCrm = 0;
        foreach ($this->db->query("SELECT id,context_id,title,due,owner FROM tasks WHERE team=1 AND state NOT IN ('done','cancelled')") as $t) {
            if (!isset($leads[$t['context_id']])) continue;
            $t['overdue'] = $t['due']!==null && $t['due']<$now;
            if ($t['overdue']) $lateCrm++;
            $work[] = $t+['kind'=>'lead'];
        }
        $data['lateCrm'] = $lateCrm;
        $policy = new Policy($this->db,$this->actor,1);
        if (!empty($enabled['strategy']) && $policy->has('read')) {
            $rows = (new WorkspaceService($policy))->rows([],$now);
            $stages = array_count_values(array_column($rows,'display'));
            $data['strategy'] = ['stages'=>$stages,'late'=>array_sum(array_column($rows,'overdue')),
                'total'=>count($rows),'team'=>$policy->has('team')];
            foreach ($rows as $row) {
                if (in_array($row['state'],['done','cancelled'],true)) continue;
                $work[] = ['kind'=>'initiative']+array_intersect_key($row,array_flip(['id','context_id','title','due','owner','overdue','display']));
            }
        }
        usort($work,static fn($a,$b)=>[$a['due'] ?? PHP_INT_MAX,$a['id']]<=>[$b['due'] ?? PHP_INT_MAX,$b['id']]);
        $personal = array_values(array_filter($work,fn($t)=>$t['owner']===$this->actor));
        $late = array_values(array_filter($work,static fn($t)=>$t['overdue']));
        foreach (['all'=>$work,'mine'=>$personal,'late'=>$late] as $name=>$list) {
            $pages = max(1,(int)ceil(count($list)/6));
            $current = min($pages,max(1,$page));
            $data['lists'][$name] = ['count'=>count($list),'page'=>$current,'pages'=>$pages,
                'items'=>array_slice($list,($current-1)*6,6)];
        }
        if (!empty($enabled['sales'])) {
            [, $stages] = (new SalesService($this->db,$this->actor))->list();
            $open = array_diff_key($stages,['lost'=>true,'won'=>true]);
            $data['sales'] = ['stages'=>$stages,'open'=>array_sum(array_column($open,'count')),
                'sum'=>array_sum(array_column($open,'sum')),'missing'=>array_sum(array_column($open,'missing'))];
        }
        if (!empty($enabled['catalog']) && $this->allowed('catalog','read')) {
            $data['catalog'] = $this->db->query("SELECT count(*) AS total,coalesce(sum(state!='archived'),0) AS live,
                coalesce(sum(state='review'),0) AS review FROM catalog_pages WHERE team=1")->fetch();
            if ($team && !empty($enabled['insights'])) {
                $source = new Insights($this->db,$this->actor);
                $channels = $source->leads();
                $data['events'] = ['confirmed'=>array_sum(array_column($channels,'confirmed')),
                    'missing'=>array_sum(array_column($channels,'missing'))];
                if (!empty($enabled['orders'])) $data['orders'] = $source->orders();
            }
        }
        if (!empty($enabled['automation']) && $this->allowed('lead','automate')) {
            $panel = (new Automation($this->db,$this->actor))->dashboard();
            $data['queue'] = ['paused'=>$panel['paused'],'count'=>count($panel['jobs']),
                'dead'=>count(array_filter($panel['jobs'],static fn($j)=>$j['state']==='dead'))];
        }
        return $data;
    }
}
