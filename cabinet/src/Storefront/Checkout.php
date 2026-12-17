<?php
declare(strict_types=1);

namespace ITS\Storefront;

use DomainException;
use ITS\Catalog\Catalog;
use ITS\Core\Store;
use ITS\CRM\IntakeService;

final class Checkout
{
    public const IDS = ['ITS-01'=>1,'ITS-02'=>2];
    public const PHONE = '+79990000000';

    public function __construct(private Store $db,private string $secret,private int $actor) {}

    public static function path(string $sku): string
    {
        return '/?store=1&sku='.rawurlencode($sku);
    }

    private function sign(string $sku,string $action,string $intent,string $stamp): string
    {
        return hash_hmac('sha256',json_encode([$sku,$action,$intent,$stamp],JSON_THROW_ON_ERROR),$this->secret);
    }

    private function stamp(array $p): string
    {
        return hash('sha256',json_encode([$p['sku'],$p['live'],$p['price']],JSON_THROW_ON_ERROR));
    }

    public function fields(array $p,string $action): array
    {
        $intent = bin2hex(random_bytes(32));
        $stamp = $this->stamp($p);
        return ['action'=>$action,'product_id'=>(string)self::IDS[$p['sku']],'intent'=>$intent,
            'stamp'=>$stamp,'signature'=>$this->sign($p['sku'],$action,$intent,$stamp)];
    }

    public function submit(string $sku,array $input,array &$basket): array
    {
        $action = $input['action'] ?? '';
        $intent = $input['intent'] ?? '';
        $stamp = $input['stamp'] ?? '';
        $qty = $input['quantity'] ?? '';
        $keys = ['action','product_id','intent','stamp','signature','quantity','csrf'];
        if ($action==='oneclick') $keys = array_merge($keys,['oneclick','consent','tell_modal']);
        if (!isset(self::IDS[$sku]) || !in_array($action,['oneclick','cart'],true)
            || array_diff(array_keys($input),$keys) || count(array_filter($input,'is_string'))!==count($input)
            || ($input['product_id'] ?? '')!==(string)self::IDS[$sku] || !preg_match('/^[1-9][0-9]{0,3}$/D',$qty)
            || !preg_match('/^[a-f0-9]{64}$/D',$intent)
            || !hash_equals($this->sign($sku,$action,$intent,$stamp),$input['signature'] ?? '')) {
            throw new DomainException('Проверьте товар и количество',422);
        }
        $qty = (int)$qty;
        if ($action==='oneclick' && (($input['oneclick'] ?? '')!=='1' || ($input['consent'] ?? '')!=='1'
            || ($input['tell_modal'] ?? '')!==self::PHONE)) {
            throw new DomainException('Подтвердите использование учебного номера',422);
        }
        if ($action==='cart' && isset($basket['events'][$intent])) {
            if ($basket['events'][$intent]['quantity']!==$qty) throw new DomainException('Изменён повтор запроса',409);
            return ['repeat'=>true];
        }
        return $this->db->atomic(function () use ($sku,$action,$qty,$intent,$stamp,&$basket) {
            $prior = $action==='oneclick' ? $this->db->query("SELECT snapshot FROM leads WHERE team=1 AND form='oneclick' AND intent=?",[$intent])->fetchColumn() : false;
            if ($prior!==false) {
                $product = json_decode($prior,true,32,JSON_THROW_ON_ERROR)['product'];
            } else {
                try {
                    $p = (new Catalog($this->db,$this->actor))->storefront($sku);
                } catch (DomainException) {
                    throw new DomainException('Товар недоступен',404);
                }
                if (!hash_equals($this->stamp($p),$stamp)) throw new DomainException('Условия изменились. Обновите карточку.',409);
                $total = $qty+($action==='cart'?($basket['items'][$sku] ?? 0):0);
                if ($total>$p['stock']) throw new DomainException('Недостаточный учебный остаток',422);
                if ($action==='cart') {
                    $basket['items'][$sku] = $total;
                    $basket['events'][$intent] = ['goal'=>'VKORZINU','sku'=>$sku,'quantity'=>$qty,'time'=>time()];
                    return ['repeat'=>false];
                }
                $product = ['id'=>self::IDS[$sku],'sku'=>$sku,'name'=>$p['title'],'revision'=>$p['live'],
                    'price'=>number_format($p['price']/100,2,'.','')];
            }
            [$code,$result] = (new IntakeService($this->db,1,11))->accept([
                'form'=>'oneclick','intent'=>$intent,'session'=>hash('sha256',$this->secret),
                'phone'=>self::PHONE,'consent'=>true,'source'=>'storefront','path'=>self::path($sku),
                'product'=>$product,'quantity'=>$qty
            ],false);
            if ($code===409) throw new DomainException('Изменён повтор заявки',409);
            return ['repeat'=>$code===200,'number'=>$result['number']];
        });
    }
}
