<?php

namespace App\Support;

class DegreeFormatter
{
    /**
     * Merapikan singkatan gelar. Idempoten.
     *   "s. pd" -> "S.Pd."  (huruf besar/kecil dipertahankan sesuai input)
     *   "M.Si.." -> "M.Si."
     */
    public static function normalize(?string $abbr): ?string
    {
        $abbr = trim((string) $abbr, " \t\n\r\0\x0B,;");

        if ($abbr === '') {
            return null;
        }

        $abbr = preg_replace('/\s+/u', '', $abbr);
        $abbr = preg_replace('/\.+/u', '.', $abbr);

        return rtrim($abbr, '.') . '.';
    }

    /**
     * Saran posisi gelar (hanya default untuk form, bukan aturan baku).
     */
    public static function suggestPosition(?string $abbr): ?string
    {
        $abbr = self::normalize($abbr);

        if ($abbr === null) {
            return null;
        }

        return in_array($abbr, config('degrees.front', []), true)
            ? 'depan'
            : config('degrees.default_position', 'belakang');
    }
}
