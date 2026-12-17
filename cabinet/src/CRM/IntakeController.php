<?php
declare(strict_types=1);

namespace ITS\CRM;

final class IntakeController
{
    public function __construct(private IntakeService $service, private string $secret)
    {
        if (strlen($secret)<32) {
            throw new \InvalidArgumentException('missing signing key');
        }
    }

    public function post(string $body, string $signature, bool $limited = false): array
    {
        if (!hash_equals(hash_hmac('sha256',$body,$this->secret),$signature)) {
            return [403,[]];
        }
        try {
            $data = json_decode($body,true,16,JSON_THROW_ON_ERROR);
            return is_array($data) ? $this->service->accept($data,$limited) : [422,[]];
        } catch (\DomainException | \JsonException) {
            return [422,[]];
        } catch (\PDOException) {
            return [503,[]];
        }
    }

    public function index(int $actor): string
    {
        $rows = $this->service->queue($actor);
        ob_start();
        require __DIR__.'/../../views/Intake.php';
        return (string)ob_get_clean();
    }
}
