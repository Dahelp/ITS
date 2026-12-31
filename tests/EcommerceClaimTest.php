<?php
// Isolated session + controller only. No database or HTTP requests.
require dirname(__DIR__).'/vendor/autoload.php';
$mode = $argv[1] ?? 'valid';
ini_set('session.use_cookies','0');
session_save_path(sys_get_temp_dir());
$shared = $mode === 'shared' || $mode === 'cleanup';
session_id($shared ? $argv[2] : 'ecfixture'.bin2hex(random_bytes(12)));
session_start();
$token = $shared ? $argv[3] : bin2hex(random_bytes(32));
if (!$shared) {
    $_SESSION = ['checkout_result'=>['ecommerce_claim'=>$token], 'ecommerce_purchases'=>[$token=>['time'=>time(),'event'=>['ecommerce'=>['currencyCode'=>'RUB','purchase'=>['actionField'=>['id'=>'SYNTHETIC','revenue'=>9300],'products'=>[['id'=>'FIXTURE','name'=>'Fixture','price'=>4500,'quantity'=>2]]]]]]]];
}
if ($mode === 'prepare') {session_write_close();echo json_encode(['sid'=>session_id(),'token'=>$token]);exit;}
if ($mode === 'cleanup') {session_destroy();exit;}
$_SERVER['REQUEST_METHOD'] = $mode === 'get' ? 'GET' : 'POST';
$_SERVER['HTTP_X_ECOMMERCE_CLAIM'] = in_array($mode,['missing','foreign'],true) ? str_repeat('0',32) : $token;
$_COOKIE = ['cookie_accepted'=>'true'];
if ($mode === 'denied') $_COOKIE['analytics_consent']='denied';
if ($mode === 'no-consent') $_COOKIE=[];
if ($mode === 'repeat') unset($_SESSION['ecommerce_purchases'][$token]);
http_response_code(200);
ob_start();
register_shutdown_function(static function () use ($mode, $shared) {
    $body = ob_get_clean();
    $code = http_response_code();
    if ($shared) {echo json_encode(['status'=>$code,'body'=>$body]);return;}
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    session_destroy();
    $expected = in_array($mode,['get','missing','foreign','denied','no-consent'],true) ? 403 : ($mode === 'repeat' ? 204 : 200);
    if ($code !== $expected) {fwrite(STDERR,"FAIL $mode: HTTP $code\n");exit(1);}
    if ($code === 200 && (json_decode($body,true)['ecommerce']['purchase']['actionField']['revenue'] ?? null) !== 9300) {fwrite(STDERR,"FAIL purchase payload\n");exit(1);}
    if ($code !== 200 && $body !== '') {fwrite(STDERR,"FAIL refused response leaked data\n");exit(1);}
    echo "PASS claim $mode\n";
});
$controller = (new ReflectionClass(\app\controllers\CartController::class))->newInstanceWithoutConstructor();
$controller->ecommerceClaimAction();
