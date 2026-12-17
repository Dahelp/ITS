<?php
declare(strict_types=1);

namespace ITS\CRM;

final class QualificationModel
{
    public static function contacts(array $snapshot): array
    {
        $result = [];
        $phone = preg_replace('/[^0-9]/','',$snapshot['phone'] ?? '');
        if ($phone !== '') {
            if (strlen($phone) === 11 && $phone[0] === '8' && !str_starts_with(trim($snapshot['phone']),'+')) {
                $phone[0] = '7';
            }
            $result['phone'] = '+'.$phone;
        }
        $email = trim($snapshot['email'] ?? '');
        if (filter_var($email,FILTER_VALIDATE_EMAIL)) {
            $at = strrpos($email,'@');
            $result['email'] = substr($email,0,$at).strtolower(substr($email,$at));
        }
        return $result;
    }

    public static function required(mixed $value, int $max = 2000): string
    {
        if (!is_string($value) || trim($value) === '' || mb_strlen($value) > $max) {
            throw new \DomainException('invalid');
        }
        return trim($value);
    }
}
