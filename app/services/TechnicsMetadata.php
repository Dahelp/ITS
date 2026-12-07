<?php
namespace app\services;

/** Literal Title corrections from the supplied CSV; no description changes. */
final class TechnicsMetadata
{
    public static function titleForAlias(string $alias, string $fallback): string
    {
        static $rules = null;
        if ($rules === null) {
            $rules = json_decode(file_get_contents(dirname(__DIR__).'/data/title-h1-csv-20261207.json'), true, 512, JSON_THROW_ON_ERROR);
        }
        $rule = $rules['/technics/'.$alias] ?? null;
        if (!$rule || trim($fallback) !== trim($rule['before'])) return $fallback;
        return (string)$rule['after'];
    }
}
