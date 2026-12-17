<?php
declare(strict_types=1);

namespace app\services;

/** Installed only by an isolated test bootstrap. No HTTP or mail transport. */
final class CabinetIntake
{
    private static ?\Closure $transport = null;

    public static function sandbox(?\Closure $transport): void
    {
        if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cli-server') {
            throw new \LogicException('Sandbox only');
        }
        self::$transport = $transport;
    }

    public static function issue(string $form, string $token): void
    {
        if (self::$transport === null) {
            return;
        }
        $tickets = $_SESSION['cabinet_tickets'][$form] ?? [];
        $tickets[$token] = bin2hex(random_bytes(32));
        $_SESSION['cabinet_tickets'][$form] = array_slice($tickets,-32,null,true);
    }

    public static function submit(string $form, array $post, ?object $product = null): ?string
    {
        $token = $post['lead_token'] ?? null;
        $intent = is_string($token) ? ($_SESSION['cabinet_tickets'][$form][$token] ?? null) : null;
        if ($intent === null) {
            if (self::$transport !== null) {
                throw new \DomainException('Обновите форму.');
            }
            return null;
        }
        if (self::$transport === null || $_SERVER['REQUEST_METHOD'] !== 'POST' || !empty($post['hp_field'])) {
            throw new \DomainException('Отправка недоступна.');
        }
        $one = $form === 'oneclick';
        $data = [
            'form'=>$form, 'intent'=>$intent,
            'session'=>$_SESSION['cabinet_binding'] ??= bin2hex(random_bytes(32)),
            'phone'=>LeadForm::phone($post[$one ? 'tell_modal' : 'phone'] ?? ''),
            'name'=>LeadForm::text($post[$one ? 'fio_modal' : 'name'] ?? '',200),
            'email'=>LeadForm::text($post[$one ? 'email_modal' : 'email'] ?? '',254),
            'comment'=>LeadForm::text($post[$one ? 'prim_modal' : 'comment'] ?? '',3000),
            'consent'=>$one ? ($post['politika'] ?? '') === 'pk' : !empty($post['agree']),
            'path'=>LeadForm::source()
        ];
        if ($one) {
            if (!$product || !(int)$product->id) {
                throw new \DomainException('Товар недоступен.');
            }
            $data['quantity'] = LeadForm::quantity($post['quantity'] ?? '');
            $data['product'] = ['id'=>(int)$product->id,'name'=>(string)$product->name,'price'=>$product->price];
        }
        $traffic = $_SESSION['traffic_source']['code'] ?? null;
        if (in_array($traffic,[TrafficSource::SEARCH,TrafficSource::DIRECT],true)) {
            $data['source'] = $traffic;
        }
        $now = time();
        $recent = array_filter($_SESSION['cabinet_attempts'] ?? [],static fn($at) => $at > $now-60);
        $limited = count($recent) >= 10;
        if (!$limited) {
            $recent[] = $now;
        }
        $_SESSION['cabinet_attempts'] = $recent;
        try {
            [$status,$response] = (self::$transport)($data,$limited);
        } catch (\Throwable) {
            throw new \DomainException('Повторите отправку с тем же номером запроса.');
        }
        if (!in_array($status,[200,201],true) || !preg_match('/^[a-f0-9]{32}$/D',$response['number'] ?? '')) {
            throw new \DomainException(match ($status) {
                422 => 'Проверьте поля и согласие.',
                409 => 'Запрос уже принят с другими данными. Обновите форму.',
                429 => 'Повторите через минуту.',
                default => 'Повторите отправку с тем же номером запроса.',
            });
        }
        if (($_SESSION['lead_tokens'][$form] ?? null) === $token) {
            unset($_SESSION['lead_tokens'][$form]);
        }
        return $response['number'];
    }
}
