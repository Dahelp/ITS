<?php
namespace app\services;

/** Conservative, explainable relations. Never uses a matching diameter alone. */
final class ProductRelationPlanner
{
    public static function describe(array $p): array
    {
        $name = mb_strtolower(str_replace(['х', 'Х', '×', ',', '–', '—'], ['x', 'x', 'x', '.', '-', '-'], $p['name']));
        $cat = (int)$p['category_id'];
        $type = in_array($cat, [38,39,40,42], true) ? 'service' : (in_array($cat,[26,27,28,29,30],true) ? 'rim' : match($cat) {31=>'tube',32=>'flap',33=>'seal',41=>'ring',43,44,45=>'chain',default=>'tire'});
        $size = '';
        if (preg_match('/\d+(?:\.\d+)?(?:x\d+(?:\.\d+)?(?:\s+1\/2)?|\/\d+(?:\.\d+)?)?(?:\s*-?\s*r\s*|\s*-\s*)\d+(?:\.\d+)?/u', $name, $m)) {
            $size = preg_replace('/\s+/', '', $m[0]);
        }
        // Rim profile letters (D/E/F/S/T) are part of the mating interface.
        if (in_array($type,['rim','ring'],true) && preg_match('/\d+(?:\.\d+)?[a-z]*(?:x|\/[\d.]+-|-)[\d.]+/u',$name,$m)) $size=$m[0];
        $size = preg_replace_callback('/\d+(?:\.\d+)?/', static fn($m)=>(string)(float)$m[0], $size);
        $diameter = preg_match('/(?:-|x|r)r?(\d+(?:\.\d+)?)$/', $size, $m) ? (float)$m[1] : null;
        $kind = preg_match('/цельнолит|solid|бандаж/u',$name) ? 'solid' : 'pneumatic';
        if (preg_match('/в сборе|колесо цельнолит/u',$name)) $kind='assembly';
        $mount = preg_match('/clip|quick/u',$name) ? 'clip' : (preg_match('/std|stand|стандарт/u',$name) ? 'standard' : 'unknown');
        $seal = preg_match('/\bttf?\b/u',$name) ? 'tt' : (preg_match('/\btl\b/u',$name) ? 'tl' : 'unknown');
        $fittings=[];
        foreach (['et','pcd','hub'] as $key) if (preg_match('/'.$key.'\s*(-?\d+(?:\.\d+)?(?:x\d+(?:\.\d+)?)?)/u',$name,$m)) $fittings[$key]=$m[1];
        $construction = str_contains($size,'r') ? 'radial' : 'diagonal';
        $axle=preg_match('/рулев/u',$name)?'steer':(preg_match('/ведущ/u',$name)?'drive':(preg_match('/прицеп/u',$name)?'trailer':(preg_match('/универсаль/u',$name)?'universal':'unknown')));
        return $p + ['type'=>$type,'size'=>$size,'diameter'=>$diameter,'kind'=>$kind,'mount'=>$mount,'sealing'=>$seal,'fittings'=>$fittings,'construction'=>$construction,'axle'=>$axle];
    }

    public static function plan(array $products): array
    {
        $items=[];
        foreach($products as $p) {
            if (in_array((int)$p['category_id'],[4,10,11,12,13,14,15,16,17],true)) continue;
            $items[(int)$p['id']]=self::describe($p);
        }
        $result=['related_product'=>[],'similar_product'=>[],'service_product'=>[],'unmatched'=>[]];
        foreach($items as $id=>$p) {
            $count=0;
            foreach($items as $tid=>$q) {
                if($id===$tid || $q['hide']!=='show') continue;
                $table=null;$reason='';
                if($p['type']==='service' && $q['type']!=='service' && self::canRecommendService($q,$p)) {
                    $table='related_product';$reason='Товар с подходящим диаметром для услуги';
                } elseif($q['type']==='service' && $p['type']!=='service') {
                    if(self::canRecommendService($p,$q)) {$table='service_product';$reason='Шиномонтаж спецтехники: посадочный диаметр '.$p['diameter'];}
                } elseif($p['size']!=='' && $p['size']===$q['size']) {
                    if($p['type']===$q['type'] && $p['category_id']===$q['category_id']) {
                        $fits=match($p['type']) {
                            'tire'=>$p['kind']===$q['kind'] && $p['construction']===$q['construction'] && ((int)$p['category_id']!==36 || $p['axle']===$q['axle']) && ($p['kind']==='solid' ? $p['mount']===$q['mount'] : $p['sealing']===$q['sealing']),
                            'rim'=>count($p['fittings'])===3 && $p['fittings']===$q['fittings'],
                            'tube','flap'=>true,
                            'chain'=>true,
                            default=>false,
                        };
                        if($fits) {$table='similar_product';$reason='Точный типоразмер и исполнение';}
                    } elseif ((in_array($p['type'],['tube','flap'],true) && $q['type']==='tire' && $q['kind']==='pneumatic' && $q['sealing']==='tt')
                        || (in_array($q['type'],['tube','flap'],true) && $p['type']==='tire' && $p['kind']==='pneumatic' && $p['sealing']==='tt')
                        || (in_array($p['type'],['tube','flap'],true) && in_array($q['type'],['tube','flap'],true))) {
                        $table='related_product';$reason='Камерный комплект точного размера';
                    } elseif(($p['type']==='chain' && $q['type']==='tire' && $q['kind']==='pneumatic') || ($q['type']==='chain' && $p['type']==='tire' && $p['kind']==='pneumatic')) {
                        $table='related_product';$reason='Цепи и пневматическая шина точного размера';
                    } elseif(in_array($p['type'],['rim','ring'],true) && in_array($q['type'],['rim','ring'],true)) {
                        $table='related_product';$reason='Точное обозначение профиля обода';
                    }
                } elseif((int)$p['category_id']===2 && (int)$q['category_id']===2 && !empty($p['model']) && $p['model']===$q['model'] && $p['brand_id']===$q['brand_id'] && self::atvPair($p['size'],$q['size'])) {
                    $table='related_product';$reason='Парные передние/задние ATV одной модели и бренда';
                }
                if($table!==null) {$result[$table][]= ['product_id'=>$id,'target_id'=>$tid,'reason'=>$reason];$count++;}
            }
            if($count===0) $result['unmatched'][]=['id'=>$id,'name'=>$p['name'],'reason'=>'Нет подтверждённого соответствия в каталоге'];
        }
        return $result;
    }

