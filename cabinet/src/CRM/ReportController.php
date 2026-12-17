<?php
declare(strict_types=1);

namespace ITS\CRM;

final class ReportController
{
    public function __construct(private ReportService $service) {}

    public function handle(?int $actor, int $team, array $filter, bool $export = false): array
    {
        if ($actor === null) {
            return [401,[]];
        }
        try {
            $snapshot = $this->service->snapshot($actor,$team,$filter,time(),$export);
            return [200,$export ? $snapshot['rows'] : $snapshot];
        } catch (\DomainException $error) {
            return [$error->getMessage() === 'denied' ? 403 : 422,[]];
        }
    }
}
