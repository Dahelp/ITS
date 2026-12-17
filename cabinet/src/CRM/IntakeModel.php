<?php
declare(strict_types=1);

namespace ITS\CRM;

final class IntakeModel
{
    public static function digest(array $data): string
    {
        $form = $data['form'] ?? '';
        if (!in_array($form,['oneclick','callback'],true) || ($data['consent'] ?? null) !== true
            || !is_string($data['phone'] ?? null) || !preg_match('/^\+[1-9][0-9]{9,14}$/D',$data['phone'])) {
            throw new \DomainException('invalid');
        }
        foreach (['intent','session'] as $key) {
            if (!is_string($data[$key] ?? null) || !preg_match('/^[a-f0-9]{64}$/D',$data[$key])) {
                throw new \DomainException('invalid');
            }
        }
        foreach (['name'=>200,'email'=>254,'comment'=>3000,'source'=>64,'path'=>1024,'landing'=>1024] as $key=>$max) {
            $value = $data[$key] ?? '';
            if (!is_string($value) || mb_strlen($value)>$max || ($key === 'email' && $value !== ''
                && !filter_var($value,FILTER_VALIDATE_EMAIL))) {
                throw new \DomainException('invalid');
            }
        }
        $product = $data['product'] ?? null;
        $qty = $data['quantity'] ?? null;
        if ($form === 'oneclick') {
            if (!is_int($qty) || $qty < 1 || $qty > 9999 || !is_int($product['id'] ?? null)
                || $product['id'] < 1 || !is_string($product['name'] ?? null) || trim($product['name']) === ''
                || (isset($product['price']) && (!is_numeric($product['price']) || $product['price'] < 0))) {
                throw new \DomainException('invalid product');
            }
        } elseif ($product !== null || $qty !== null) {
            throw new \DomainException('invalid callback');
        }
        // A retry can arrive after catalogue prices or attribution changed.
        return hash('sha256',json_encode([$form,$data['session'],$data['phone'],$data['name'] ?? '',
            $data['email'] ?? '',$data['comment'] ?? '',$product['id'] ?? null,$qty], JSON_THROW_ON_ERROR));
    }
}
