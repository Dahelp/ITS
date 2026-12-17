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

    private function fields(string $code, array $row): array
    {
        $title = GraphModel::text($row['title'] ?? null);
        if (!isset($row['parent'])) return ['title'=>$title,'effect'=>GraphModel::text($row['effect'] ?? null)];
        return ['title'=>$title,'parent'=>$row['parent'],'description'=>$code.' · '.$row['rank'],
            'priority'=>match ($row['rank']) {'P0','P1'=>'P1','P3'=>'P3',default=>'P2'},
            'direction'=>match (explode('-',$code)[0]) {
                'SEO'=>'SEO','ANA','REP'=>'Аналитика','CAT'=>'Каталог','CMS'=>'Контент',
                'CRM'=>'Продажи','INT'=>'Интеграции','OPS','RET','SYS'=>'Эксплуатация',default=>'Разработка'
            }];
    }

    private function snapshot(string $id, bool $task): array
    {
        $sql = $task ? "SELECT t.title,o.code AS parent,w.description,w.priority,w.direction,t.version
            FROM tasks t JOIN work w ON t.id=w.task LEFT JOIN origins o ON o.team=t.team AND o.object_id=t.context_id
            WHERE t.id=? AND t.team=?" : "SELECT i.title,i.effect FROM initiatives i JOIN contexts c ON i.id=c.id
            WHERE i.id=? AND c.team=?";
        $row = $this->p->db->query($sql,[$id,$this->p->team])->fetch();
        if (!$row) throw new DomainException('Не найден объект реестра');
        return $row;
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
            $incoming = $this->fields($code,$row);
            $local = $old ? $this->snapshot($old['object_id'],isset($row['parent'])) : [];
            $hidden = $old && $db->query('SELECT 1 FROM archived_imports WHERE object_id=?',[$old['object_id']])->fetchColumn();
            $base = $old ? json_decode($old['base'],true) : [];
            // First-generation imports tracked only the title. Do not overwrite any unknown baseline.
            if ($old && !is_array($base)) $base = ['title'=>$old['base']]+$incoming;
            $changed = $conflicts = [];
            if ($old) foreach ($incoming as $field=>$value) {
                if ($base[$field] === $value) continue;
                $changed[$field] = $value;
                if ($local[$field] !== $base[$field] && $local[$field] !== $value) $conflicts[] = $field;
            }
            $state = match (true) {
                !$old=>'create', (bool)$conflicts=>'conflict', $hidden=>'restore',
                (bool)$changed || $old['source']!==$row['source']=>'update', default=>'skip'
            };
            $plan[$code] = [$state,$row,$local,$old,$changed,$conflicts,$hidden];
        }
        return [hash('sha256',serialize([$goal,$this->p->actor,$plan])),$plan];
    }

    private function write(string $id, array $fields): void
    {
        $db = $this->p->db;
        if (!array_key_exists('parent',$fields)) {
            $db->query('UPDATE initiatives SET title=?,effect=? WHERE id=?',[$fields['title'],$fields['effect'],$id]);
            return;
        }
        $context = $db->query('SELECT i.id FROM origins o JOIN initiatives i ON i.id=o.object_id
            WHERE team=? AND code=? AND NOT EXISTS(SELECT 1 FROM archived_imports WHERE object_id=i.id)',
            [$this->p->team,$fields['parent']])->fetchColumn();
        if (!$context) throw new DomainException('Инициатива недоступна');
        $db->query('UPDATE tasks SET title=?,context_id=?,version=version+1 WHERE id=?',[$fields['title'],$context,$id]);
        $db->query('UPDATE work SET description=?,priority=?,direction=? WHERE task=?',
            [$fields['description'],$fields['priority'],$fields['direction'],$id]);
        $this->p->log($id,'Обновление из реестра');
    }

    public function apply(array $rows, int $goal, string $token, array $choices=[]): int
    {
        $this->p->check('write');
        $db = $this->p->db;
        $graph = new GraphService($this->p);
        return $db->atomic(function () use ($db,$graph,$rows,$goal,$token,$choices) {
            [$hash,$plan] = $this->preview($rows,$goal);
            if (!hash_equals($hash,$token)) throw new DomainException('Предпросмотр устарел',409);
            $changes = [];
            $map = [];
            foreach ($plan as $key=>[$state,$row,$local,$old,$changed,$conflicts,$hidden]) {
                $task = isset($row['parent']);
                $incoming = $this->fields($key,$row);
                $id = $old['object_id'] ?? null;
                if ($state==='create') {
                    if ($task && !isset($map[$row['parent']])) throw new DomainException('Проверьте порядок инициатив');
                    $id = $task ? $graph->create(['initiative'=>$map[$row['parent']],'parent'=>null]+$incoming)
                        : $graph->initiative(['goals'=>[$goal]]+$incoming);
                }
                $map[$key] = $id;
                if ($state==='skip') continue;
                foreach ($conflicts as $field) {
                    $selection = $choices[$key] ?? [];
                    $choice = is_array($selection) ? ($selection[$field] ?? '') : $selection;
                    if (!in_array($choice,['local','incoming'],true)) throw new DomainException('Выберите версию для '.$key);
                    if ($choice==='local') unset($changed[$field]);
                }
                if ($hidden) $db->query('DELETE FROM archived_imports WHERE object_id=?',[$id]);
                if ($changed) $this->write($id,$changed+$local);
                $db->query('INSERT INTO origins VALUES(?,?,?,?,?,?) ON CONFLICT(team,code) DO UPDATE SET
                    base=excluded.base,revision=excluded.revision,source=excluded.source',
                    [$this->p->team,$key,$id,json_encode($incoming,JSON_THROW_ON_ERROR),hash('sha256',serialize($row)),$row['source']]);
                $changes[$key] = ['id'=>$id,'before'=>$local,'after'=>$this->snapshot($id,$task),'old'=>$old,
                    'hidden'=>$hidden,'revision'=>hash('sha256',serialize($row))];
            }
            if ($changes) $db->query('INSERT INTO batches VALUES(?,?,?,?,?)',
                [bin2hex(random_bytes(16)),$this->p->team,$this->p->actor,time(),json_encode($changes,JSON_THROW_ON_ERROR)]);
            return count($changes);
        });
    }

    public function latest(): ?array
    {
        $this->p->check('team');
        $row = $this->p->db->query('SELECT * FROM batches WHERE team=?
            AND id NOT IN (SELECT batch FROM import_undo) ORDER BY rowid DESC LIMIT 1',[$this->p->team])->fetch();
        if (!$row) return null;
        $row['changes'] = json_decode($row['changes'],true,512,JSON_THROW_ON_ERROR);
        return isset(array_values($row['changes'])[0]['after']) ? $row : null;
    }

    public function undo(string $batch): array
    {
        $this->p->check('write');
        $db = $this->p->db;
        return $db->atomic(function () use ($batch,$db) {
            $last = $this->latest();
            if (!$last || $last['id']!==$batch) throw new DomainException('Пакет уже изменён',409);
            $kept = [];
            foreach (array_reverse($last['changes'],true) as $key=>$change) {
                $id = $change['id'];
                $task = isset($change['after']['version']);
                $current = $this->snapshot($id,$task);
                $revision = $db->query('SELECT revision FROM origins WHERE team=? AND code=?',[$this->p->team,$key])->fetchColumn();
                $linked = $task ? $db->query('SELECT EXISTS(SELECT 1 FROM edges WHERE predecessor=? OR dependent=?)
                    OR EXISTS(SELECT 1 FROM materials WHERE task_id=?) OR EXISTS(SELECT 1 FROM tasks WHERE parent_id=?)
                    OR EXISTS(SELECT 1 FROM links WHERE task=?) OR EXISTS(SELECT 1 FROM occurrences WHERE template=? OR task=?)',
                    array_fill(0,7,$id))->fetchColumn() :
                    $db->query('SELECT 1 FROM tasks WHERE context_id=? AND id NOT IN (SELECT object_id FROM archived_imports)',[$id])->fetchColumn();
                if ($revision!==$change['revision'] || $current!==$change['after'] ||
                    ($linked && ($task || !$change['old'] || $change['hidden']))) {
                    $kept[] = $key;
                    continue;
                }
                if ($change['old']) {
                    if ($current!==$change['before']) $this->write($id,$change['before']);
                    $old = $change['old'];
                    $db->query('UPDATE origins SET base=?,revision=?,source=? WHERE team=? AND code=?',
                        [$old['base'],$old['revision'],$old['source'],$this->p->team,$key]);
                }
                if (!$change['old'] || $change['hidden']) {
                    $db->query('INSERT INTO archived_imports VALUES(?,?)',[$id,$batch]);
                }
            }
            $db->query('INSERT INTO import_undo VALUES(?,?,?,?)',[$batch,$this->p->actor,time(),json_encode($kept)]);
            return $kept;
        });
    }
}
