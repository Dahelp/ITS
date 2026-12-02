<?php
namespace app\services;

/** Use the existing photo formats and reserve their real intrinsic size. */
final class PublicLcpImage
{
    private static array $sizes = [];
    private static function size(string $path): array|false
    {
        if (!array_key_exists($path, self::$sizes)) self::$sizes[$path] = is_file(WWW . $path) ? (@getimagesize(WWW . $path) ?: false) : false;
        return self::$sizes[$path];
    }
    public static function render(string $path, string $alt, array $options = []): string
    {
        $path = '/' . ltrim($path, '/');
        if (!str_starts_with($path, '/images/') || str_contains($path, '..') || str_contains($path, '\\') || str_contains($path, "\0")) $path = '/images/no_image.jpg';
        $stem = preg_replace('~\.(?:avif|webp|jpe?g|png)$~i', '', $path);
        $valid = [];
        foreach (array_unique([$stem . '.avif', $path, $stem . '.webp']) as $candidate) {
            if ($size = self::size($candidate)) $valid[$candidate] = $size;
        }
        $avif = isset($valid[$stem . '.avif']) ? $stem . '.avif' : false;
        $webp = isset($valid[$stem . '.webp']) ? $stem . '.webp' : false;
        $fallback = isset($valid[$path]) ? $path : ($webp ?: '/images/no_image.jpg');
        $preferred = $avif ?: ($webp ?: $fallback);
        $size = $valid[$preferred] ?? (self::size($fallback) ?: [125, 200]);
        $options += ['eager' => true, 'attrs' => ['itemprop' => 'image']];
        // Validate against WWW above: DOCUMENT_ROOT can point above the public
        // directory on an Apache alias. Keep source selection identical locally
        // and on hosting, without changing the general Product picture helper.
        $base = rtrim((string)(\ishop\App::$app->getProperty('base_url') ?: PATH), '/');
        $sources = '';
        foreach (['image/avif' => $avif, 'image/webp' => $webp] as $type => $source) {
            if ($source && $source !== $fallback) $sources .= '<source type="'.$type.'" srcset="'.htmlspecialchars($base.$source, ENT_QUOTES, 'UTF-8').'">';
        }
        return '<picture>'.$sources.\app\helpers\Img::img($fallback, $alt, (int)$size[0], (int)$size[1], $options).'</picture>';
    }
}
