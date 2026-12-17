<?php
declare(strict_types=1);

namespace ITS\Tests\CRM;

use ITS\Core\Store;
use ITS\CRM\{IntakeController,IntakeService};
use ITS\Tests\Fixture;
use PHPUnit\Framework\TestCase;

final class IntakeContractTest extends TestCase
{
    private Store $store;
    private IntakeController $controller;
    private string $key;

    protected function setUp(): void
    {
        $this->store = Fixture::fresh();
        $this->store->db->exec(file_get_contents(__DIR__.'/../../database/Intake.sql'));
        $this->key = random_bytes(32);
        $this->controller = new IntakeController(new IntakeService($this->store,1,11),$this->key);
    }

    private function send(array $request, bool $limited = false): array
    {
        $body = json_encode($request,JSON_THROW_ON_ERROR);
        return $this->controller->post($body,hash_hmac('sha256',$body,$this->key),$limited);
    }

    public function testValidationAndRecovery(): void
    {
        $request = IntakeFixture::request(1);
        self::assertSame([403,[]],$this->controller->post('{}','invalid'));
        self::assertSame([422,[]],$this->send(['consent'=>false]+$request));
        self::assertSame([422,[]],$this->send(['quantity'=>0]+$request));
        self::assertSame([429,[]],$this->send($request,true));
        $this->store->db->exec("CREATE TRIGGER outage BEFORE INSERT ON outbox BEGIN SELECT RAISE(ABORT,'fail'); END");
        self::assertSame([503,[]],$this->send($request));
        self::assertSame(0,$this->store->query('SELECT count(*) FROM contexts WHERE owner IS NULL')->fetchColumn());
        $this->store->db->exec('DROP TRIGGER outage');
        [$status,$result] = $this->send($request);
        self::assertSame(201,$status);
        $request['product']['price'] = '900';
        self::assertSame([200,$result],$this->send($request,true));
        self::assertSame('150.00',json_decode($this->store->query('SELECT snapshot FROM leads')->fetchColumn(),true)['product']['price']);
        self::assertSame([409,[]],$this->send(['quantity'=>9]+$request));
        self::assertSame([409,[]],$this->send(['session'=>hash('sha256','other')]+$request));
    }

    public function testRepeatedSubmissionsAndQueue(): void
    {
        for ($i=0; $i<100; $i++) {
            $request = IntakeFixture::request($i);
            [$status,$result] = $this->send($request);
            self::assertSame(201,$status);
            for ($n=0; $n<10; $n++) {
                self::assertSame([200,$result],$this->send($request));
            }
        }
        foreach (['leads','outbox','activity'] as $table) {
            self::assertSame(100,$this->store->query("SELECT count(*) FROM $table")->fetchColumn());
        }
        $html = $this->controller->index(11);
        self::assertSame(100,substr_count($html,'Неизвестно'));
        self::assertStringNotContainsString('+7999',$html);
        foreach ([12,21] as $actor) {
            try {
                $this->controller->index($actor);
                self::fail('queue exposed');
            } catch (\DomainException $e) {
                self::assertSame('denied',$e->getMessage());
            }
        }
    }
}
