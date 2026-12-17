<?php
declare(strict_types=1);

namespace ITS\Insights;

use DomainException;
use InvalidArgumentException;
use ITS\Core\{Store,Access};

final class Insights
{
    public const RULES = ['allow'=>'Без исключения','blocked'=>'Запрет обхода robots.txt',
        'noindex'=>'Директива noindex','alternate'=>'Canonical на другой товар'];

    public function __construct(private Store $db, private int $actor) {}

    private function authorize(): void
    {
        $access = new Access($this->db);
        foreach (['lead','catalog'] as $kind) {
            $access->requireScope($this->actor,['team'=>1,'kind'=>$kind,'owner'=>null],'team');
        }
    }

    public function registry(array $input): array
    {
        $this->authorize();
        $mode = $input['mode'] ?? 'local';
        $rule = $input['rule'] ?? 'allow';
        $rows = $this->db->query("SELECT p.sku,p.state,p.stock,p.live,r.content,
            coalesce((SELECT max(happened) FROM catalog_log WHERE sku=p.sku
            AND action IN ('publish','rollback','restore')),p.captured) AS modified
            FROM catalog_pages p JOIN catalog_revisions r ON r.sku=p.sku AND r.revision=p.live
            WHERE p.team=1 ORDER BY p.sku")->fetchAll();
        $items = array_column($rows,'sku');
        $sku = $input['sku'] ?? ($items[0] ?? '');
        if (!in_array($mode,['local','public'],true) || !is_string($rule) || !isset(self::RULES[$rule])
            || !in_array($sku,$items ?: [''],true)) throw new InvalidArgumentException();
        $model = $mode==='public';
        $url = static fn(string $id)=>($model?'https://catalog.invalid':'').'/?store=1&sku='.rawurlencode($id);
        $pages = [];
        foreach ($rows as $r) {
            $id = $r['sku'];
            $policy = $model && $id===$sku ? $rule : 'allow';
            $address = $url($id);
            $other = array_values(array_diff($items,[$id]));
            if ($policy==='alternate' && !$other) throw new InvalidArgumentException();
            $canonical = $policy==='alternate' ? $url($other[0]) : $address;
            $http = $r['state']==='archived' ? 404 : 200;
            $blocked = $policy==='blocked';
            $noindex = !$model || $policy==='noindex';
            $eligible = $http===200 && !$blocked && !$noindex && $canonical===$address;
            $pages[] = [
                'sku'=>$id,'url'=>$address,'canonical'=>$canonical,'http'=>$http,'blocked'=>$blocked,
                'noindex'=>$noindex,'eligible'=>$eligible,'lastmod'=>gmdate('Y-m-d\TH:i:s\Z',$r['modified']),
                'title'=>json_decode($r['content'],true,32,JSON_THROW_ON_ERROR)['seo'],
                'stock'=>$r['stock'],'revision'=>$r['live']
            ];
        }
        return $pages;
    }

    public function xml(array $input): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($this->registry($input) as $page) {
            if (!$page['eligible']) continue;
            $xml .= "\n  <url><loc>".htmlspecialchars($page['url'],ENT_XML1,'UTF-8').'</loc><lastmod>'.$page['lastmod'].'</lastmod></url>';
        }
        return $xml."\n</urlset>";
    }

    public function leads(): array
    {
        $this->authorize();
        return $this->db->query("WITH matched AS (
            SELECT l.number,CASE WHEN l.source='search' THEN 'search' WHEN l.source='unknown' THEN 'unknown' WHEN l.source='storefront' THEN 'storefront'
                ELSE 'other' END AS channel, count(a.event_id) AS n
            FROM leads l LEFT JOIN activity a ON a.lead_id=l.number AND a.change_code='lead.created'
            WHERE l.team=1 GROUP BY l.number,l.source)
            SELECT channel,count(*) AS total,sum(n>0) AS confirmed,sum(n=0) AS missing,
                sum(max(0,n-1)) AS duplicates FROM matched GROUP BY channel ORDER BY channel")->fetchAll();
    }

    public function orders(): array
    {
        $this->authorize();
        return $this->db->query("WITH ledger AS (
            SELECT order_id,sum(CASE WHEN kind='payment' THEN amount ELSE 0 END) AS paid,
                sum(CASE WHEN kind='refund' THEN -amount ELSE 0 END) AS refunded
            FROM order_events GROUP BY order_id)
            SELECT count(*) AS orders,coalesce(sum(o.total),0) AS booked,
                coalesce(sum(e.paid),0) AS paid,coalesce(sum(e.refunded),0) AS refunded,
                coalesce(sum(e.paid-e.refunded),0) AS net
            FROM sales_orders o JOIN deals d ON d.id=o.deal JOIN leads l ON l.number=d.lead
            LEFT JOIN ledger e ON e.order_id=o.id WHERE l.team=1")->fetch();
    }
}
