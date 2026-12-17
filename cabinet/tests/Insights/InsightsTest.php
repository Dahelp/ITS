<?php
declare(strict_types=1);

namespace ITS\Tests\Insights;

use ITS\Catalog\Catalog;
use ITS\Core\{Store,Outbox};
use ITS\CRM\{IntakeService,SalesService,QualificationService,OrderService};
use ITS\Insights\Insights;
use ITS\Tests\CRM\{QualificationFixture,ReportFixture,IntakeFixture};
use PHPUnit\Framework\TestCase;

final class InsightsTest extends TestCase
{
    private Store $db;
    private Insights $report;
    private const MODEL = ['mode'=>'public','sku'=>'ITS-02'];

    protected function setUp(): void
    {
        $this->db = QualificationFixture::fresh();
        ReportFixture::seed($this->db);
        Catalog::install($this->db);
        $this->report = new Insights($this->db,11);
    }

    public function testPublishedOnly(): void
    {
        $cms = new Catalog($this->db,11);
        $sku = 'ITS-01';
        $this->db->query('UPDATE catalog_pages SET captured=1000 WHERE sku=?',[$sku]);
        $pages = $this->report->registry(self::MODEL);
        $cms->change($sku,1,'save',['seo'=>'Title 2']+$cms->editor($sku)['content']);
        $cms->change($sku,2,'submit');
        $cms->change($sku,3,'approve');
        self::assertSame($pages,$this->report->registry(self::MODEL));
        $cms->change($sku,4,'publish');
        $published = $this->report->registry(self::MODEL)[0];
        self::assertSame('Title 2',$published['title']);
        self::assertNotSame($pages[0]['lastmod'],$published['lastmod']);
        $cms->change($sku,5,'rollback');
        self::assertSame($pages[0]['title'],$this->report->registry(self::MODEL)[0]['title']);
        $cms->change($sku,6,'archive');
        self::assertSame(404,$this->report->registry(self::MODEL)[0]['http']);
        self::assertStringNotContainsString($sku,$this->report->xml(self::MODEL));
        $cms->change($sku,7,'restore');
        self::assertStringContainsString($sku,$this->report->xml(self::MODEL));
    }

    public function testSitemapPolicy(): void
    {
        self::assertStringNotContainsString('<url>',$this->report->xml([]));
        self::assertSame(2,substr_count($this->report->xml(self::MODEL),'<url>'));
        foreach (['blocked','noindex','alternate'] as $rule) {
            $query = self::MODEL+['rule'=>$rule];
            $page = $this->report->registry($query)[1];
            self::assertSame($rule==='blocked',$page['blocked']);
            self::assertSame($rule==='noindex',$page['noindex']);
            self::assertSame($rule==='alternate',$page['canonical']!==$page['url']);
            $doc = new \DOMDocument();
            self::assertTrue($doc->loadXML($this->report->xml($query),LIBXML_NONET));
            self::assertSame(1,$doc->getElementsByTagName('url')->length);
            self::assertSame('https://catalog.invalid/?store=1&sku=ITS-01',$doc->getElementsByTagName('loc')->item(0)->textContent);
        }
        $this->expectException(\InvalidArgumentException::class);
        $this->report->xml(['sku'=>'https://example.invalid']);
    }

    public function testEventCoverage(): void
    {
        $sum = fn($key)=>array_sum(array_column($this->report->leads(),$key));
        self::assertSame(20,$sum('missing'));
        $intake = new IntakeService($this->db,1,11);
        $data = IntakeFixture::request(3);
        [$status,$lead] = $intake->accept($data,false);
        self::assertSame(201,$status);
        self::assertSame(200,$intake->accept($data,false)[0]);
        self::assertSame(1,$sum('confirmed'));
        self::assertSame(0,$sum('duplicates'));
        (new Outbox($this->db))->record(0,$lead['number'],null,'lead.created','lead');
        self::assertSame(1,$sum('duplicates'));
        self::assertSame(1,$sum('confirmed'));
        self::assertSame(21,$sum('total'));
        self::assertStringNotContainsString($data['phone'],json_encode($this->report->leads()));
    }

    public function testOrderReconciliation(): void
    {
        SalesService::install($this->db);
        OrderService::install($this->db);
        self::assertSame(0,$this->report->orders()['net']);
        (new QualificationService($this->db))->change(11,'14',1,'link-client',['candidateId'=>'one']);
        $task = $this->db->query("SELECT * FROM tasks WHERE context_id='14' LIMIT 1")->fetch();
        $d = (new SalesService($this->db,11))->create('14',2,[
            'subject'=>'Test','expected'=>'2027-01-15','task'=>$task['id'],'taskVersion'=>$task['version']]);
        $s = new OrderService($this->db,11);
        $q = $s->issue($d,0,'2099-01-01',[['name'=>'A','qty'=>1,'price'=>'1000','stock'=>1]]);
        $s->act($d,$q,'approve');
        $s->act($d,$q,'order');
        self::assertSame(0,$this->report->orders()['paid']);
        foreach (['400','600','250'] as $i=>$value) {
            $token = bin2hex(random_bytes(16));
            for ($j=0;$j<2;$j++) $s->event($d,$i+1,$token,$i===2?'refund':'payment',$value);
        }
        self::assertSame(['orders'=>1,'booked'=>100000,'paid'=>100000,'refunded'=>25000,'net'=>75000],$this->report->orders());
    }

    public function testTeamBoundaries(): void
    {
        foreach ([0,12,13,21] as $actor) {
            $report = new Insights($this->db,$actor);
            foreach (['leads','orders','xml'] as $method) {
                try {
                    $method==='xml' ? $report->xml(self::MODEL) : $report->$method();
                    self::fail('Expected denial');
                } catch (\DomainException $error) {
                    self::assertSame('denied',$error->getMessage());
                }
            }
        }
    }
}
