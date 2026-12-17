<?php
declare(strict_types=1);

namespace ITS\Tests\Strategy;

use ITS\Core\Store;
use ITS\Strategy\{Policy,GraphService};
use ITS\Tests\Fixture;

final class GraphFixture
{
    public static function fresh(): Store
    {
        $db = Fixture::fresh();
        self::install($db);
        return $db;
    }

    public static function install(Store $db): void
    {
        foreach (['archived_imports'=>'Undo','measurements'=>'Metrics','occurrences'=>'Recurrence'] as $table=>$migration) {
            if (!$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?",[$table])->fetchColumn()) {
                $db->atomic(fn()=>$db->db->exec(file_get_contents(__DIR__."/../../database/$migration.sql")));
            }
        }
        if ($db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='goals'")->fetchColumn()) return;
        $db->atomic(function () use ($db) {
            foreach (['Graph','Workspace','Review','Import'] as $name) {
                $db->db->exec(file_get_contents(__DIR__."/../../database/$name.sql"));
            }
            foreach ([[1,11],[1,12],[1,13],[2,21]] as [$team,$actor]) {
                $rights = in_array($actor,[11,21],true) ? ['read','write','team','export','bulk'] : ['read','write'];
                foreach ($rights as $right) {
                    $db->query('INSERT INTO permissions VALUES(?,?,?)',[$team,$actor,'initiative.'.$right]);
                }
            }
            $g = new GraphService(new Policy($db,11,1));
            $goal = $g->goal(['title'=>'Сохранить каждое обращение','starts'=>'2026-12-01','ends'=>'2027-03-01',
                'target'=>100,'unit'=>'%','source'=>'Тестовая CRM','method'=>'Доля заявок с подтверждением']);
            $initiative = $g->initiative(['title'=>'Проверка заявок с сайта','goals'=>[$goal],
                'hypothesis'=>'Повтор после сбоя не создаёт вторую заявку','effect'=>'Меньше пропущенных звонков']);
            $base = ['initiative'=>$initiative,'owner'=>12,'reviewer'=>11,'priority'=>'P1'];
            $a = $g->create(['title'=>'Сверить формы звонка и заказа','criteria'=>'Приложить номера двух заявок',
                'direction'=>'Аналитика','due'=>strtotime('yesterday 18:00')]+$base);
            $b = $g->create(['title'=>'Проверить повторную отправку','criteria'=>'При повторе номер сохранился',
                'predecessor'=>$a,'direction'=>'Разработка','due'=>strtotime('tomorrow 18:00')]+$base);
            $g->create(['title'=>'Подготовить отчёт по обращениям','criteria'=>'Приложить сверку с журналом',
                'predecessor'=>$b,'direction'=>'Продажи','priority'=>'P2']+$base);
            foreach ([['cms','Страница сайта','Форма обратного звонка · телефон и согласие',0],
                ['audit','Проверка формы','Повтор должен вернуть прежний номер',0],
                ['spec','Спецификация пилота','Десять повторов не увеличивают число обращений',1]] as $r) {
                $db->query('INSERT INTO resources VALUES(?,1,?,?,?,?)',[$r[0],...$r]);
                $db->query('INSERT INTO links VALUES(?,?)',[$a,$r[0]]);
            }
        });
    }
}
