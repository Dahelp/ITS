<?php
declare(strict_types=1);

namespace ITS\Strategy;

use ITS\Core\{Store,Access,Tasks,Outbox};
use DomainException;

final class ReviewService
{
    public function __construct(private Policy $p) {}

    public function move(string $id, int $version, string $action, string $note='', bool $self=false, ?int $clock=null): void
    {
        $db = $this->p->db;
        $now = $clock ?? time();
        $actor = $this->p->actor;
        $db->atomic(function () use ($id,$version,$action,$note,$self,$now,$actor,$db) {
            $t = $this->p->lock($id,$version);
            $from = $t['state'];
            $next = match ($action) {
                'start'=>in_array($from,['ready','backlog','blocked'],true) ? 'active' : null,
                'submit'=>$from==='active' ? 'review' : null,
                'accept'=>$from==='review' ? 'done' : null,
                'return'=>$from==='review' ? 'active' : null,
                'reopen'=>$from==='done' ? 'active' : null,
                'block'=>in_array($from,['ready','backlog','active'],true) ? 'blocked' : null,
                'cancel'=>!in_array($from,['done','cancelled'],true) ? 'cancelled' : null,
                default=>null
            };
            if (!$next) throw new DomainException('Переход недоступен');
            if (in_array($action,['start','submit','accept'],true)) {
                $reasons = (new GraphService($this->p))->blockers($t,$now);
                if ($reasons) throw new DomainException(implode(', ',$reasons));
            }
            if ($action!=='start') $note = GraphModel::text($note);
            if (in_array($action,['start','submit','block'],true)) {
                if ($t['owner']!==$actor) throw new DomainException('Только исполнитель');
            } elseif (in_array($action,['accept','return'],true)) {
                if ($t['reviewer']!==$actor || ($actor===$t['owner'] && (!$t['personal'] || !$self))) {
                    throw new DomainException('Нужна проверка назначенным сотрудником');
                }
                $db->query("UPDATE reviews SET decision=?,reviewer=?,decided=?,conclusion=?,self_check=?
                    WHERE task=? AND decision='pending'",[$action==='accept'?'accepted':'returned',$actor,$now,$note,
                    (int)($actor===$t['owner']),$id]);
            } else {
                $this->p->check('team');
                if ($from==='review') $db->query("UPDATE reviews SET decision='cancelled',conclusion=?,decided=?,reviewer=?
                    WHERE task=? AND decision='pending'",[$note,$now,$actor,$id]);
            }
            if ($action==='submit') {
                $db->query('INSERT INTO reviews(task,author,submitted,evidence) VALUES(?,?,?,?)',[$id,$actor,$now,$note]);
            }
            $db->query('UPDATE tasks SET state=? WHERE id=?',[$next,$id]);
            $this->p->log($id,GraphModel::STATES[$from].' → '.GraphModel::STATES[$next].
                (in_array($action,['block','cancel','reopen'],true) ? ' · '.$note : ''));
        });
    }
}
