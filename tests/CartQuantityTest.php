<?php
declare(strict_types=1);

// Isolated cart calculation test: no database writes or real orders.
require dirname(__DIR__) . '/vendor/autoload.php';
class R {
    public static $stock = 12;
    public static $reserve = 0;
    public static function findOne($table, $sql, $args) {
        return (object)['quantity' => self::$stock, 'reserve' => self::$reserve];
    }
    public static function findAll($table, $sql, $args) { return []; }
    public static function getAll($sql, $args) {
        return [['product_id' => 1, 'qty' => 2], ['product_id' => 2, 'qty' => 2]];
    }
}
function expectQuantity($expected, $actual, string $label): void {
    if ($expected != $actual) throw new RuntimeException($label . ': ' . json_encode($actual));
}
$cart = (new ReflectionClass(app\models\Cart::class))->newInstanceWithoutConstructor();
$row = ['product_id' => 1, 'qty' => 2, 'price' => 100, 'weight' => 3, 'volume' => 0.5, 'max' => 99];
$_SESSION = ['cart' => ['1' => $row]];
$cart->setQuantity('1', 5);
expectQuantity(5, $_SESSION['cart.qty'], 'quantity');
expectQuantity(500, $_SESSION['cart.sum'], 'sum');
expectQuantity(15, $_SESSION['cart.weight'], 'weight');
expectQuantity(2.5, $_SESSION['cart.volume'], 'volume');
$cart->setQuantity('1', 100);
expectQuantity(12, $_SESSION['cart']['1']['qty'], 'live stock limit');
$cart->setQuantity('1', 0);
expectQuantity(12, $_SESSION['cart']['1']['qty'], 'zero must not remove row');
R::$stock = 0;
$cart->setQuantity('1', 8);
expectQuantity(false, isset($_SESSION['cart']['1']), 'unavailable item removed');
R::$stock = 12;
R::$reserve = 4;
$_SESSION = ['cart' => ['1' => $row]];
$cart->setQuantity('1', 12);
expectQuantity(12, $_SESSION['cart']['1']['qty'], 'quantity is already free stock; reserve is not deducted twice');
$_SESSION['cart']['s7_1'] = $row + ['set' => '7'];
$cart->setQuantity('1', 12);
expectQuantity(10, $_SESSION['cart']['1']['qty'], 'free stock shared with set component');
$_SESSION = ['cart' => ['1' => array_merge($row, ['qty' => 12])]];
R::$stock = 8;
expectQuantity(true, $cart->reconcileAvailability(), 'stale basket adjusted');
expectQuantity(8, $_SESSION['cart']['1']['qty'], 'stale basket respects current free stock');
R::$reserve = 12;
R::$stock = 0;
$cart->setQuantity('1', 1);
expectQuantity(false, isset($_SESSION['cart']['1']), 'zero free stock removes row');
R::$reserve = 0;
R::$stock = 12;
$_SESSION = ['cart' => [
    's7_1' => $row + ['set' => '7', 'base_price' => 100, 'price_complete' => 100, 'price_discount' => 10],
    's7_2' => array_merge($row, ['product_id' => 2, 'set' => '7', 'base_price' => 100, 'price_complete' => 100, 'price_discount' => 10]),
]];
$cart->setQuantity('s7_1', 1);
expectQuantity(300, $_SESSION['cart.sum'], 'incomplete set loses discount');
$cart->setQuantity('s7_1', 2);
expectQuantity(360, $_SESSION['cart.sum'], 'complete set restores discount');
// Undo preserves later cart edits, enforces current stock and can only be used once.
$_SESSION = ['cart' => ['1' => array_merge($row, ['qty' => 8])], 'checkout_token' => 'checkout'];
$cart->rememberRemoved('1');
$token = $_SESSION['cart.undo']['token'];
$cart->deleteItem('1');
$_SESSION['cart']['2'] = array_merge($row, ['product_id' => 2, 'qty' => 1]);
R::$reserve = 8;
R::$stock = 4;
expectQuantity(false, $cart->restoreRemoved('wrong'), 'undo token required');
expectQuantity(true, $cart->restoreRemoved($token), 'undo restores available row');
expectQuantity(4, $_SESSION['cart']['1']['qty'], 'undo rechecks free stock');
expectQuantity(1, $_SESSION['cart']['2']['qty'], 'undo keeps later added rows');
expectQuantity(false, $cart->restoreRemoved($token), 'undo token single use');
R::$reserve = 0;
$cart->rememberRemoved('1');
$token = $_SESSION['cart.undo']['token'];
$cart->deleteItem('1');
$_SESSION['cart.undo']['expires'] = time() - 1;
expectQuantity(false, $cart->restoreRemoved($token), 'expired undo rejected');
$_SESSION['cart']['1'] = $row;
$cart->rememberRemoved('1');
$token = $_SESSION['cart.undo']['token'];
$cart->deleteItem('1');
$_SESSION['checkout_token'] = 'new-checkout';
expectQuantity(false, $cart->restoreRemoved($token), 'undo invalidated after checkout');
$_SESSION['cart']['1'] = $row;
$cart->rememberRemoved('1');
$token = $_SESSION['cart.undo']['token'];
$cart->deleteItem('1');
$_SESSION['cart']['1'] = array_merge($row, ['qty' => 3]);
expectQuantity(false, $cart->restoreRemoved($token), 'undo must not overwrite manually re-added row');
expectQuantity(3, $_SESSION['cart']['1']['qty'], 're-added quantity preserved');
echo "Cart quantity and undo tests passed\n";