    public static function serviceFits(string $name, float $diameter): bool
    {
        if(!preg_match('/(\d+(?:\.\d+)?)(?:\s*-\s*(\d+(?:\.\d+)?))?\s*дюйм/u',$name,$m)) return false;
        $from=(float)$m[1];$to=isset($m[2])?(float)$m[2]:$from;
        return $diameter >= $from && $diameter <= $to;
    }

    /** The specialist price bands exclude truck fitting (17.5–19.5 and 22.5). */
    public static function canRecommendService(array $product, array $service): bool
    {
        $p=isset($product['type'])?$product:self::describe($product);
        if(!in_array((int)$p['category_id'],[9,18,19,20,21,22,23,24,26,27,28,30,35],true)
            || !in_array($p['type'],['tire','rim'],true)
            || $p['kind']!=='pneumatic' || $p['diameter']===null
            || (int)$service['category_id']!==38) return false;
        $name=mb_strtolower(str_replace([',','–','—'],['.','-','-'],$service['name']));
        if(!preg_match('/^(?:демонтаж(?:-монтаж)?|монтаж)\b/u',$name)
            || !preg_match('/(\d+(?:\.\d+)?)(?:\s*-\s*(\d+(?:\.\d+)?))?\s*дюйм/u',$name,$m)) return false;
        $range=[(float)$m[1],isset($m[2])?(float)$m[2]:(float)$m[1]];
        if(!in_array($range,[[8.0,10.0],[12.0,15.0],[16.5,18.0],[20.0,20.0]],true)) return false;
        return self::serviceFits($name,$p['diameter']);
    }

    public static function invalidSimilarReason(array $p, array $q): ?string
    {
        if($p['type']!==$q['type']) return 'Разные типы изделий';
        if($p['type']==='service') return null;
        if($p['type']==='tire' && $p['kind']!==$q['kind']) return 'Разное исполнение шины';
        if((int)$p['category_id']===36 && $p['axle']!=='unknown' && $q['axle']!=='unknown' && $p['axle']!==$q['axle']) return 'Разное назначение оси грузовой шины';
        if($p['size']!=='' && $q['size']!=='' && $p['size']!==$q['size']) return 'Разные полные типоразмеры';
        if($p['type']==='rim' && count($p['fittings'])===3 && count($q['fittings'])===3 && $p['fittings']!==$q['fittings']) return 'Разные крепления диска';
        if($p['type']==='tire' && $p['kind']==='solid' && $p['mount']!=='unknown' && $q['mount']!=='unknown' && $p['mount']!==$q['mount']) return 'Разное крепление цельнолитой шины';
        return null;
    }

    private static function atvPair(string $a,string $b): bool
    {
        foreach([['25x8-12','25x10-12'],['26x9-12','26x11-12'],['27x9-12','27x11-12'],['26x9-14','26x11-14'],['27x9-14','27x11-14'],['28x9-14','28x11-14'],['29x9-14','29x11-14']] as $pair) if(($a===$pair[0]&&$b===$pair[1])||($b===$pair[0]&&$a===$pair[1])) return true;
        return false;
    }
}
