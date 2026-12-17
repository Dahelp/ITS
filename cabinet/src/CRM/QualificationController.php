<?php
declare(strict_types=1);

namespace ITS\CRM;

final class QualificationController
{
    public function __construct(private QualificationService $service, private string $csrf)
    {
        if ($csrf === '') {
            throw new \InvalidArgumentException('missing csrf');
        }
    }

    public function handle(?int $actor, string $id, string $action, array $data = [],
        ?int $version = null, string $csrf = ''): array
    {
        if ($actor === null) {
            return [401,[]];
        }
        try {
            if ($action === 'read') {
                return [200,$this->service->card($actor,$id)];
            }
            if ($action === 'candidates') {
                return [200,$this->service->candidates($actor,$id)];
            }
            if (!hash_equals($this->csrf,$csrf)) {
                return [403,[]];
            }
            if (!$version) {
                return [409,[]];
            }
            return [200,$this->service->change($actor,$id,$version,$action,$data)];
        } catch (\PDOException $error) {
            if ($error->getCode() !== '23000') throw $error;
            return [409,[]];
        } catch (\DomainException $error) {
            return [match ($error->getMessage()) {
                'hidden'=>404, 'denied'=>403, 'conflict'=>409, default=>422
            },[]];
        }
    }
}
