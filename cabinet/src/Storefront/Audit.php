<?php
declare(strict_types=1);

namespace ITS\Storefront;

use ITS\Core\{Access,Store};
use ITS\Catalog\Catalog;

final class Audit
{
    public function __construct(private Store $db, private int $actor) {}

    public function authorize(): void
    {
        (new Access($this->db))->requireScope($this->actor,['team'=>1,'kind'=>'catalog','owner'=>null],'publish');
    }

    public function routes(): array
    {
        $this->authorize();
        $text = file_get_contents(dirname(__DIR__,3).'/config/routes.php');
        preg_match_all("~^Router::add\\('([^']+)',\\s*\\[([^;]+?)\\]\\);~m",$text,$calls,PREG_SET_ORDER|PREG_OFFSET_CAPTURE);
        $rows = [];
        foreach ($calls as $match) {
            $options = $match[2][0];
            if (!preg_match("~'controller'\\s*=>\\s*'([A-Za-z]+)'~",$options,$controller)
                || !preg_match("~'action'\\s*=>\\s*'([A-Za-z]+)'~",$options,$action)
                || str_contains($options,"'prefix'")) continue;
            if (!in_array($controller[1],['Main','Product','Catalog','Category','Complete','Podbor','Size','Cross',
                'Technics','Protector','Brand','Disk','Tipshiny','Ground','Rim','Pages','News','Services','Promo',
                'Articles','Favorites'],true)) continue;
            $rows[] = ['line'=>substr_count(substr($text,0,$match[0][1]),"\n")+1,
                'pattern'=>$match[1][0],'controller'=>$controller[1],'action'=>$action[1]];
        }
        return $rows;
    }

    public function products(callable $render): array
    {
        $this->authorize();
        $catalog = new Catalog($this->db,$this->actor);
        $rows = [];
        foreach ($this->db->query('SELECT sku,content FROM catalog_revisions JOIN catalog_pages USING(sku)
            WHERE team=1 AND revision=1 ORDER BY sku') as $r) {
            $sku = $r['sku'];
            $base = json_decode($r['content'],true,32,JSON_THROW_ON_ERROR);
            try {
                $product = $catalog->storefront($sku);
            } catch (\DomainException) {
                $rows[] = ['sku'=>$sku,'status'=>404,'issues'=>['Карточка недоступна']];
                continue;
            }
            $html = $render($product,$sku,$catalog);
            $issues = self::inspect($html,$base,Checkout::path($sku));
            $rows[] = ['sku'=>$sku,'status'=>200,'issues'=>$issues,'revision'=>$product['live']];
        }
        return $rows;
    }

    public static function inspect(string $html,array $base,?string $path=null): array
    {
        $doc = new \DOMDocument();
        $doc->loadHTML('<?xml encoding="utf-8" ?>'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        $xpath = new \DOMXPath($doc);
        $issues = [];
        foreach (['//title'=>'seo','//h1'=>'title','//meta[@name="description"]/@content'=>'description'] as $query=>$key) {
            $nodes = $xpath->query($query);
            if ($nodes->length!==1 || trim($nodes->item(0)->textContent)!==trim($base[$key])) {
                $issues[] = ['seo'=>'Title','title'=>'H1','description'=>'Метаописание'][$key].' отличается от версии 1';
            }
        }
        $links = $xpath->query('//link[@rel="canonical" and normalize-space(@href)!=""]/@href');
        if (!$links->length) $issues[] = 'Нет canonical';
        elseif ($links->length!==1 || ($path!==null && $links->item(0)->textContent!=='http://'.($_SERVER['HTTP_HOST'] ?? '').$path)) {
            $issues[] = 'Неверный canonical';
        }
        $form = $xpath->query('//form[.//input[@name="oneclick"]]')->item(0);
        if (!$form instanceof \DOMElement) {
            $issues[] = 'Нет формы oneclick';
        } else {
            if (strtoupper($form->getAttribute('method'))!=='POST') $issues[] = 'Метод oneclick отличается';
            if ($path!==null && $form->getAttribute('action')!==$path) $issues[] = 'Неверный адрес oneclick';
            foreach (['quantity','product_id','tell_modal','csrf','consent','intent','signature'] as $name) {
                if (!$xpath->query('.//*[@name="'.$name.'"]',$form)->length) $issues[] = 'Нет поля '.$name;
            }
        }
        if (!$xpath->query('//form[@data-goal="VKORZINU" and .//input[@name="action" and @value="cart"]]')->length) $issues[] = 'Не найден маркер цели VKORZINU';
        return $issues;
    }
}
