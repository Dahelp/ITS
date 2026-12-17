<?php
declare(strict_types=1);

namespace ITS\Catalog;

use DomainException;
use ITS\Core\{Access,Store};

final class Catalog
{
    public const STATES = ['draft'=>'Черновик','review'=>'На проверке','approved'=>'Согласовано',
        'scheduled'=>'Запланировано','published'=>'Опубликовано','archived'=>'В архиве'];
    public const ACTIONS = ['save'=>'Сохранить черновик','submit'=>'На проверку','approve'=>'Согласовать',
        'revise'=>'На доработку','schedule'=>'Запланировать','publish'=>'Опубликовать на стенде',
        'rollback'=>'Вернуть предыдущую версию','archive'=>'В архив','restore'=>'Восстановить'];
    public const FIELDS = ['title'=>'Название','body'=>'Описание','image'=>'Иллюстрация','seo'=>'SEO-заголовок','description'=>'Метаописание'];
    public const IMAGES = ['filter'=>'Фильтр','belt'=>'Ремень','pair'=>'Комплект'];
    private const FLOW = [
        'published'=>['save'=>'draft','archive'=>'archived','rollback'=>'published'],
        'draft'=>['save'=>'draft','submit'=>'review'],
        'review'=>['approve'=>'approved','revise'=>'draft'],
        'approved'=>['schedule'=>'scheduled','publish'=>'published','revise'=>'draft'],
        'scheduled'=>['publish'=>'published','revise'=>'draft'],
        'archived'=>['restore'=>'published']
    ];

    public function __construct(private Store $db, private int $actor) {}

    public static function install(Store $db): void
    {
        if (!$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='catalog_pages'")->fetchColumn()) {
            $db->atomic(fn()=>$db->db->exec(file_get_contents(__DIR__.'/../../database/Catalog.sql')));
        }
    }

    private function page(string $sku): array
    {
        $p = $this->db->query('SELECT * FROM catalog_pages WHERE sku=? AND team=1',[$sku])->fetch();
        if (!$p) throw new DomainException('denied');
        return $p;
    }

    private function allow(array $p,string $right): void
    {
        (new Access($this->db))->requireScope($this->actor,$p+['kind'=>'catalog','owner'=>null],$right);
    }

    private function revision(string $sku,int $rev): array
    {
        $json = $this->db->query('SELECT content FROM catalog_revisions WHERE sku=? AND revision=?',[$sku,$rev])->fetchColumn();
        return json_decode($json,true,32,JSON_THROW_ON_ERROR);
    }

    public function storefront(string $sku): array
    {
        $p = $this->page($sku);
        if ($p['state']==='archived') throw new DomainException('denied');
        return $this->revision($sku,$p['live'])+array_intersect_key($p,array_flip(['sku','price','stock','live']));
    }

    public function editor(string $sku): array
    {
        $p = $this->page($sku);
        $this->allow($p,'read');
        $p['items'] = $this->db->query('SELECT sku FROM catalog_pages WHERE team=? ORDER BY sku',[$p['team']])->fetchAll(\PDO::FETCH_COLUMN);
        $p['content'] = $this->revision($sku,$p['current_rev']);
        $p['published'] = $this->revision($sku,$p['live']);
        $p['log'] = $this->db->query('SELECT * FROM catalog_log WHERE sku=? ORDER BY version DESC',[$sku])->fetchAll();
        $p['actions'] = [];
        foreach (self::FLOW[$p['state']] as $action=>$state) {
            if ($action==='rollback' && !$p['previous']) continue;
            try {
                $this->allow($p,self::right($action));
                $p['actions'][] = $action;
            } catch (DomainException) {
                continue;
            }
        }
        return $p;
    }

    private static function right(string $action): string
    {
        return in_array($action,['save','submit'],true)?'write':'publish';
    }

    private function save(string $sku,array $data): int
    {
        if (array_diff_key($data,self::FIELDS)) throw new DomainException('Защищённое поле');
        foreach (['title'=>140,'body'=>4000,'seo'=>120,'description'=>320,'image'=>20] as $field=>$limit) {
            if (!is_string($data[$field] ?? null) || trim($data[$field])==='' || mb_strlen($data[$field])>$limit) {
                throw new DomainException('Проверьте поле «'.self::FIELDS[$field].'»');
            }
        }
        if (!isset(self::IMAGES[$data['image']])) throw new DomainException('Неизвестная иллюстрация');
        $rev = $this->db->query('SELECT max(revision)+1 FROM catalog_revisions WHERE sku=?',[$sku])->fetchColumn();
        $this->db->query('INSERT INTO catalog_revisions VALUES(?,?,?)',[$sku,$rev,json_encode($data,JSON_THROW_ON_ERROR)]);
        return $rev;
    }

    public function change(string $sku,int $version,string $action,array $data=[]): void
    {
        $this->db->atomic(function () use ($sku,$version,$action,$data) {
            $p = $this->page($sku);
            $this->allow($p,self::right($action));
            if ($p['version']!==$version) throw new DomainException('Карточка изменилась. Сверьте версию.');
            $state = self::FLOW[$p['state']][$action] ?? null;
            if (!$state) throw new DomainException('Недоступный переход');
            $now = time();
            $due = null;
            $rev = $p['current_rev'];
            $live = $p['live'];
            $previous = $p['previous'];
            if ($action==='save') $rev = $this->save($sku,$data);
            if ($action==='schedule') {
                $raw = $data['due'] ?? '';
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,new \DateTimeZone('Europe/Moscow'));
                if (!$date || $date->format('Y-m-d\TH:i')!==$raw || $date->getTimestamp()<=$now) {
                    throw new DomainException('Укажите будущее время по Москве');
                }
                $due = $date->getTimestamp();
            }
            if ($action==='publish') {
                if ($p['due']>$now) throw new DomainException('Срок публикации ещё не наступил');
                $previous = $live;
                $live = $rev;
            }
            if ($action==='rollback') {
                if (!$previous) throw new DomainException('Нет предыдущей публикации');
                $rev = $previous;
                $previous = $live;
                $live = $rev;
            }
            $changed = $this->db->query('UPDATE catalog_pages SET state=?,current_rev=?,live=?,previous=?,due=?,
                version=version+1 WHERE sku=? AND version=?',[$state,$rev,$live,$previous,$due,$sku,$version]);
            if (!$changed->rowCount()) throw new DomainException('Обновите карточку');
            $this->db->query('INSERT INTO catalog_log VALUES(?,?,?,?,?,?)',[$sku,$version+1,$rev,$this->actor,$action,$now]);
        });
    }
}
