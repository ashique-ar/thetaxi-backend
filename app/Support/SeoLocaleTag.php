<?php

namespace App\Support;

final class SeoLocaleTag
{
    private const WELL_FORMED_TAG = '~^(?:(?:[a-z]{2,3}(?:-[a-z]{3}){0,3}|[a-z]{4}|[a-z]{5,8})(?:-[a-z]{4})?(?:-(?:[a-z]{2}|[0-9]{3}))?(?:-(?:[a-z0-9]{5,8}|[0-9][a-z0-9]{3}))*(?:-[0-9a-wy-z](?:-[a-z0-9]{2,8})+)*(?:-x(?:-[a-z0-9]{1,8})+)?|x(?:-[a-z0-9]{1,8})+|art-lojban|cel-gaulish|en-gb-oed|i-(?:ami|bnn|default|enochian|hak|klingon|lux|mingo|navajo|pwn|tao|tay|tsu)|no-(?:bok|nyn)|sgn-(?:be-fr|be-nl|ch-de)|zh-(?:guoyu|hakka|min(?:-nan)?|xiang))$~i';

    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $tag = str_replace('_', '-', trim($value));

        return $tag !== '' && strlen($tag) <= 255 && preg_match(self::WELL_FORMED_TAG, $tag) === 1
            ? $tag
            : null;
    }

    public static function openGraphLocale(mixed $value): ?string
    {
        $tag = self::normalize($value);
        if ($tag === null) {
            return null;
        }

        $parts = explode('-', $tag);
        $language = array_shift($parts);
        if (! is_string($language) || preg_match('/^[a-z]{2,3}$/i', $language) !== 1) {
            return null;
        }

        foreach ($parts as $part) {
            if (strlen($part) === 1) {
                break;
            }

            if (preg_match('/^(?:[a-z]{2}|[0-9]{3})$/i', $part) === 1) {
                return strtolower($language) . '_' . strtoupper($part);
            }
        }

        return null;
    }
}
