<?php

namespace App\Console\Commands;

use App\Models\Data;
use App\Services\StaffTitleService;
use Illuminate\Console\Command;

class SyncStaffTitles extends Command
{
    protected $signature = 'staff:sync-titles {--staff= : ID pegawai tertentu (opsional)}';

    protected $description = 'Menyinkronkan ulang gelar depan dan belakang pegawai dari riwayat pendidikan yang sudah verified.';

    public function handle(StaffTitleService $titles): int
    {
        $query = Data::query()->select('id');

        if ($id = $this->option('staff')) {
            $query->whereKey($id);
        }

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->warn('Tidak ada data pegawai ditemukan.');
            return self::SUCCESS;
        }

        $this->info("Menyinkronkan gelar {$total} pegawai...");
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $query->chunkById(200, function ($staffs) use ($titles, $bar) {
            foreach ($staffs as $staff) {
                $titles->sync($staff->id);
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);
        $this->info('Selesai.');

        return self::SUCCESS;
    }
}
