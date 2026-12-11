<?php

namespace App\Modules\Language\Support;

use Illuminate\Support\Str;
use Normalizer;

/**
 * Text helpers for the Master Translation Register. Stored values keep their
 * original Unicode (NFC); search uses an accent- and case-folded copy (MTR-03).
 */
final class TermText
{
    /** Trim and NFC-normalise a value without altering punctuation or accents. */
    public static function clean(?string $value): string
    {
        $value = trim((string) $value);
        if ($value !== '' && class_exists(Normalizer::class)) {
            $value = Normalizer::normalize($value, Normalizer::FORM_C) ?: $value;
        }

        return $value;
    }

    /** Accent- and case-insensitive search key: "Fórum  Parlamentar" → "forum parlamentar". */
    public static function fold(?string $value): string
    {
        $ascii = Str::ascii(mb_strtolower(self::clean($value), 'UTF-8'));

        return trim((string) preg_replace('/\s+/', ' ', $ascii));
    }

    /**
     * Neutralise spreadsheet formula injection in CSV output (IMP-05): a cell
     * starting with = + - @ tab or carriage return is prefixed with a quote.
     */
    public static function csvCell(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }
}
