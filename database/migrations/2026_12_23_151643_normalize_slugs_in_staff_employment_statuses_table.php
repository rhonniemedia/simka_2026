<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Peta perubahan slug: 'slug_lama' => 'slug_baru'
     */
    private const SLUG_MAP = [
        'pegawai-pemerintah-dengan-perjanjian-kerja-paruh-waktu' => 'pppk-pw',
        'pegawai-negeri-sipil-diperkerjakan' => 'pns-dpk',
    ];

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::SLUG_MAP as $oldSlug => $newSlug) {
                $oldExists = DB::table('staff_employment_statuses')
                    ->where('slug', $oldSlug)
                    ->exists();

                $newExists = DB::table('staff_employment_statuses')
                    ->where('slug', $newSlug)
                    ->exists();

                // Hanya update jika slug lama ada dan slug baru belum dipakai
                if ($oldExists && ! $newExists) {
                    DB::table('staff_employment_statuses')
                        ->where('slug', $oldSlug)
                        ->update([
                            'slug'       => $newSlug,
                            'updated_at' => now(),
                        ]);
                }
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            foreach (self::SLUG_MAP as $oldSlug => $newSlug) {
                $newExists = DB::table('staff_employment_statuses')
                    ->where('slug', $newSlug)
                    ->exists();

                $oldExists = DB::table('staff_employment_statuses')
                    ->where('slug', $oldSlug)
                    ->exists();

                if ($newExists && ! $oldExists) {
                    DB::table('staff_employment_statuses')
                        ->where('slug', $newSlug)
                        ->update([
                            'slug'       => $oldSlug,
                            'updated_at' => now(),
                        ]);
                }
            }
        });
    }
};
