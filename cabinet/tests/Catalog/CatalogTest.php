<?php
declare(strict_types=1);

namespace ITS\Tests\Catalog;

use ITS\Catalog\Catalog;
use ITS\Core\Store;
use ITS\Tests\CRM\QualificationFixture;
use PHPUnit\Framework\TestCase;

final class CatalogTest extends TestCase
{
    private const SKU = 'ITS-01';
    private const DATA = ['title'=>'New','image'=>'pair','body'=>'Description','seo'=>'New SEO','description'=>'New meta'];
    private Store $db;
    private Catalog $admin;
    private Catalog $editor;

    protected function setUp(): void
    {
        $this->db = QualificationFixture::fresh();
        Catalog::install($this->db);
        Catalog::install($this->db);
        $this->admin = new Catalog($this->db,11);
        $this->editor = new Catalog($this->db,12);
    }

    private function rejected(callable $work): void
    {
        try {
            $work();
            self::fail('Unexpected access');
        } catch (\DomainException $e) {
            self::assertNotEmpty($e->getMessage());
        }
    }

    public function testOwnershipAndPreview(): void
    {
        $sku = self::SKU;
        $e = $this->editor;
        $original = $e->storefront($sku);
        foreach (['sku','stock','price','source','url'] as $field) {
            $this->rejected(fn()=>$e->change($sku,1,'save',self::DATA+[$field=>0]));
        }
        $this->rejected(fn()=>$e->change($sku,1,'save',['image'=>'file']+self::DATA));
        $e->change($sku,1,'save',self::DATA);
        $this->rejected(fn()=>$this->admin->change($sku,1,'save',self::DATA));
        self::assertSame(self::DATA,$e->editor($sku)['content']);
        self::assertSame($original,$e->storefront($sku));
        foreach ([13,21,0] as $id) {
            $other = new Catalog($this->db,$id);
            $this->rejected(fn()=>$other->editor($sku));
            $this->rejected(fn()=>$other->change($sku,2,'submit'));
        }
        $this->db->query('UPDATE members SET active=0 WHERE actor=12');
        $this->rejected(fn()=>$e->editor($sku));
        self::assertCount(1,$this->admin->editor($sku)['log']);
    }

    private function approved(): void
    {
        $sku = self::SKU;
        $this->editor->change($sku,1,'save',self::DATA);
        $this->rejected(fn()=>$this->admin->change($sku,2,'publish'));
        $this->editor->change($sku,2,'submit');
        $this->rejected(fn()=>$this->editor->change($sku,3,'approve'));
        $this->admin->change($sku,3,'approve');
    }

    public function testScheduleAndCancellation(): void
    {
        $this->approved();
        $a = $this->admin;
        $sku = self::SKU;
        $this->rejected(fn()=>$a->change($sku,4,'schedule',['due'=>'2099-02-30T12:00']));
        $a->change($sku,4,'schedule',['due'=>'2099-12-31T20:00']);
        $this->rejected(fn()=>$a->change($sku,5,'publish'));
        self::assertSame(1,$a->storefront($sku)['live']);
        $a->change($sku,5,'revise');
        self::assertNull($a->editor($sku)['due']);
        $this->rejected(fn()=>$a->change($sku,6,'publish'));
        $this->editor->change($sku,6,'submit');
        $a->change($sku,7,'approve');
        $a->change($sku,8,'schedule',['due'=>'2099-12-31T20:00']);
        $this->db->query('UPDATE catalog_pages SET due=? WHERE sku=?',[time()-1,$sku]);
        $a->change($sku,9,'publish');
        $this->rejected(fn()=>$a->change($sku,9,'publish'));
        self::assertSame(2,$a->storefront($sku)['live']);
        self::assertCount(9,$a->editor($sku)['log']);
    }

    public function testRollbackAndArchive(): void
    {
        $a = $this->admin;
        $sku = self::SKU;
        $before = $a->storefront($sku);
        $other = $a->storefront('ITS-02');
        $this->rejected(fn()=>$a->change($sku,1,'rollback'));
        $this->approved();
        $this->rejected(fn()=>$this->editor->change($sku,4,'publish'));
        $a->change($sku,4,'publish');
        self::assertSame(self::DATA,array_intersect_key($a->storefront($sku),self::DATA));
        $a->change($sku,5,'rollback');
        self::assertSame($before,$a->storefront($sku));
        $a->change($sku,6,'archive');
        $this->rejected(fn()=>$a->storefront($sku));
        $a->change($sku,7,'restore');
        self::assertSame($before,$a->storefront($sku));
        self::assertSame($other,$a->storefront('ITS-02'));
        $this->editor->change($sku,8,'save',self::DATA);
        self::assertSame(3,$a->editor($sku)['current_rev']);
        self::assertSame(12,$a->editor($sku)['log'][0]['actor']);
    }
}
