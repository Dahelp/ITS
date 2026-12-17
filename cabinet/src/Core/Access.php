<?php
declare(strict_types=1);

namespace ITS\Core;

final class Access
{
    public function __construct(private Store $store) {}

    public function requireScope(int $actor, array $context, string $action): void
    {
        $grants = $this->store->query(
            'SELECT capability FROM members m JOIN permissions p USING(team,actor)
             WHERE m.active=1 AND m.team=? AND m.actor=?',
            [$context['team'], $actor]
        )->fetchAll(\PDO::FETCH_COLUMN);
        $prefix = $context['kind'].'.';
        $owns = $context['owner'] !== null && (int)$context['owner'] === $actor;
        if (!in_array($prefix.'read', $grants, true) || !in_array($prefix.$action, $grants, true)
            || (!$owns && !in_array($prefix.'team', $grants, true))) {
            throw new \DomainException('denied');
        }
    }

    public function task(int $actor, string $id, string $action): array
    {
        $row = $this->store->query(
            'SELECT t.*, c.kind, c.owner AS context_owner FROM tasks t
             JOIN contexts c ON t.context_id=c.id WHERE t.id=?', [$id]
        )->fetch();
        if (!$row) {
            throw new \DomainException('denied');
        }
        $scope = $row;
        if ($row['kind'] === 'lead') {
            $scope['owner'] = $row['context_owner'];
        }
        $this->requireScope($actor, $scope, $action);
        return $row;
    }
}
