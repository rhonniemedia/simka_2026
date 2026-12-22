<?php

namespace App\Support;

class NameFormatter
{
    /**
     * Merapikan penulisan nama orang.
     *
     * Contoh:
     *   "  bUdI;;   sAnToSo "  -> "Budi Santoso"
     *   "M .Abdul Aziz"        -> "M. Abdul Aziz"
     *   "M ABDUL AZIZ"         -> "M. Abdul Aziz"
     *   "dewi o'brien-smith"   -> "Dewi O'Brien-Smith"
     *   "nurlaili jum'ati"     -> "Nurlaili Jum'ati"
     *   "Izhardi SW"           -> "Izhardi SW"
     *   "Heristianov Pratama. S" tetap
     *
     * Aturan:
     * - Simbol dan angka dibuang, spasi dirapikan.
     * - Kapital di awal kata dan setelah tanda hubung.
     * - Setelah apostrof hanya kapital jika sebelumnya 0 atau 1 huruf (O'Brien).
     * - Kata 2-3 huruf kapital (SW, HZ) dipertahankan jika input
     *   tidak kapital semua.
     * - Huruf tunggal diberi titik, kecuali di akhir nama.
     *
     * Fungsi ini idempoten: dipanggil berulang hasilnya tetap sama.
     */
    public static function normalize(?string $input): string
    {
        $s = $input ?? '';

        if (class_exists(\Normalizer::class)) {
            $s = \Normalizer::normalize($s, \Normalizer::FORM_C) ?: $s;
        }

        $s = preg_replace('/[^\p{L}\s.\'’-]/u', ' ', $s);   // buang angka & simbol: ; , ! @ dll
        $s = preg_replace('/\s+\./u', '.', $s);              // "M .Abdul" -> "M.Abdul"
        $s = preg_replace('/\.(?=\p{L})/u', '. ', $s);       // "M.Abdul"  -> "M. Abdul"
        $s = trim(preg_replace('/\s+/u', ' ', $s));          // spasi ganda -> satu spasi

        // Singkatan hanya dipertahankan jika input tidak kapital semua
        $adaHurufKecil = preg_match('/\p{Ll}/u', $s) === 1;
        $kata = explode(' ', $s);
        $terakhir = count($kata) - 1;

        foreach ($kata as $i => $k) {
            if ($adaHurufKecil && preg_match('/^\p{Lu}{2,3}\.?$/u', $k)) {
                continue;
            }

            // Kapital: awal kata, setelah "-", dan setelah apostrof pada pola O'Brien
            $k = preg_replace_callback(
                '/(?<![^-])\p{L}|(?<=^[\'’]|-[\'’]|^\p{L}[\'’]|-\p{L}[\'’])\p{L}/u',
                fn($m) => mb_strtoupper($m[0], 'UTF-8'),
                mb_strtolower($k, 'UTF-8')
            );

            // Huruf tunggal -> inisial, kecuali di akhir nama
            if ($i < $terakhir && preg_match('/^\p{L}$/u', $k)) {
                $k .= '.';
            }

            $kata[$i] = $k;
        }

        return implode(' ', $kata);
    }
}
