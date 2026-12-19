<?php

namespace App\Support;

class DigitNormalizer
{
    /**
     * @var array<string, string>|null
     */
    private static ?array $map = null;

    /**
     * Convert every Unicode decimal digit (\p{Nd}) to its ASCII equivalent.
     *
     * Persian (U+06F0-U+06F9), Arabic-Indic (U+0660-U+0669) and fullwidth
     * (U+FF10-U+FF19) are always mapped. When the `intl` extension is available,
     * every other \p{Nd} script is mapped too.
     */
    public static function normalize(string $value): string
    {
        if ($value === '' || ! preg_match('/\p{Nd}/u', $value)) {
            return $value;
        }

        return preg_replace_callback('/\p{Nd}/u', function (array $match): string {
            if (class_exists(\IntlChar::class)) {
                $digit = \IntlChar::digit($match[0]);

                if ($digit !== false) {
                    return (string) $digit;
                }
            }

            return self::map()[$match[0]] ?? $match[0];
        }, $value);
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function normalizeArray(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::normalizeArray($value);
            } elseif (is_string($value)) {
                $data[$key] = self::normalize($value);
            }
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    private static function map(): array
    {
        if (self::$map !== null) {
            return self::$map;
        }

        $map = [];

        foreach ([0x06F0, 0x0660, 0xFF10] as $base) {
            for ($i = 0; $i < 10; $i++) {
                $map[mb_chr($base + $i, 'UTF-8')] = (string) $i;
            }
        }

        return self::$map = $map;
    }
}
