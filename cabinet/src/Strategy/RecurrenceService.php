<?php
declare(strict_types=1);

namespace ITS\Strategy;

use ITS\Core\{Store,Access,Tasks,Outbox};
use DomainException;

final class RecurrenceService
{
    public function __construct(private Policy $p) {}

    public function tick(string $id, string $day): string
    {
        $this->p->check('team');
        $period = MetricsService::monday($day);
        $db = $this->p->db;
        return $db->atomic(function () use ($period,$db,$id) {
            $t = $this->p->task($id);
            $prior = $db->query('SELECT task FROM occurrences WHERE template=? AND period=?',[$id,$period])->fetchColumn();
            if ($prior) return $prior;
            $task = (new GraphService($this->p))->create([
                'initiative'=>$t['context_id'],'title'=>$t['title'].' · '.$period,'priority'=>$t['priority'],
                'criteria'=>$t['criteria'],'direction'=>$t['direction'],'owner'=>$t['owner'],'reviewer'=>$t['reviewer'],
                'personal'=>$t['personal'],'due'=>(new \DateTimeImmutable($period,new \DateTimeZone('Europe/Moscow')))
                    ->modify('+7 days')->getTimestamp()-1
            ]);
            $db->query('INSERT INTO occurrences VALUES(?,?,?,?)',[$id,$period,$t['version'],$task]);
            return $task;
        });
    }

    public function observe(string $resource, string $check, string $code, string $event, string $state): string
    {
        $this->p->check('team');
        $team = $this->p->team;
        $db = $this->p->db;
        $key = hash('sha256',serialize([$team,GraphModel::text($resource),GraphModel::text($check),GraphModel::text($code)]));
        GraphModel::text($event);
        return $db->atomic(function () use ($db,$key,$team,$resource,$check,$code,$event,$state) {
            $seen = $db->query('SELECT fingerprint,status FROM observations WHERE team=? AND event=?',[$team,$event])->fetch();
            if ($seen) {
                if ($seen['fingerprint']!==$key || $seen['status']!==$state) throw new DomainException('Конфликт события',409);
                return $key;
            }
            $old = $db->query('SELECT status FROM issues WHERE fingerprint=?',[$key])->fetchColumn();
            if ($state==='failed') {
                $db->query("INSERT INTO issues VALUES(?,?,?,?,?,'failed',1) ON CONFLICT(fingerprint)
                    DO UPDATE SET status='failed',version=version+1",[$key,$team,$resource,$check,$code]);
            } elseif (($state==='pending' && in_array($old,['failed','pending'],true)) || ($state==='confirmed' && $old==='pending')) {
                $db->query('UPDATE issues SET status=?,version=version+1 WHERE fingerprint=?',[$state,$key]);
            } else {
                throw new DomainException('Сначала зарегистрируйте сбой и восстановление');
            }
            $db->query('INSERT INTO observations VALUES(?,?,?,?,?,?)',[$team,$event,$key,$state,time(),$this->p->actor]);
            return $key;
        });
    }
}
