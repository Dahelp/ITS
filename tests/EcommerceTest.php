<?php
// Pure fixtures: no database, mail, payment, stock or network access.
require dirname(__DIR__).'/app/services/Ecommerce.php';
use app\services\Ecommerce as E;
function ecExpect($expected, $actual, string $label): void {
    if ($expected !== $actual) throw new RuntimeException($label.': '.json_encode($actual));
}
$row = ['name'=>'Синтетический товар','price'=>4500,'qty'=>1,'email'=>'private@example.invalid','note'=>'private','product_id'=>1];
$before = [];
foreach ([1,3,2,0] as $qty) {
    $after = $qty ? ['1-2'=>array_replace($row,['qty'=>$qty])] : [];
    $event = E::delta($before,$after);
    $old = (int)($before['1-2']['qty']??0);
    $action = $qty > $old ? 'add' : 'remove';
    ecExpect(abs($qty-$old), $event[$action][0]['quantity'], 'confirmed delta');
    ecExpect('1-2', $event[$action][0]['id'], 'variant SKU');
    ecExpect(false, isset($event[$action][0]['email']), 'private field excluded');
    $before = $after;
}
ecExpect([],E::delta(['a'=>$row],['a'=>$row]),'unchanged HTTP 200');
ecExpect(2,count(E::delta(['s1_1'=>$row,'s1_2'=>$row],[])['remove']),'clear complete lines once');
ecExpect([],E::delta([],['a'=>array_diff_key($row,['price'=>true])]),'unknown price rejected');
ecExpect(false,str_contains(E::json(['name'=>'</script><script>alert(1)</script>']),'</script>'),'HTML-safe JSON');
$_SESSION = ['cart.currency'=>['code'=>'RUB'],'cart'=>['1-2'=>array_replace($row,['qty'=>2])],'cart.sum'=>9000];
$claim = E::capturePurchase();
if (!$claim) throw new RuntimeException('missing snapshot');
$_SESSION['cart']['1-2']['price']=1;
$event = E::claimPurchase($claim);
ecExpect(false,str_contains(E::json($event),$claim),'claim credential excluded from analytics');
ecExpect(9000,$event['ecommerce']['purchase']['actionField']['revenue'],'immutable revenue');
ecExpect(4500,$event['ecommerce']['purchase']['products'][0]['price'],'immutable price');
ecExpect(null,E::claimPurchase($claim),'second tab/reload claim denied');
ecExpect(null,E::claimPurchase('../invalid'),'invalid claim');
ecExpect(null,E::capturePurchase(),'mismatched total suppressed');
$_SESSION['cart']['1-2']['price']=4500;
$_SESSION['cart.currency']['code']='USD';
ecExpect(null,E::capturePurchase(),'foreign currency not relabelled RUB');
$_SESSION['cart.currency']['code']='RUB';
$_SESSION['cart']['1-2']['name']=str_repeat('x',10000);
ecExpect(null,E::capturePurchase(),'oversized order never truncated or split');
echo "PASS: cart deltas, variants, clear, no-op, unknown prices, privacy, safe encoding, immutable purchase, repeat claim, total/currency/size rejection\n";
