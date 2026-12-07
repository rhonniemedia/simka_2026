<?php

namespace App\Services;

use App\Models\Data;
use App\Models\EducationHistory;

class StaffTitleService
{
    /**
     * Hitung ulang gelar depan/belakang pegawai lalu simpan ke staff_data.
     */
    public function sync(string $staffId): void
    {
        [$front, $back] = $this->build($staffId);

        Data::where('id', $staffId)->update([
            'front_title' => $front,
            'back_title'  => $back,
        ]);
    }

    /**
     * @return array{0: ?string, 1: ?string} [gelar depan, gelar belakang]
     */
    public function build(string $staffId): array
    {
        $min        = (int) config('degrees.min_level', 7);
        $superseded = (int) config('degrees.superseded_level', 7);

        // Hanya riwayat VERIFIED yang diperhitungkan.
        $rows = EducationHistory::with('level')
            ->where('staff_id', $staffId)
            ->where('verification_status', 'verified')
            ->get()
            ->filter(fn ($h) => $h->level !== null)
            ->map(fn ($h) => [
                'level' => (int) $h->level->level,
                'grad'  => (string) $h->graduation_date,
                'model' => $h,
            ]);

        // Jenjang tertinggi diukur dari semua riwayat verified (gelar terisi atau tidak).
        $top = $rows->max('level');

        if ($top === null || $top < $min) {
            return [null, null];   // D2 ke bawah: tidak ada gelar tampil
        }

        $eligible = $rows
            ->filter(function ($r) use ($min, $superseded, $top) {
                if ($r['level'] < $min) {
                    return false;
                }
                // D3 disembunyikan jika ada jenjang yang lebih tinggi
                if ($r['level'] === $superseded && $top > $superseded) {
                    return false;
                }
                return filled($r['model']->degree_abbreviation);
            })
            ->sortBy([['level', 'asc'], ['grad', 'asc']])
            ->values();

        $pick = fn (string $pos) => $eligible
            ->filter(fn ($r) => $r['model']->degree_position === $pos)
            ->map(fn ($r) => trim($r['model']->degree_abbreviation))
            ->unique()
            ->values();

        // Depan: tertinggi paling depan (Prof. Dr. Ir.). Belakang: berurutan (S.Kom., M.T.)
        $front = $pick('depan')->reverse()->implode(' ');
        $back  = $pick('belakang')->implode(', ');

        return [$front ?: null, $back ?: null];
    }
}
