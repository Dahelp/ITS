<?php
namespace app\services;

final class AdminActionSecurity
{
    public static function token(): string {return $_SESSION['admin_action_csrf'] ??= bin2hex(random_bytes(32));}
    public static function check(array $server, array $session, $token): void {
        if (($session['user']['role'] ?? '') !== 'admin' || ($server['REQUEST_METHOD'] ?? '') !== 'POST'
            || !is_string($token) || !is_string($session['admin_action_csrf'] ?? null) || !hash_equals($session['admin_action_csrf'],$token)) {
            throw new \RuntimeException('Проверка формы не пройдена. Обновите страницу.',403);
        }
    }
    public static function mediaSection(string $section): string {
        if (!in_array($section,['product','complete','review','category','brand','contents','content','technics','technics_type','technics_manufacturer','technics_brand','filtrs'],true)) throw new \InvalidArgumentException('Неизвестный раздел изображений');
        return $section;
    }
    public static function imagePath(string $root, string $section, string $mode, string $file): string {
        self::mediaSection($section);
        if (!in_array($mode,['baseimg','mini','gallery','unload','tmp'],true) || $file === '' || strlen($file)>255 || preg_match('~[\\\\/:*?"<>|\x00-\x1f]~',$file) || !preg_match('/\.(?:jpe?g|png|gif|webp|avif|bmp)$/iD',$file)) throw new \InvalidArgumentException('Недопустимый путь изображения');
        $base=realpath($root.'/images');
        $dir=realpath($root.'/images/'.$section.'/'.$mode);
        if (!$base || !$dir || !str_starts_with(str_replace('\\','/',$dir).'/',rtrim(str_replace('\\','/',$base),'/').'/')) throw new \InvalidArgumentException('Каталог изображений недоступен');
        $target=$dir.DIRECTORY_SEPARATOR.$file;
        if (is_link($target)) throw new \InvalidArgumentException('Недопустимый путь изображения');
        return $target;
    }
}
