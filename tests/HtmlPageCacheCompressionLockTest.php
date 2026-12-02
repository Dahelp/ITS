<?php
namespace app\services {
    function file_put_contents($file, $data, $flags = 0, $context = null) {
        if (preg_match('/^[a-f0-9]{2}$/D', basename(dirname($file)))) $GLOBALS['compression_probe']('stage-write');
        return \file_put_contents($file, $data, $flags, $context);
    }
    function file_get_contents($file, $includePath = false, $context = null, $offset = 0, $length = null) {
        if (str_ends_with($file, '.htmlcache')) $GLOBALS['compression_probe']('entry-read');
        return $length === null ? \file_get_contents($file, $includePath, $context, $offset) : \file_get_contents($file, $includePath, $context, $offset, $length);
    }
    function glob($pattern, $flags = 0) {
        if (str_ends_with($pattern, '*.htmlcache')) $GLOBALS['compression_probe']('shard-prune');
        return \glob($pattern, $flags);
    }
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
    if (($cache->read($key)['html'] ?? null) !== $html || $calls !== ['encode', 'stage-write', 'shard-prune', 'entry-read', 'decode']) throw new \RuntimeException('Round trip');
    $GLOBALS['compression_probe'] = static function (string $operation) use ($cache): void { if ($operation === 'encode') $cache->invalidate(); };
    if ($cache->write($key, $cache->stamp(), $html, [])) throw new \RuntimeException('Generation changed during compression must reject publication');
    if ($cache->read($key) !== null) throw new \RuntimeException('Old generation leaked');
    foreach (['stage-write', 'entry-read'] as $phase) {
        $GLOBALS['compression_probe'] = static function (): void {};
        if (!$cache->write($key, $cache->stamp(), $html, [])) throw new \RuntimeException('Race fixture');
        $GLOBALS['compression_probe'] = static function (string $operation) use ($cache, $phase): void { if ($operation === $phase) $cache->invalidate(); };
        if ($phase === 'stage-write' && $cache->write($key, $cache->stamp(), $html, [])) throw new \RuntimeException('Staging race');
        if ($cache->read($key) !== null) throw new \RuntimeException('Read/staging race leaked old generation');
    }
    echo "HTML cache: compression, entry I/O and pruning outside global guard; generation races rejected OK\n";
}
