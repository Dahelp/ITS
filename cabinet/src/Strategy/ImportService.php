<?php
declare(strict_types=1);

namespace ITS\Strategy;

use ITS\Core\{Store,Access,Tasks,Outbox};
use DomainException;

final class ImportService
{
    public function __construct(private Policy $p) {}

    public static function registry(): array
    {
        $rows = [];
        foreach (file(dirname(__DIR__,3).'/docs/strategy/registry.md',FILE_IGNORE_NEW_LINES) as $line) {
            $cells = array_map('trim',explode('|',$line));
            $key = $cells[1] ?? '';
            if (preg_match('/^I[0-9]{2}$/D',$key)) {
                $rows[$key] = ['title'=>$cells[2],'effect'=>$cells[3],'source'=>'https://github.com/Dahelp/ITS/blob/6374bb34dcfa6c7570edacf6d5250cd1fe31b1e1/CRM-MASTER-PLAN.md#L206'];
            } elseif (preg_match('/^[A-Z]+-[0-9]{2}$/D',$key)) {
                if (!preg_match('/^\[(.+?)\]\((.+)\)$/',$cells[3],$m)) throw new DomainException('Проверьте реестр');
                $rows[$key] = ['title'=>$cells[4],'parent'=>$cells[2],'rank'=>$m[1],'source'=>$m[2]];
            }
        }
        return $rows;
    }

    public function preview(array $rows, int $goal): array
    {
        $this->p->check('team');
        $db = $this->p->db;
        if (!$db->query('SELECT 1 FROM goals WHERE team=? AND id=?',[$this->p->team,$goal])->fetchColumn()) {
            throw new DomainException('Выберите цель');
        }
        $plan = [];
        foreach ($rows as $code=>$row) {
            $old = $db->query('SELECT * FROM origins WHERE team=? AND code=?',[$this->p->team,$code])->fetch();
            $type = isset($row['parent']) ? 'tasks' : 'initiatives';
            $local = $old ? $db->query("SELECT title FROM $type WHERE id=?",[$old['object_id']])->fetchColumn() : null;
            $state = match (true) {
                !$old=>'create', $old['base']===$row['title']=>'skip',
                $local===$old['base'] || $local===$row['title']=>'update', default=>'conflict'
            };
            $plan[$code] = [$state,$row,$local,$old];
        }
        return [hash('sha256',serialize([$goal,$this->p->actor,$plan])),$plan];
    }

    public function apply(array $rows, int $goal, string $token, array $choices=[]): int
    {
        $db = $this->p->db;
        $graph = new GraphService($this->p);
        return $db->atomic(function () use ($db,$graph,$rows,$goal,$token,$choices) {
            [$hash,$plan] = $this->preview($rows,$goal);
            if (!hash_equals($hash,$token)) throw new DomainException('Предпросмотр устарел',409);
            $changes = [];
            $map = [];
            foreach ($plan as $key=>[$state,$row,$local,$old]) {
                $task = isset($row['parent']);
                $id = $old['object_id'] ?? null;
                if ($state==='create') {
                    $id = $task ? $graph->create(['initiative'=>$map[$row['parent']],'title'=>$row['title'],
                        'description'=>$key.' · '.$row['rank'],
                        'direction'=>match (explode('-',$key)[0]) {
                            'SEO'=>'SEO','ANA','REP'=>'Аналитика','CAT'=>'Каталог','CMS'=>'Контент',
                            'CRM'=>'Продажи','INT'=>'Интеграции','OPS','RET','SYS'=>'Эксплуатация',default=>'Разработка'
                        },'priority'=>match ($row['rank']) {
                            'P0','P1'=>'P1','P3'=>'P3',default=>'P2'
                        }]) : $graph->initiative(['goals'=>[$goal],'title'=>$row['title'],'effect'=>$row['effect']]);
                }
                $map[$key] = $id;
                if ($state==='skip') continue;
                if ($state==='conflict' && !in_array($choices[$key] ?? '',['local','incoming'],true)) {
                    throw new DomainException('Выберите версию для '.$key);
                }
                if ($state==='update' || ($state==='conflict' && $choices[$key]==='incoming')) {
                    $sql = $task ? 'UPDATE tasks SET title=?,version=version+1 WHERE id=?' : 'UPDATE initiatives SET title=? WHERE id=?';
                    $db->query($sql,[$row['title'],$id]);
                    if ($task) $this->p->log($id,'Название обновлено из реестра');
                }
                $db->query('INSERT INTO origins VALUES(?,?,?,?,?,?) ON CONFLICT(team,code) DO UPDATE SET
                    base=excluded.base,revision=excluded.revision,source=excluded.source',
                    [$this->p->team,$key,$id,$row['title'],hash('sha256',serialize($row)),$row['source']]);
                $changes[$key] = [$id,$state,$local,$row['title'],$old];
            }
            if ($changes) $db->query('INSERT INTO batches VALUES(?,?,?,?,?)',
                [bin2hex(random_bytes(16)),$this->p->team,$this->p->actor,time(),json_encode($changes,JSON_THROW_ON_ERROR)]);
            return count($changes);
        });
    }
}
