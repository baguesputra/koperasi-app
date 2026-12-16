<?php

namespace App\Exports;

class ExcelSanitizer
{
    /**
     * Amankan sel dinamis untuk ekspor array umum tanpa mengubah nilai numerik/boolean.
     */
    public static function sel(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return self::teks($value, preserveEmpty: true);
    }

    /**
     * Cegah Excel formula injection pada teks bebas dengan menjaga angka bertanda yang valid.
     */
    public static function teks(?string $teks, bool $preserveEmpty = false): string
    {
        if ($teks === null || $teks === '') {
            return $preserveEmpty ? '' : '-';
        }

        if ($teks === '-' || $teks === '—') {
            return $teks;
        }

        if (preg_match('/^[+-]?\d+(?:\.\d+)?$/', trim($teks)) === 1) {
            return $teks;
        }

        $trimmed = ltrim($teks, " \t\r\n");

        if (
            strpbrk($teks[0], "=+-@\t\r") !== false
            || ($trimmed !== '' && strpbrk($trimmed[0], '=+-@') !== false)
        ) {
            return "'".$teks;
        }

        return $teks;
    }
}
