<?php
declare(strict_types=1);

namespace ITS\Tests\Storefront;

use ITS\Catalog\Catalog;
use ITS\Storefront\{Audit,Comparison};
use ITS\Tests\CRM\QualificationFixture;
use PHPUnit\Framework\TestCase;

final class StorefrontTest extends TestCase
{
    private function sample(): array
    {
        return json_decode(Comparison::example(),true,16,JSON_THROW_ON_ERROR);
    }

    private function issues(array $data): array
    {
        return Comparison::compare(json_encode($data,JSON_THROW_ON_ERROR))[0]['issues'];
    }

    public function testInventoryAndScope(): void
    {
        $db = QualificationFixture::fresh();
        Catalog::install($db);
        $routes = (new Audit($db,11))->routes();
        $names = array_column($routes,'controller');
        foreach (['Product','Category','Main','Articles','Services'] as $name) self::assertContains($name,$names);
        foreach (['Cron','Avito','AvitoMobile','Static','Cookie'] as $name) self::assertNotContains($name,$names);
        $lines = file(dirname(__DIR__,3).'/config/routes.php');
        foreach ($routes as $route) self::assertStringContainsString($route['pattern'],$lines[$route['line']-1]);
        foreach ([12,13,21,0] as $id) {
            try {
                (new Audit($db,$id))->routes();
                self::fail('Expected refusal');
            } catch (\DomainException $e) {
                self::assertSame('denied',$e->getMessage());
            }
        }
    }

    public function testProductChecks(): void
    {
        $db = QualificationFixture::fresh();
        Catalog::install($db);
        $audit = new Audit($db,11);
        $cms = new Catalog($db,11);
        $render = static fn($p)=>'<title>'.$p['seo'].'</title><meta name="description" content="'.$p['description'].'"><h1>'.$p['title'].'</h1>';
        $initial = $audit->products($render);
        self::assertCount(2,$initial);
        foreach ($initial as $r) {
            self::assertSame(['Нет canonical','Нет формы oneclick','Не найден маркер цели VKORZINU'],$r['issues']);
        }
        $sku = 'ITS-01';
        $cms->change($sku,1,'save',['seo'=>'New title']+$cms->editor($sku)['content']);
        self::assertSame($initial,$audit->products($render));
        $cms->change($sku,2,'submit');
        $cms->change($sku,3,'approve');
        $cms->change($sku,4,'publish');
        self::assertContains('Title отличается от версии 1',$audit->products($render)[0]['issues']);
        $cms->change($sku,5,'archive');
        self::assertSame(404,$audit->products($render)[0]['status']);
        self::assertSame($initial[1],$audit->products($render)[1]);
    }

    public function testDirectAndUnchanged(): void
    {
        $data = $this->sample();
        self::assertSame([],$this->issues($data));
        $data['after'] = $data['before'];
        $data['redirects'] = [];
        $data['after'][0]['forms'][0]['fields'] = ['consent','phone'];
        self::assertSame([],$this->issues($data));
        $data['after'] = [];
        self::assertContains('Нет снимка целевой страницы',$this->issues($data));
    }

    public function testLossesAndUnexpectedTargets(): void
    {
        $data = $this->sample();
        $data['after'][1]['forms'][0]['method'] = 'GET';
        $data['after'][1]['goals'] = [];
        $data['after'][1]['canonical'] = '/else';
        $data['after'][1]['noindex'] = true;
        $data['after'][1]['blocked'] = true;
        $data['after'][1]['h1'] = '';
        $data['after'][0]['location'] = '/other';
        $issues = $this->issues($data);
        foreach (['Формы и поля','Цели','Canonical','Noindex','Запрет обхода','H1','Нет согласованного 301','В sitemap недопустимый URL'] as $label) {
            self::assertContains($label,$issues);
        }
        $data['after'][1] = ['path'=>'/product/demo-new','status'=>404];
        self::assertContains('HTTP 404 вместо 200',$this->issues($data));
        foreach (['/product/demo','/another'] as $location) {
            $data['after'][1] = ['path'=>'/product/demo-new','status'=>301,'location'=>$location];
            self::assertContains('Цепочка или цикл',$this->issues($data));
        }
    }

    public function testInvalidInputs(): void
    {
        foreach (['//example.invalid','https://example.invalid','/../abc','/x?phone=y','/a#b','/x/%2e%2e'] as $path) {
            $data = $this->sample();
            $data['after'][1]['path'] = $path;
            $this->reject($data);
        }
        $data = $this->sample();
        $data['after'][] = $data['after'][0];
        $this->reject($data);
        $data = $this->sample();
        $data['before'][0]['forms'][0]['values'] = [];
        $this->reject($data);
        $data = $this->sample();
        $data['before'][0]['title'] = str_repeat('a',65536);
        $this->reject($data);
    }

    private function reject(array $data): void
    {
        try {
            $this->issues($data);
            self::fail('Invalid input accepted');
        } catch (\InvalidArgumentException $e) {
            self::assertNotEmpty($e->getMessage());
        }
    }
}
