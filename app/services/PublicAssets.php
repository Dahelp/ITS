<?php
namespace app\services;

/** Public read-only page resources. Unknown editor classes retain the full CSS. */
final class PublicAssets
{
    public static function applies(array $route): bool
    {
        return empty($route['prefix']) && in_array($route['controller'] ?? '', ['Main','Cross','Technics','Pages','News','Services','Articles','Promo'], true);
    }
    private static function build(): ?array
    {
        static $checked = false, $build = null;
        if ($checked) return $build;
        $checked = true;
        $file = WWW . '/css/public.min.json';
        if (!is_file($file) || !is_file(WWW . '/css/public.min.css')) return null;
        $meta = json_decode((string)file_get_contents($file), true);
        if (empty($meta['sources']) || empty($meta['output_sha256'])) return null;
        foreach ($meta['sources'] as $name => $hash) {
            if (str_contains($name, '..') || str_contains($name, '\\') || !preg_match('~^(app|public|vendor)/[a-zA-Z0-9_./-]+$~D', $name)) return null;
            $source = dirname(WWW) . '/' . $name;
            if (!is_file($source)) return null;
            $raw = file_get_contents($source);
            if (is_array($hash) && ($hash['kind'] ?? '') === 'source') {
                $actual = hash('sha256', preg_replace('/^[ \t]*\n/m', '', str_replace("\r\n", "\n", $raw)));
                if ($actual !== ($hash['hash'] ?? null)) return null;
            } elseif (hash('sha256', str_replace("\r\n", "\n", $raw)) !== $hash) return null;
        }
        if (hash_file('sha256', WWW . '/css/public.min.css') !== $meta['output_sha256']) return null;
        return $build = $meta;
    }
    public static function mode(string $html): string
    {
        $meta = self::build();
        if (!$meta) return 'fallback';
        $excluded = array_fill_keys($meta['excluded_classes'] ?? [], true);
        $html = preg_replace('~<(script|style)\b[^>]*>[\s\S]*?</\1>~i', '', $html);
        preg_match_all('~\bclass\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s>]+))~i', $html, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $list = html_entity_decode(($match[1] ?? '') ?: (($match[2] ?? '') ?: ($match[3] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            foreach (preg_split('/\s+/', trim($list)) as $name) if (isset($excluded[$name])) return 'fallback';
        }
        return 'subset';
    }
    public static function css(string $html): string
    {
        if (self::mode($html) === 'subset') return (string)file_get_contents(WWW . '/css/public.min.css');
        $css = (string)file_get_contents(WWW . '/css/site.bundle.min.css');
        foreach (['checkout-account','stock-notify'] as $name) $css .= "\n" . file_get_contents(WWW . '/css/' . $name . '.css');
        return $css;
    }
}
