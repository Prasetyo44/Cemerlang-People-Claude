<?php

namespace App\Contracts;

use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Models\ApprovalStep;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Sesuatu yang melewati alur approval berjenjang: pengajuan absen, lembur (SPL), atau reimbursement.
 *
 * @property string $code
 * @property RequestStatus $status
 */
interface Approvable
{
    /**
     * @return MorphMany<ApprovalStep, covariant \Illuminate\Database\Eloquent\Model>
     */
    public function approvalSteps(): MorphMany;

    public function approvalKind(): RequestKind;

    /**
     * Karyawan yang rantai atasannya menentukan penyetuju.
     */
    public function approvalRequester(): Employee;

    /**
     * Karyawan yang tidak boleh menyetujui, misalnya pemohon dan peserta lembur.
     *
     * @return list<int>
     */
    public function approvalExcludedEmployeeIds(): array;

    /**
     * Ringkasan satu baris untuk kotak persetujuan dan notifikasi.
     */
    public function approvalSummary(): string;

    /**
     * Halaman detail di panel web.
     */
    public function approvalUrl(): string;

    /**
     * @return class-string<ApprovalHandler>
     */
    public function approvalHandler(): string;
}
