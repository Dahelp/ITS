<?php
namespace app\services;

/** Record PHP time to headers for successful anonymous catalog navigation. */
final class PageCacheTiming
{
    private const MAX_HOURLY_BYTES = 2097152;

    public static function summarize(string $dir, int $now): array
    {
        $from = $now - 86400;
        $groups = array_fill_keys(['HIT','MISS','BYPASS'], ['count'=>0,'microseconds'=>0]);
        $oldest = null;
        $firstHour = null;
        $reasons = [];
        $attributedSince = null;
        $missedHours = 0;
        foreach (glob($dir.'/*.log') ?: [] as $file) {
            $handle = @fopen($file, 'rb');
            if (!$handle) continue;
            if (flock($handle, LOCK_SH | LOCK_NB)) {
                $hour = (int)fgets($handle, 32);
                if ($hour > 0) $firstHour = min($firstHour ?? $hour, $hour);
                while (($line = fgets($handle, 96)) !== false) {
                    if (!preg_match('/^(\d+) (HIT|MISS|BYPASS) (\d+)(?: ([a-z-]+))?\n$/D', $line, $match)) continue;
                    $time = (int)$match[1];
                    if ($time < $from || $time > $now) continue;
                    $oldest = min($oldest ?? $time, $time);
                    $groups[$match[2]]['count']++;
                    $groups[$match[2]]['microseconds'] += (int)$match[3];
                    if (isset($match[4])) {
                        $attributedSince = min($attributedSince ?? $time, $time);
                        $reason = $match[4];
                        $reasons[$match[2]][$reason] = ($reasons[$match[2]][$reason] ?? 0) + 1;
                    }
                }
            } else $missedHours++;
            fclose($handle);
        }
        $count = array_sum(array_column($groups, 'count'));
        foreach ($groups as &$group) {
            $group['share_pct'] = $count ? 100 * $group['count'] / $count : null;
            $group['mean_php_to_headers_ms'] = $group['count'] ? $group['microseconds'] / $group['count'] / 1000 : null;
            unset($group['microseconds']);
        }
        unset($group);
        return ['from'=>gmdate('c',$from),'to'=>gmdate('c',$now),'first_sample'=>($oldest===null ? null : gmdate('c',$oldest)),
            'history_started_by_hour'=>($firstHour===null ? null : gmdate('c',$firstHour*3600)), 'requests'=>$count,'groups'=>$groups,
            'reason_counts_from'=>$attributedSince===null ? null : gmdate('c',$attributedSince),'reasons'=>$reasons,'skipped_slots'=>$missedHours];
    }

    public static function record(string $path, string $method, array $headers): void
    {
        if ($method !== 'GET' || http_response_code() !== 200 || session_id() !== '' || !empty($_COOKIE[session_name()])
            || !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || !empty($_SERVER['HTTP_AUTHORIZATION'])
            || !preg_match('~^/(?:category/|catalog(?:/|$)|product/|cross/|technics(?:/|$))~D', $path)) return;
        $status = null;
        foreach ($headers as $header) {
            if (stripos($header, 'Set-Cookie:') === 0) return;
            if (preg_match('/^X-Page-Cache: (HIT|MISS|BYPASS)$/iD', $header, $match)) $status = strtoupper($match[1]);
        }
        if ($status === null || !isset($_SERVER['REQUEST_TIME_FLOAT'])) return;

        $now = microtime(true);
        $hour = intdiv((int)$now, 3600);
        $elapsed = max(0, (int)round(($now - (float)$_SERVER['REQUEST_TIME_FLOAT']) * 1000000));
        $dir = dirname(__DIR__, 2).'/tmp/page-cache-timing';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) return;
        $handle = @fopen($dir.'/'.($hour % 48).'.log', 'c+b');
        if (!$handle) return;
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB)) return;
            if (trim((string)fgets($handle, 32)) !== (string)$hour) {
                if (!ftruncate($handle, 0) || !rewind($handle)) return;
                fwrite($handle, $hour."\n");
            }
            if (fseek($handle, 0, SEEK_END) !== 0 || ftell($handle) >= self::MAX_HOURLY_BYTES) return;
            $reason = $status==='HIT' ? 'served' : (class_exists(HtmlPageCache::class, false) ? HtmlPageCache::lastReason() : 'unknown');
            fwrite($handle, (int)$now." $status $elapsed $reason\n");
        } finally {
            fclose($handle);
        }
    }
}
