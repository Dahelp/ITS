<?php
declare(strict_types=1);

namespace ITS\Storefront;

use InvalidArgumentException;

final class Comparison
{
    private const LABELS = ['title'=>'Title','description'=>'Метаописание','h1'=>'H1','canonical'=>'Canonical',
        'noindex'=>'Noindex','blocked'=>'Запрет обхода','sitemap'=>'Sitemap','forms'=>'Формы и поля','goals'=>'Цели'];

    public static function example(): string
    {
        $old = '/product/demo';
        $new = '/product/demo-new';
        $page = ['path'=>$old,'status'=>200,'title'=>'Фильтр ITS','description'=>'Описание фильтра','h1'=>'Фильтр',
            'canonical'=>$old,'noindex'=>false,'blocked'=>false,'sitemap'=>true,
            'forms'=>[['id'=>'callback','method'=>'POST','action'=>'/callback','fields'=>['phone','consent']]],
            'goals'=>['VKORZINU']];
        return json_encode(['before'=>[$page],'after'=>[['path'=>$old,'status'=>301,'location'=>$new],
            ['path'=>$new,'canonical'=>$new]+$page],'redirects'=>[['from'=>$old,'to'=>$new]]],
            JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }

    private static function check(bool $ok,string $message='Проверьте структуру снимка'): void
    {
        if (!$ok) throw new InvalidArgumentException($message);
    }

    private static function path(mixed $path): string
    {
        self::check(is_string($path) && strlen($path)<=512 &&
            preg_match('~^/(?:[\pL\pN._-]+/)*[\pL\pN._-]*$~uD',$path)===1 &&
            !preg_match('~/(?:\.|\.\.)(?:/|$)~',$path),'Нужен локальный путь без параметров');
        return $path;
    }

    private static function keys(mixed $row,array $fields): void
    {
        self::check(is_array($row) && count($row)===count($fields) && !array_diff($fields,array_keys($row)),
            'Проверьте обязательные и лишние поля');
    }

    private static function items(mixed $items): array
    {
        self::check(is_array($items) && array_is_list($items) && count($items)<=50,'Ожидается список до 50 записей');
        return $items;
    }

    private static function names(mixed $input): array
    {
        $names = self::items($input);
        foreach ($names as $name) self::check(is_string($name) && preg_match('/^[a-zA-Z0-9_.:-]{1,80}$/D',$name)===1);
        self::check(count($names)===count(array_unique($names)),'Повтор имени');
        sort($names,SORT_STRING);
        return $names;
    }

    private static function pages(mixed $input,bool $baseline): array
    {
        $result = [];
        foreach (self::items($input) as $row) {
            $path = self::path($row['path'] ?? null);
            self::check(!isset($result[$path]),'Повтор пути в снимке');
            $code = $row['status'] ?? null;
            self::check(is_int($code) && ($code===200 || (!$baseline && $code>=300 && $code<=599)),'Проверьте HTTP-код');
            if ($code===301) {
                self::keys($row,['path','status','location']);
                self::path($row['location']);
            } elseif ($code!==200) {
                self::keys($row,['path','status']);
            } else {
                self::keys($row,array_merge(['path','status'],array_keys(self::LABELS)));
                foreach (['title','description','h1'] as $field) self::check(is_string($row[$field]) && strlen($row[$field])<=2000);
                foreach (['noindex','blocked','sitemap'] as $field) self::check(is_bool($row[$field]));
                if ($row['canonical']!=='') self::path($row['canonical']);
                $row['goals'] = self::names($row['goals']);
                $forms = [];
                foreach (self::items($row['forms']) as $form) {
                    self::keys($form,['id','method','action','fields']);
                    $id = self::names([$form['id']])[0];
                    self::check(!isset($forms[$id]) && in_array($form['method'],['POST','GET'],true),'Проверьте ID и метод формы');
                    $forms[$id] = [$form['method'],self::path($form['action']),self::names($form['fields'])];
                }
                ksort($forms);
                $row['forms'] = $forms;
            }
            $result[$path] = $row;
        }
        return $result;
    }

    public static function compare(string $json): array
    {
        self::check(strlen($json)<=65536,'Максимум 64 КиБ');
        $data = json_decode($json,true,16,JSON_THROW_ON_ERROR);
        self::keys($data,['before','after','redirects']);
        $before = self::pages($data['before'],true);
        self::check((bool)$before,'Нужен хотя бы один исходный URL');
        $after = self::pages($data['after'],false);
        $map = [];
        foreach (self::items($data['redirects']) as $pair) {
            self::keys($pair,['from','to']);
            $from = self::path($pair['from']);
            $to = self::path($pair['to']);
            self::check(isset($before[$from]) && !isset($map[$from]) && $from!==$to,'Проверьте источник и цель 301');
            $map[$from] = $to;
        }
        $report = [];
        foreach ($before as $path=>$old) {
            $issues = [];
            $dest = $map[$path] ?? $path;
            if ($dest!==$path) {
                if (($after[$path]['location'] ?? null)!==$dest) $issues[] = 'Нет согласованного 301';
                if (isset($map[$dest]) || ($after[$dest]['status'] ?? null)===301) $issues[] = 'Цепочка или цикл';
            }
            $new = $after[$dest] ?? null;
            if (!$new) $issues[] = 'Нет снимка целевой страницы';
            elseif ($new['status']!==200) $issues[] = 'HTTP '.$new['status'].' вместо 200';
            else {
                $old['canonical'] = $map[$old['canonical']] ?? $old['canonical'];
                foreach (self::LABELS as $key=>$label) {
                    if ($new[$key]!==$old[$key]) $issues[] = $label;
                }
                if ($new['sitemap'] && ($new['blocked'] || $new['noindex'] || $new['canonical']!==$dest)) {
                    $issues[] = 'В sitemap недопустимый URL';
                }
            }
            $report[] = compact('path','dest','issues');
        }
        foreach (array_diff(array_keys($after),array_keys($before),array_values($map)) as $extra) {
            $report[] = ['path'=>'—','dest'=>$extra,'issues'=>['Дополнительный URL вне карты']];
        }
        return $report;
    }
}
