<?php
declare(strict_types=1);

namespace ITS\Tests\Storefront;

use ITS\Catalog\Catalog;
use ITS\Core\Store;
use ITS\CRM\QualificationService;
use ITS\Storefront\{Audit,Checkout};
use ITS\Tests\CRM\QualificationFixture;
use PHPUnit\Framework\TestCase;

final class CheckoutTest extends TestCase
{
    private Store $db;
    private Checkout $checkout;
    private Catalog $catalog;
    private array $basket = [];
    private const SKU = 'ITS-01';

    protected function setUp(): void
    {
        $this->db = QualificationFixture::fresh();
        Catalog::install($this->db);
        $this->catalog = new Catalog($this->db,11);
        $this->checkout = new Checkout($this->db,bin2hex(random_bytes(32)),11);
    }

    private function input(string $action='oneclick'): array
    {
        $fields = $this->checkout->fields($this->catalog->storefront(self::SKU),$action);
        $fields['quantity'] = '2';
        if ($action==='oneclick') $fields += ['oneclick'=>'1','tell_modal'=>Checkout::PHONE,'consent'=>'1'];
        return $fields;
    }

    private function refuse(array $input,int $code=422,string $sku=self::SKU): void
    {
        try {
            $this->checkout->submit($sku,$input,$this->basket);
            self::fail('Expected refusal');
        } catch (\DomainException $e) {
            self::assertSame($code,$e->getCode());
        }
    }

    public function testSingleLeadAndSnapshot(): void
    {
        $data = $this->input();
        $result = $this->checkout->submit(self::SKU,$data,$this->basket);
        self::assertFalse($result['repeat']);
        $this->db->query('UPDATE catalog_pages SET price=100 WHERE sku=?',[self::SKU]);
        for ($i=0;$i<10;$i++) {
            $again = $this->checkout->submit(self::SKU,$data,$this->basket);
            self::assertTrue($again['repeat']);
            self::assertSame($result['number'],$again['number']);
        }
        $this->refuse(['quantity'=>'3']+$data,409);
        self::assertSame(1,$this->db->query('SELECT count(*) FROM leads')->fetchColumn());
        self::assertSame(1,$this->db->query("SELECT count(*) FROM activity WHERE change_code='lead.created'")->fetchColumn());
        self::assertSame(1,$this->db->query('SELECT count(*) FROM outbox')->fetchColumn());
        $api = new QualificationService($this->db);
        $card = $api->card(11,$result['number']);
        self::assertSame('storefront',$card['source']);
        self::assertSame(self::SKU,$card['product']['sku']);
        self::assertSame('2400.00',$card['product']['price']);
        self::assertSame(2,$card['quantity']);
        $this->expectException(\DomainException::class);
        $api->card(13,$result['number']);
    }

    public function testRejectedAndStaleRequests(): void
    {
        $data = $this->input();
        foreach (['price'=>'1','product_id'=>'2','consent'=>'0','tell_modal'=>'+79991112233','signature'=>'bad',
            'intent'=>[],'action'=>'cart','quantity'=>'99','stamp'=>'x'] as $key=>$value) {
            $this->refuse([$key=>$value]+$data);
        }
        $this->refuse(['product_id'=>'2']+$data,422,'ITS-02');
        $other = new Checkout($this->db,bin2hex(random_bytes(32)),11);
        $this->refuse($other->fields($this->catalog->storefront(self::SKU),'oneclick')+$data);
        $this->db->query('UPDATE catalog_pages SET price=price+1');
        $this->refuse($data,409);
        $next = $this->input();
        $this->catalog->change(self::SKU,1,'archive');
        $this->refuse($next,404);
        self::assertSame(0,$this->db->query('SELECT count(*) FROM leads')->fetchColumn());
        self::assertSame([],$this->basket);
    }

    public function testCartIsIndependent(): void
    {
        $data = $this->input('cart');
        foreach ([false,true] as $expected) {
            self::assertSame($expected,$this->checkout->submit(self::SKU,$data,$this->basket)['repeat']);
        }
        $this->refuse(['quantity'=>'1']+$data,409);
        $this->refuse(['quantity'=>'7']+$this->input('cart'));
        self::assertSame(2,$this->basket['items'][self::SKU]);
        self::assertSame(['VKORZINU'],array_column($this->basket['events'],'goal'));
        self::assertSame(0,$this->db->query('SELECT count(*) FROM leads')->fetchColumn());
    }

    public function testAuditRejectsWrongCanonicalAndMarkerOnly(): void
    {
        $product = $this->catalog->storefront(self::SKU);
        $html = '<link rel="canonical" href="https://example.invalid/"><p>VKORZINU</p>';
        $issues = Audit::inspect($html,$product,Checkout::path(self::SKU));
        self::assertContains('Неверный canonical',$issues);
        self::assertContains('Не найден маркер цели VKORZINU',$issues);
    }
}
