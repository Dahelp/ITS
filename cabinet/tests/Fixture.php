<?php
declare(strict_types=1);

namespace ITS\Tests;

use ITS\Core\Store;

final class Fixture
{
    public static function fresh(): Store
    {
        $store = new Store(new \PDO('sqlite::memory:'));
        $store->db->exec('PRAGMA foreign_keys=ON');
        $store->db->exec(file_get_contents(__DIR__.'/../database/Core.sql'));
        foreach ([[1,11],[1,12],[2,21],[1,13]] as [$team,$actor]) {
            $store->query('INSERT INTO members(team,actor) VALUES(?,?)', [$team,$actor]);
            foreach (['lead.read','lead.write'] as $permission) {
                $store->query('INSERT INTO permissions VALUES(?,?,?)', [$team,$actor,$permission]);
            }
        }
        $store->db->exec("INSERT INTO permissions VALUES(1,11,'lead.team'),(2,21,'lead.team');
            INSERT INTO contexts VALUES('a',1,'lead',12),('b',2,'lead',21)");
        return $store;
    }
}
