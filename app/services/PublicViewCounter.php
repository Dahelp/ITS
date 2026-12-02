<?php
namespace app\services;

/** Preserve existing content view statistics on both HTML cache hits and misses. */
final class PublicViewCounter
{
    public static function record(array $server): void
    {
        if (($server['REQUEST_METHOD'] ?? '') !== 'GET') return;
        $path = parse_url((string)($server['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        if (!is_string($path) || !preg_match('~^/(pages|news|articles|services|promo)/([a-z0-9-]+)$~D', $path, $match)) return;
        try {
            $config = require dirname(__DIR__,2) . '/config/config_db.php';
            $db = new \PDO($config['dsn'], $config['user'], $config['pass'], [\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION, \PDO::ATTR_TIMEOUT=>1]);
            // This statistic is not page content and must not invalidate the catalogue.
            $q = $db->prepare("UPDATE contents c JOIN content_type t ON t.id=c.type_id
                SET c.clicks=c.clicks+1 WHERE t.param_url=? AND c.alias=?
                AND t.hide='show' AND t.hide_clicks='show' AND c.hide='show'");
            $q->execute([$match[1], $match[2]]);
        } catch (\Throwable $error) {
            error_log('Public content view counter unavailable');
        }
    }
}
