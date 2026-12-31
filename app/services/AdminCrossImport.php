<?php
namespace app\services;

final class AdminCrossImport
{
    public static function rows(array $post): array {
        $keys=['cross_id','product_id','vendor_id','cross_name','cross_abbreviated_name','tip_cross','equipment_vendor'];
        $count=is_array($post['cross_id']??null)?count($post['cross_id']):0;
        if ($count<1 || $count>5000) throw new \DomainException('Проверьте строки импорта.');
        foreach($keys as $key) if (!is_array($post[$key]??null) || count($post[$key])!==$count || array_keys($post[$key])!==range(0,$count-1)) throw new \DomainException('Неполные строки импорта.');
        $rows=[];
        for($i=0;$i<$count;$i++) {
            $row=[];
            foreach($keys as $key) {
                $value=$post[$key][$i];
                if (!is_scalar($value)) throw new \DomainException('Некорректная строка импорта.');
                $value=trim((string)$value);
                if (in_array($key,['cross_name','cross_abbreviated_name'],true)) {
                    if ($value==='' || mb_strlen($value)>500 || preg_match('/[\x00-\x1f]/',$value)) throw new \DomainException('Проверьте название кросс-номера.');
                    $row[$key]=$value;
                } else {
                    if (!preg_match('/^\d{1,10}$/D',$value)) throw new \DomainException('Некорректный идентификатор импорта.');
                    $row[$key]=(int)$value;
                }
            }
            if ($row['product_id']<1 || $row['tip_cross']>4 || $row['equipment_vendor']>2) throw new \DomainException('Проверьте товар и тип кросс-номера.');
            $rows[]=$row;
        }
        return $rows;
    }
    public static function save(array $rows): void {
        \R::begin();
        try {
            foreach($rows as $row) {
                $values=[$row['cross_id'],$row['product_id'],$row['vendor_id'],$row['cross_name'],$row['cross_abbreviated_name'],$row['tip_cross'],$row['equipment_vendor']];
                $existing=\R::findOne('plagins_cross','cross_abbreviated_name = ?',[$row['cross_abbreviated_name']]);
                if ($existing) { $values[]=(int)$existing['id']; \R::exec('UPDATE plagins_cross SET cross_id=?, product_id=?, vendor_id=?, cross_name=?, cross_abbreviated_name=?, tip_cross=?, equipment_vendor=? WHERE id=?',$values); }
                else \R::exec('INSERT IGNORE INTO plagins_cross (cross_id, product_id, vendor_id, cross_name, cross_abbreviated_name, tip_cross, equipment_vendor) VALUES (?,?,?,?,?,?,?)',$values);
            }
            \R::commit();
        } catch(\Throwable $e) {\R::rollback();throw $e;}
    }
}
