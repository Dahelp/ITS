<?php
declare(strict_types=1);

namespace ITS\CRM;

use DomainException;
use ITS\Core\{Store,Access};

final class OrderService
{
    public const NEXT = ['new'=>'reserved','reserved'=>'shipped','shipped'=>'delivered','delivered'=>'returned'];
    public const LABELS = ['new'=>'Создан','reserved'=>'Резерв','shipped'=>'Отгружен','delivered'=>'Доставлен',
        'returned'=>'Товар возвращён','payment'=>'Оплата','refund'=>'Возврат денег'];

    public function __construct(private Store $db, private int $actor) {}

    public static function install(Store $db): void
    {
        if (!$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='quotes'")->fetchColumn()) {
            $db->atomic(fn()=>$db->db->exec(file_get_contents(__DIR__.'/../../database/Orders.sql')));
        }
    }

    private function deal(int $id, string $action): array
    {
        $row = $this->db->query("SELECT d.stage,c.team,c.owner,c.kind,k.name,l.status FROM deals d
            JOIN leads l ON l.number=d.lead JOIN contexts c ON c.id=l.number AND c.team=l.team
            JOIN clients k ON k.id=l.client_id AND k.team=l.team WHERE d.id=? AND c.kind='lead'",[$id])->fetch();
        if (!$row) throw new DomainException('Нет доступа');
        (new Access($this->db))->requireScope($this->actor,$row,$action);
        return $row;
    }

    public function documents(int $id): array
    {
        $this->deal($id,'read');
        $quotes = $this->db->query('SELECT q.*,s.happened AS sent FROM quotes q
            LEFT JOIN quote_delivery s ON s.quote=q.id WHERE q.deal=? ORDER BY revision DESC',[$id])->fetchAll();
        $order = $this->db->query('SELECT * FROM sales_orders WHERE deal=?',[$id])->fetch();
        if ($order) {
            $order['events'] = $this->db->query('SELECT * FROM order_events WHERE order_id=? ORDER BY version',[$order['id']])->fetchAll();
            $order['paid'] = array_sum(array_column($order['events'],'amount'));
        }
        return [$quotes,$order];
    }

    public function printable(int $id): array
    {
        $quote = $this->db->query('SELECT * FROM quotes WHERE id=?',[$id])->fetch();
        if (!$quote) throw new DomainException('Нет доступа');
        $this->deal($quote['deal'],'read');
        return $quote;
    }

    private static function cents(string $value): int
    {
        if (!preg_match('/^(\d{1,8})(?:[.,](\d{1,2}))?$/D',trim($value),$parts)) {
            throw new DomainException('Введите сумму с точностью до копейки');
        }
        return (int)$parts[1]*100+(int)str_pad($parts[2] ?? '',2,'0');
    }

    private static function today(): string
    {
        return (new \DateTimeImmutable('now',new \DateTimeZone('Europe/Moscow')))->format('Y-m-d');
    }

    public function issue(int $id, int $revision, string $expires, array $items): int
    {
        return $this->db->atomic(function () use ($id,$revision,$expires,$items) {
            $deal = $this->deal($id,'write');
            [$quotes,$order] = $this->documents($id);
            if ($order || $deal['stage']==='lost' || $deal['status']==='closed') throw new DomainException('Выпуск закрыт');
            if (($quotes[0]['revision'] ?? 0)!==$revision) throw new DomainException('Обновите версию КП');
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d',$expires);
            if (!$date || $date->format('Y-m-d')!==$expires || $expires<self::today()) throw new DomainException('Проверьте срок действия');
            if (count($items)>50) throw new DomainException('Допустимо до 50 строк');
            $lines = [];
            $total = 0;
            foreach ($items as $item) {
                $name = QualificationModel::required($item['name'] ?? '',200);
                $qty = filter_var($item['qty'] ?? null,FILTER_VALIDATE_INT);
                $discount = filter_var($item['discount'] ?? 0,FILTER_VALIDATE_INT);
                $stock = ($item['stock'] ?? '')==='' ? null : filter_var($item['stock'],FILTER_VALIDATE_INT);
                if (!$qty || $qty<1 || $qty>9999 || $discount===false || $discount<0 || $discount>99
                    || $stock===false || ($stock!==null && $stock<0)) throw new DomainException('Проверьте количество, остаток и скидку');
                $price = self::cents($item['price'] ?? '');
                $sum = intdiv($price*$qty*(100-$discount)+50,100);
                if (!$sum) throw new DomainException('Позиция должна иметь положительную стоимость');
                $total += $sum;
                $lines[] = compact('name','price','qty','discount','stock','sum');
            }
            if (!$lines) throw new DomainException('Добавьте позиции');
            $this->db->query('INSERT INTO quotes(deal,revision,customer,lines,total,expires,author,created)
                VALUES(?,?,?,?,?,?,?,?)',[$id,$revision+1,$deal['name'],json_encode($lines,JSON_THROW_ON_ERROR),
                $total,$expires,$this->actor,time()]);
            return (int)$this->db->db->lastInsertId();
        });
    }

    public function act(int $id, int $quote, string $action): int
    {
        return $this->db->atomic(function () use ($id,$quote,$action) {
            $deal = $this->deal($id,'write');
            [$quotes,$order] = $this->documents($id);
            $q = $quotes[0] ?? null;
            if (!$q || $q['id']!==$quote) throw new DomainException('Выберите последнюю версию');
            if ($order && $action==='order') return $order['id'];
            if ($q['expires']<self::today() || $deal['stage']==='lost' || $deal['status']==='closed') {
                throw new DomainException('КП больше не действует');
            }
            if ($action==='approve') {
                $this->deal($id,'approve');
                $this->db->query('UPDATE quotes SET approver=?,approved=? WHERE id=? AND approved IS NULL',
                    [$this->actor,time(),$quote]);
                return $quote;
            }
            if (!$q['approved']) throw new DomainException('Требуется согласование руководителя');
            if ($action==='simulate') {
                $this->db->query('INSERT INTO quote_delivery VALUES(?,?,?) ON CONFLICT(quote) DO NOTHING',
                    [$quote,$this->actor,time()]);
                return $quote;
            }
            if ($action!=='order') throw new DomainException('Неизвестная операция');
            foreach (json_decode($q['lines'],true,64,JSON_THROW_ON_ERROR) as $line) {
                if ($line['stock']<$line['qty']) throw new DomainException('Выпустите КП с достаточными остатками');
            }
            $this->db->query('INSERT INTO sales_orders(deal,quote,lines,total,author,created) VALUES(?,?,?,?,?,?)',
                [$id,$quote,$q['lines'],$q['total'],$this->actor,time()]);
            return (int)$this->db->db->lastInsertId();
        });
    }

    public function event(int $id, int $version, string $token, string $kind, string $value=''): void
    {
        $this->db->atomic(function () use ($id,$version,$token,$kind,$value) {
            $this->deal($id,'write');
            [, $order] = $this->documents($id);
            if (!$order || !preg_match('/^[a-f0-9]{32}$/D',$token)) throw new DomainException('Проверьте заказ');
            $amount = 0;
            if (in_array($kind,['payment','refund'],true)) {
                $this->deal($id,'payment');
                $amount = self::cents($value)*($kind==='refund'?-1:1);
                if (!$amount) throw new DomainException('Укажите положительную сумму');
            }
            foreach ($order['events'] as $prior) {
                if ($prior['token']!==$token) continue;
                if ($kind===$prior['kind'] && $amount===$prior['amount']) return;
                throw new DomainException('Повтор с другими данными');
            }
            if (!$amount && (self::NEXT[$order['delivery']] ?? null)!==$kind) throw new DomainException('Недопустимый этап');
            if ($kind==='reserved') {
                foreach (json_decode($order['lines'],true,64,JSON_THROW_ON_ERROR) as $line) {
                    if ($line['stock']===null || $line['stock']<$line['qty']) throw new DomainException('Недостаточно подтверждённых остатков');
                }
            }
            $paid = $order['paid']+$amount;
            if ($paid<0 || $paid>$order['total']) throw new DomainException('Сумма выходит за пределы заказа');
            $updated = $this->db->query('UPDATE sales_orders SET version=version+1,delivery=? WHERE id=? AND version=?',
                [$amount?$order['delivery']:$kind,$order['id'],$version])->rowCount();
            if (!$updated) throw new DomainException('Обновите заказ');
            $this->db->query('INSERT INTO order_events VALUES(?,?,?,?,?,?,?)',
                [$order['id'],$token,$kind,$amount,$this->actor,time(),$version+1]);
        });
    }
}
