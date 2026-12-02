<?php
namespace app\services;

/** Fail back to original CSS if a source changes without rebuilding the subset. */
final class CategoryAssets
{
    public static function supportsContent(string $html): bool
    {
        static $classes;
        if ($classes === null) {
            $meta = json_decode((string)@file_get_contents(WWW . '/css/category.min.json'), true);
            $classes = array_fill_keys($meta['content_classes'] ?? [], true);
        }
        preg_match_all('/\bclass\s*=\s*["\']([^"\']*)["\']/i', $html, $matches);
        foreach ($matches[1] as $list) {
            foreach (preg_split('/\s+/', trim($list)) as $name) {
                if ($name !== '' && !isset($classes[$name])) return false;
            }
        }
        return true;
    }

    public static function enabled(): bool
    {
        static $enabled;
        if ($enabled !== null) return $enabled;
        $enabled = false;
        $css = WWW . '/css/category.min.css';
        $meta = WWW . '/css/category.min.json';
        if (!is_file($css) || !is_file($meta)) return false;
        $build = json_decode((string)file_get_contents($meta), true);
        if (empty($build['sources']) || empty($build['output_sha256'])) return false;
        foreach ($build['sources'] as $name => $hash) {
            if (!preg_match('/^[a-z0-9.-]+\.css$/D', $name)) return false;
            $source = WWW . '/css/' . $name;
            if (!is_file($source) || hash('sha256', str_replace("\r\n", "\n", file_get_contents($source))) !== $hash) return false;
        }
        return $enabled = hash_file('sha256', $css) === $build['output_sha256'];
    }
}
