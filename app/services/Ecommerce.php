<?php
namespace app\services;

/** Analytics only: never serialize sessions, orders or database beans directly. */
final class Ecommerce
{
    private static ?array $before = null;

    public static function begin(): void
    {
        if (self::$before === null) self::$before = $_SESSION['cart'] ?? [];
    }

    public static function product(string $id, array $row): ?array
    {
        $name = trim(strip_tags((string)($row['name'] ?? '')));
        if ($id === '' || $name === '') return null;
        $p = ['id'=>$id, 'name'=>$name];
        if (isset($row['price']) && is_numeric($row['price']) && is_finite((float)$row['price']) && (float)$row['price'] >= 0) {
            $p['price'] = (int)round((float)$row['price'] * 100) / 100;
        }
        foreach (['brand','category','variant'] as $key) {
            if (!empty($row[$key]) && is_scalar($row[$key])) $p[$key] = strip_tags((string)$row[$key]);
        }
        if (isset($p['category'])) $p['category'] = implode('/', array_slice(explode('/', $p['category']), 0, 5));
        return $p;
    }

    public static function delta(array $before, array $after): array
    {
        $events = [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
            $old = (int)($before[$key]['qty'] ?? 0);
            $new = (int)($after[$key]['qty'] ?? 0);
            if ($old === $new) continue;
            $p = self::product((string)$key, $new > $old ? $after[$key] : $before[$key]);
            if ($p === null || !isset($p['price'])) continue;
            $p['quantity'] = abs($new - $old);
            $events[$new > $old ? 'add' : 'remove'][] = $p;
        }
        return $events;
    }

    public static function json($value): string
    {
        return (string)json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** Called only after the checkout transaction commits, before cart cleanup. */
    public static function capturePurchase(): ?string
    {
        try {
            if (($_SESSION['cart.currency']['code'] ?? '') !== 'RUB') return null;
            $products = [];
            $kopecks = 0;
            foreach (($_SESSION['cart'] ?? []) as $key => $row) {
                $p = self::product((string)$key, $row);
                $qty = (int)($row['qty'] ?? 0);
                if (!$p || !isset($p['price']) || $qty < 1) return null;
                $p['quantity'] = $qty;
                $products[] = $p;
                $kopecks += (int)round($p['price'] * 100) * $qty;
            }
            // Checkout stores the merchandise total. Delivery is agreed/billed separately.
            if (!$products || !isset($_SESSION['cart.sum']) || $kopecks !== (int)round((float)$_SESSION['cart.sum'] * 100)) {
                error_log('Ecommerce: purchase_total_mismatch');
                return null;
            }
            $id = bin2hex(random_bytes(16));
            $claim = bin2hex(random_bytes(32));
            $event = ['ecommerce'=>['currencyCode'=>'RUB','purchase'=>['actionField'=>['id'=>$id,'revenue'=>$kopecks / 100],'products'=>$products]]];
            if (strlen(self::json($event)) > 8192) {
                foreach ($event['ecommerce']['purchase']['products'] as &$p) $p = array_intersect_key($p, array_flip(['id','name','price','quantity']));
                unset($p);
            }
            if (strlen(self::json($event)) > 8192) {
                error_log('Ecommerce: purchase_payload_too_large');
                return null;
            }
            $_SESSION['ecommerce_purchases'][$claim] = ['event'=>$event,'time'=>time()];
            foreach ($_SESSION['ecommerce_purchases'] as $key => $pending) {
                if (($pending['time'] ?? 0) < time() - 86400) unset($_SESSION['ecommerce_purchases'][$key]);
            }
            return $claim;
        } catch (\Throwable $e) {
            error_log('Ecommerce: purchase_snapshot_unavailable');
            return null;
        }
    }

    /** Must be called under the PHP session's exclusive lock. At most one claim. */
    public static function claimPurchase(string $id): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $id)) return null;
        $pending = $_SESSION['ecommerce_purchases'][$id] ?? null;
        if (!$pending || ($pending['time'] ?? 0) < time() - 86400) return null;
        unset($_SESSION['ecommerce_purchases'][$id]);
        return $pending['event'];
    }

    public static function fragment(): void
    {
        try {
            $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
            $allowed = ['add','addcomplete','delete','deletecomplete','deletecart','deletecartcomplete','quantity','pluscart','pluscartcomplete','minuscart','minuscartcomplete','clear'];
            if (self::$before === null || !in_array(basename((string)$path), $allowed, true)) return;
            if (($_SESSION['cart.currency']['code'] ?? 'RUB') !== 'RUB') return;
            $events = self::delta(self::$before, $_SESSION['cart'] ?? []);
            self::$before = $_SESSION['cart'] ?? [];
            if (!$events) return;
            echo '<script type="application/json" class="js-ecommerce-operation">' . self::json(['id'=>bin2hex(random_bytes(16)), 'events'=>$events]) . '</script>';
        } catch (\Throwable $e) {
            error_log('Ecommerce: cart snapshot unavailable');
        }
    }
}
