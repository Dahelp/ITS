<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
$root = realpath($argv[1] ?? '');
$mode = $argv[2] ?? '';
if (!$root || !is_file($root . '/config/init.php') || !in_array($mode, ['audit', 'publish'], true)) {
    throw new RuntimeException('Invalid site or mode');
}
$root = str_replace('\\', '/', $root);
$manifest = json_decode((string)file_get_contents(__DIR__ . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$allowed = ['app/views/itscenter/Category/view.php', 'app/views/itscenter/Complete/view.php'];
if (array_keys($manifest) !== $allowed) throw new RuntimeException('Unexpected file scope');
$lint = static function (string $file): void {
    $out = [];
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $out, $status);
    if ($status !== 0) throw new RuntimeException('PHP lint failed');
};
$atomic = static function (string $file, string $bytes, int $mode) use ($lint): void {
    $temp = tempnam(dirname($file), '.seo-headings-');
    if ($temp === false) throw new RuntimeException('Cannot stage file');
    try {
        if (file_put_contents($temp, $bytes) !== strlen($bytes) || !chmod($temp, $mode)) {
            throw new RuntimeException('Cannot stage content or permissions');
        }
        $lint($temp);
        if (!rename($temp, $file)) throw new RuntimeException('Cannot replace file');
    } finally {
        if (is_file($temp)) unlink($temp);
    }
};
$files = [];
foreach ($manifest as $relative => $entry) {
    $target = $root . '/' . $relative;
    if (is_link($target) || str_replace('\\', '/', (string)realpath($target)) !== $target) throw new RuntimeException('Unsafe target');
    $before = file_get_contents($target);
    $after = file_get_contents(__DIR__ . '/' . basename(dirname($relative)) . '.php');
    if ($before === false || $after === false) throw new RuntimeException('Cannot read template');
    if (!hash_equals($entry['after'], hash('sha256', $after))) throw new RuntimeException('Package mismatch');
    if (!in_array(hash('sha256', $before), [$entry['before'], $entry['after']], true)) {
        throw new RuntimeException('Template drift: ' . $relative);
    }
    $lint(__DIR__ . '/' . basename(dirname($relative)) . '.php');
    $files[$relative] = ['target' => $target, 'before' => $before, 'after' => $after, 'mode' => fileperms($target) & 0777];
}
$receipt = ['mode' => $mode, 'templates' => [], 'database_writes' => 0];
foreach ($files as $relative => $f) $receipt['templates'][$relative] = ['before' => hash('sha256', $f['before']), 'after' => hash('sha256', $f['after'])];
if ($mode === 'publish') {
    $backup = __DIR__ . '/backup';
    if (!mkdir($backup, 0700)) throw new RuntimeException('Cannot create private backup');
    foreach ($files as $relative => $f) {
        $backupFile = $backup . '/' . basename(dirname($relative)) . '.php';
        if (file_put_contents($backupFile, $f['before'], LOCK_EX) !== strlen($f['before']) || !chmod($backupFile, 0600)) {
            throw new RuntimeException('Cannot back up template');
        }
    }
    $written = [];
    try {
        foreach ($files as $relative => $f) {
            if (!hash_equals(hash('sha256', $f['before']), hash_file('sha256', $f['target']))) throw new RuntimeException('Late template drift');
            $atomic($f['target'], $f['after'], $f['mode']);
            $written[] = $relative;
            if (!hash_equals($manifest[$relative]['after'], hash_file('sha256', $f['target']))) throw new RuntimeException('Installed hash mismatch');
        }
        require_once $root . '/app/services/HtmlPageCache.php';
        if (!(new \app\services\HtmlPageCache())->invalidate()) throw new RuntimeException('Cache invalidation failed');
        $receipt['html_cache_invalidated'] = true;
    } catch (Throwable $error) {
        foreach (array_reverse($written) as $relative) {
            $f = $files[$relative];
            $atomic($f['target'], $f['before'], $f['mode']);
        }
        throw $error;
    }
    $receipt['backup_directory'] = $backup;
}
$json = json_encode($receipt, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
if (file_put_contents(__DIR__ . '/receipt.json', $json, LOCK_EX) !== strlen($json)) throw new RuntimeException('Cannot save receipt');
echo $json . PHP_EOL;
