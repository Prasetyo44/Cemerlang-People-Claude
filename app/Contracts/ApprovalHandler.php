<?php

namespace App\Contracts;

/**
 * Aturan khusus tiap jenis pengajuan yang dijalankan oleh alur approval.
 */
interface ApprovalHandler
{
    /**
     * Dipanggil sebelum penyetuju memutuskan. Lempar BusinessRuleException untuk menolak keputusan.
     */
    public function beforeDecision(Approvable $subject): void;

    /**
     * Dipanggil sekali saat semua tahap disetujui (atau tanpa tahap sama sekali).
     */
    public function approved(Approvable $subject): void;
}
