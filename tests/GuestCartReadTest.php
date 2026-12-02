<?php
require dirname(__DIR__).'/vendor/autoload.php';
class GuestCartProbe extends \app\controllers\CartController {
    public $rendered=null;
    public function loadView($view,$vars=[]){$this->rendered=$view;ob_start();require dirname(__DIR__).'/app/views/itscenter/Cart/'.$view.'.php';$GLOBALS['fragment']=ob_get_clean();}
}
$_SERVER['REQUEST_METHOD']='GET';$_SERVER['HTTP_X_REQUESTED_WITH']='XMLHttpRequest';$_COOKIE=[];$_GET=['ctx'=>'product','silent'=>'true'];
$controller=(new ReflectionClass(GuestCartProbe::class))->newInstanceWithoutConstructor();$controller->showAction();
if(session_status()!==PHP_SESSION_NONE||session_id()!==''||$controller->rendered!=='cart_state'||!str_contains($GLOBALS['fragment'],'cart-state-qty">0<'))throw new RuntimeException('Guest cart read opened a session or changed response contract');
echo "PASS: actual guest showAction returns the empty cart fragment without starting a session or reconciling inventory\n";
