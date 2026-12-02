<?php
namespace app\services {
    function gzencode($data, $level = -1, $encoding = FORCE_GZIP) {
        $GLOBALS['compression_probe']('encode');
        return \gzencode($data, $level, $encoding);
    }
    function gzdecode($data, $maxLength = 0) {
        $GLOBALS['compression_probe']('decode');
        return \gzdecode($data, $maxLength);
    }
}
namespace {
    if (PHP_SAPI !== 'cli') exit(1);
    require $argv[1] ?? dirname(__DIR__) . '/app/services/HtmlPageCache.php';
    $dir = dirname(__DIR__) . '/tmp/compression-lock-' . bin2hex(random_bytes(6));
    $cache = new \app\services\HtmlPageCache($dir);
    if (!$cache->invalidate()) throw new \RuntimeException('Fixture generation');
    $calls = [];
    $GLOBALS['compression_probe'] = static function (string $operation) use ($dir, &$calls): void {
        $lock = fopen($dir . '/writers.lock', 'c');
        $available = flock($lock, LOCK_EX | LOCK_NB);
        if ($available) flock($lock, LOCK_UN);
        fclose($lock);
        if (!$available) throw new \RuntimeException('Global guard held during ' . $operation);
        $calls[] = $operation;
    };
    $key = hash('sha256', 'large public page');
    $html = '<!doctype html><html><head><title>Fixture</title></head><body>' . str_repeat('category-css;', 50000) . '</body></html>';
    if (!$cache->write($key, $cache->stamp(), $html, [])) throw new \RuntimeException('Write failed');
    if (($cache->read($key)['html'] ?? null) !== $html || $calls !== ['encode', 'decode']) throw new \RuntimeException('Round trip');
    $GLOBALS['compression_probe'] = static function (string $operation) use ($cache): void { if ($operation === 'encode') $cache->invalidate(); };
    if ($cache->write($key, $cache->stamp(), $html, [])) throw new \RuntimeException('Generation changed during compression must reject publication');
    if ($cache->read($key) !== null) throw new \RuntimeException('Old generation leaked');
    echo "HTML cache: compression/decompression outside global guard; mutation during compression rejects stale publication OK\n";
}
