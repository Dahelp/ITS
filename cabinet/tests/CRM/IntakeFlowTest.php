<?php
declare(strict_types=1);

namespace ITS\Tests\CRM;

use app\services\{CabinetIntake,LeadForm};
use ITS\CRM\{IntakeController,IntakeService};
use ITS\Tests\Fixture;
use PHPUnit\Framework\TestCase;

final class IntakeFlowTest extends TestCase
{
    protected function setUp(): void
    {
        foreach (['LeadForm','CabinetIntake','TrafficSource'] as $name) {
            require_once dirname(__DIR__,3).'/app/services/'.$name.'.php';
        }
        if (!defined('PATH')) {
            define('PATH','https://example.test');
        }
        $_SESSION = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
    }

    protected function tearDown(): void
    {
        CabinetIntake::sandbox(null);
        $_SESSION = [];
    }

    public function testPinnedRouteWhenAcknowledgementIsLost(): void
    {
        $db = Fixture::fresh();
        $db->db->exec(file_get_contents(__DIR__.'/../../database/Intake.sql'));
        $key = random_bytes(32);
        $controller = new IntakeController(new IntakeService($db,1,11),$key);
        $lose = true;
        CabinetIntake::sandbox(static function ($data,$limited) use ($controller,$key,&$lose) {
            $body = json_encode($data,JSON_THROW_ON_ERROR);
            $result = $controller->post($body,hash_hmac('sha256',$body,$key),$limited);
            if ($lose) {
                $lose = false;
                throw new \RuntimeException('timeout');
            }
            return $result;
        });
        $token = bin2hex(random_bytes(32));
        CabinetIntake::issue('callback',$token);
        $_SESSION['lead_tokens']['callback'] = $token;
        $post = ['phone'=>'89123456789','agree'=>'1','lead_token'=>$token];
        try {
            CabinetIntake::submit('callback',$post);
            self::fail('false acknowledgement');
        } catch (\DomainException $error) {
            self::assertStringContainsString('Повторите',$error->getMessage());
        }
        $number = CabinetIntake::submit('callback',$post);
        self::assertNotNull($number);
        self::assertSame($number,CabinetIntake::submit('callback',$post));
        $second = bin2hex(random_bytes(32));
        CabinetIntake::issue('oneclick',$second);
        $product = (object)['id'=>7,'name'=>'Demo','price'=>'55.00'];
        $order = ['lead_token'=>$second,'tell_modal'=>$post['phone'],'politika'=>'pk','quantity'=>'2','price'=>1];
        self::assertNotSame($number,CabinetIntake::submit('oneclick',$order,$product));
        self::assertSame(2,$db->query('SELECT count(*) FROM leads')->fetchColumn());
        $snapshot = $db->query("SELECT snapshot FROM leads WHERE form='oneclick'")->fetchColumn();
        self::assertSame('55.00',json_decode($snapshot,true)['product']['price']);
        CabinetIntake::sandbox(null);
        self::assertNull(CabinetIntake::submit('callback',['lead_token'=>'legacy']));
        try {
            CabinetIntake::submit('callback',$post);
            self::fail('disabled adapter must not return to legacy');
        } catch (\DomainException) {
            self::assertSame(2,$db->query('SELECT count(*) FROM leads')->fetchColumn());
        }
        // Re-enable delivery after reconciliation. No second write for a pinned intent.
        CabinetIntake::sandbox(static function ($data,$limited) use ($controller,$key) {
            $body = json_encode($data,JSON_THROW_ON_ERROR);
            return $controller->post($body,hash_hmac('sha256',$body,$key),$limited);
        });
        self::assertSame($number,CabinetIntake::submit('callback',$post));
        foreach (['leads','outbox','activity'] as $table) {
            self::assertSame(2,$db->query("SELECT count(*) FROM $table")->fetchColumn());
        }
    }
}
