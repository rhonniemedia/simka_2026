<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\EducationHistory;
use App\Support\DegreeFormatter;

class MigrateEducationHistory extends Command
{
    protected $signature = 'migrate:education-history';
    protected $description = 'Migrasi data riwayat pendidikan dari ptk_pendidikans (legacy) ke staff_education_histories (new)';

    public function handle()
    {
        $this->info('Memuat kamus pemetaan (Migration Mappings)...');

        // staff_id lama (ptk_id) -> UUID staff_data baru
        $staffMap = DB::connection('mysql_new')->table('migration_mappings')
            ->where('table_name', 'ptk_data')
            ->pluck('new_uuid', 'old_id')
            ->toArray();

        // education_level_id lama (pendidikan_id) -> UUID staff_education_levels baru
        $educationLevelMap = DB::connection('mysql_new')->table('migration_mappings')
            ->where('table_name', 'list_pendidikans')
            ->pluck('new_uuid', 'old_id')
            ->toArray();

        if (empty($staffMap)) {
            $this->error('Kamus pemetaan ptk_data masih kosong. Jalankan migrate:ptk-to-staff terlebih dahulu.');
            return;
        }

        if (empty($educationLevelMap)) {
            $this->error('Kamus pemetaan list_pendidikans masih kosong. Jalankan migrate:master-data terlebih dahulu.');
            return;
        }

        $totalData = DB::connection('mysql_legacy')->table('ptk_pendidikans')->count();

        if ($totalData === 0) {
            $this->warn('Tidak ada data di tabel ptk_pendidikans (legacy) yang perlu dimigrasi.');
            return;
        }

        $this->info("Menemukan {$totalData} data riwayat pendidikan. Memulai migrasi...");
        $bar = $this->output->createProgressBar($totalData);
        $bar->start();

        $barisBerhasil = 0;
        $barisDilewati = 0;
        $barisGagal = 0;

        DB::connection('mysql_legacy')->table('ptk_pendidikans')
            ->join('ptk_data', 'ptk_pendidikans.ptk_slug', '=', 'ptk_data.ptk_slug')
            ->select('ptk_pendidikans.*', 'ptk_data.id as legacy_ptk_id')
            ->orderBy('ptk_pendidikans.id')
            ->chunk(100, function ($riwayats) use (
                $bar,
                $staffMap,
                $educationLevelMap,
                &$barisBerhasil,
                &$barisDilewati,
                &$barisGagal
            ) {
                foreach ($riwayats as $riwayat) {

                    // 1. Ambil UUID baru menggunakan legacy_ptk_id hasil JOIN
                    $staffId = $staffMap[$riwayat->legacy_ptk_id] ?? null;

                    // 2. Kolom pendidikan_id sudah benar sesuai gambar
                    $educationLevelId = $educationLevelMap[$riwayat->pendidikan_id] ?? null;

                    if (!$staffId || !$educationLevelId) {
                        $barisDilewati++;
                        $bar->advance();
                        continue;
                    }

                    $sudahAda = DB::connection('mysql_new')->table('staff_education_histories')
                        ->where('staff_id', $staffId)
                        ->where('certificate_number', $riwayat->nomor_ijazah)
                        ->exists();

                    if ($sudahAda) {
                        $barisDilewati++;
                        $bar->advance();
                        continue;
                    }

                    DB::connection('mysql_new')->beginTransaction();
                    try {
                        // Parse gelar menjadi degree_name dan degree_abbreviation tanpa spasi & format titik konsisten
                        $degreeAbbreviation = DegreeFormatter::normalize($riwayat->title);
                        $degreeName = $riwayat->gelar ?? null;

                        // Tentukan posisi gelar dari kolom depan_belakang (Konversi angka ke enum)
                        $degreePosition = $this->mapDegreePosition($riwayat->depan_belakang);

                        EducationHistory::withoutEvents(fn () => EducationHistory::create([
                            'staff_id'              => $staffId,
                            'education_level_id'    => $educationLevelId,

                            // Mapping dari tabel legacy
                            'institution_name'      => $riwayat->sat_pendidikan,
                            'province'              => $riwayat->provinsi ?? null,
                            'major'                 => $riwayat->jurusan ?? null,
                            'graduation_date'       => $riwayat->tgl_lulus ?? null,
                            'certificate_number'    => $riwayat->nomor_ijazah,
                            'certificate_date'      => $riwayat->tgl_ijazah,
                            'degree_name'           => $degreeName,
                            'degree_abbreviation'   => $degreeAbbreviation,
                            'degree_position'       => $degreePosition,

                            // Pemetaan is_linear yang sudah diubah pastikan nilainya 0 atau 1
                            'is_linear'             => $this->mapIsLinear($riwayat->linier),

                            'verification_status'   => 'verified',
                        ]));

                        DB::connection('mysql_new')->commit();
                        $barisBerhasil++;
                    } catch (\Exception $e) {
                        DB::connection('mysql_new')->rollBack();
                        $barisGagal++;
                        $this->newLine();
                        $this->error("Gagal memigrasi riwayat pendidikan dengan nomor ijazah: {$riwayat->nomor_ijazah}");
                        $this->error("Error: " . $e->getMessage());
                    }

                    $bar->advance();
                }
            });

        $bar->finish();
        $this->newLine(2);
        $this->info("Migrasi selesai! Berhasil: {$barisBerhasil} | Dilewati: {$barisDilewati} | Gagal: {$barisGagal}");

        // Observer dilewati saat impor massal; hitung gelar semua pegawai sekali di sini.
        $this->call('staff:sync-titles');
    }

    /**
     * Mapping nilai kolom depan_belakang ke degree_position (Konversi ke Enum)
     * 1 -> depan, 2 -> belakang
     */
    private function mapDegreePosition($value): ?string
    {
        if (is_null($value) || trim((string) $value) === '') {
            return null;
        }

        $value = strtolower(trim((string) $value));

        // Mapping untuk 'depan'
        if (in_array($value, ['1', 'depan', 'd'])) {
            return 'depan';
        }

        // Mapping untuk 'belakang'
        if (in_array($value, ['2', 'belakang', 'b'])) {
            return 'belakang';
        }

        return null;
    }

    /**
     * Konversi nilai kolom 'linier' menjadi integer (0 atau 1)
     * "" / NULL / selain 1 -> 0
     * 1 / ya -> 1
     */
    private function mapIsLinear($value): int
    {
        // Jika NULL atau string kosong, pastikan kembalikan nilai 0
        if (is_null($value) || trim((string) $value) === '') {
            return 0;
        }

        $value = strtolower(trim((string) $value));

        // Jika nilainya 1, 'ya', 'linier', 'true', maka kembalikan 1, selain itu 0
        return in_array($value, ['ya', '1', 'linier', 'true', 'yes'], true) ? 1 : 0;
    }
}
