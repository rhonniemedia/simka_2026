<?php

namespace App\Observers;

use App\Models\EducationHistory;
use App\Services\StaffTitleService;

class EducationHistoryObserver
{
    public function __construct(private StaffTitleService $titles) {}

    /**
     * Jalan hanya jika riwayat berstatus verified, atau baru saja
     * meninggalkan status verified (agar gelarnya dicabut dari profil).
     * Riwayat draft/rejected yang tidak pernah verified diabaikan.
     */
    public function saved(EducationHistory $history): void
    {
        if (! $this->isRelevant($history)) {
            return;
        }

        $this->titles->sync($history->staff_id);

        // Jika riwayat dipindah ke pegawai lain, hitung ulang pegawai lamanya juga.
        $oldStaff = $history->getOriginal('staff_id');
        if ($oldStaff && $oldStaff !== $history->staff_id) {
            $this->titles->sync($oldStaff);
        }
    }

    public function deleted(EducationHistory $history): void
    {
        if ($history->verification_status === 'verified') {
            $this->titles->sync($history->staff_id);
        }
    }

    private function isRelevant(EducationHistory $history): bool
    {
        return $history->verification_status === 'verified'
            || $history->getOriginal('verification_status') === 'verified';
    }
}
