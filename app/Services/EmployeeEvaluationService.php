<?php

namespace App\Services;

use App\Enums\EmploymentType;
use App\Enums\EvaluationKind;
use App\Enums\EvaluationOutcome;
use App\Enums\EvaluationStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\EmployeeEvaluations\EmployeeEvaluationResource;
use App\Models\Employee;
use App\Models\EmployeeEvaluation;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Evaluasi akhir masa percobaan dan akhir kontrak.
 * Sistem membuat evaluasi otomatis untuk atasan langsung beberapa hari sebelum tanggal berakhir,
 * atasan mengisi nilai dan rekomendasi (dari web atau HP), lalu Direksi memutuskan dan HRD menindaklanjuti
 * (kontrak baru di Kontrak Kerja, atau proses di Karyawan Keluar). Perpanjangan masa percobaan langsung mengubah tanggalnya.
 */
class EmployeeEvaluationService
{
    public const MAX_MONTHS = 24;

    public static function canManage(?User $user): bool
    {
        return $user?->isHrd() ?? false;
    }

    public static function canDecide(?User $user): bool
    {
        return $user?->hasRole(User::ROLE_DIRECTOR) ?? false;
    }

    public static function canFill(?User $user, EmployeeEvaluation $evaluation): bool
    {
        if ($user === null || $evaluation->status !== EvaluationStatus::AwaitingSupervisor) {
            return false;
        }

        if ($evaluation->evaluator_id === null) {
            return self::canManage($user);
        }

        return $user->employee?->id === $evaluation->evaluator_id;
    }

    /**
     * @return list<string>
     */
    public static function criteria(): array
    {
        $criteria = array_values(array_filter(array_map(fn ($item): string => trim((string) $item), (array) Setting::get('evaluation.criteria')), fn (string $item): bool => $item !== ''));

        return $criteria !== [] ? $criteria : (array) Setting::DEFAULTS['evaluation.criteria'];
    }

    /**
     * HRD dan Direksi melihat semua; atasan hanya evaluasi yang harus atau pernah ia isi.
     *
     * @param  Builder<EmployeeEvaluation>  $query
     * @return Builder<EmployeeEvaluation>
     */
    public static function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (self::canManage($user) || self::canDecide($user)) {
            return $query;
        }

        return $query->where('evaluator_id', $user?->employee?->id ?? 0);
    }

    public static function isEvaluator(?User $user): bool
    {
        return $user?->employee !== null && EmployeeEvaluation::query()->where('evaluator_id', $user->employee->id)->exists();
    }

    /**
     * Evaluasi yang masih harus diisi oleh user ini.
     *
     * @return Collection<int, EmployeeEvaluation>
     */
    public function openTasksFor(User $user): Collection
    {
        $query = EmployeeEvaluation::query()->where('status', EvaluationStatus::AwaitingSupervisor)->with(['employee.position', 'employee.department']);

        if ($user->employee === null) {
            return collect();
        }

        return $query->where('evaluator_id', $user->employee->id)->orderBy('due_date')->get();
    }

    /**
     * Dipanggil tiap pagi: buat evaluasi untuk masa percobaan / kontrak yang berakhir dalam evaluation.lead_days hari.
     */
    public function createDue(): int
    {
        $today = CarbonImmutable::today();
        $until = $today->addDays(max(1, (int) Setting::get('evaluation.lead_days')));
        $created = 0;

        $base = fn () => Employee::query()->where('is_active', true)->with('supervisor.user');

        $base()->whereDate('probation_end_date', '>=', $today)->whereDate('probation_end_date', '<=', $until)
            ->each(function (Employee $employee) use (&$created): void {
                $created += $this->openFor($employee, EvaluationKind::Probation, $employee->probation_end_date, null) !== null ? 1 : 0;
            });

        $base()->where('employment_type', EmploymentType::Contract)->whereDate('contract_end_date', '>=', $today)->whereDate('contract_end_date', '<=', $until)
            ->each(function (Employee $employee) use (&$created): void {
                $created += $this->openFor($employee, EvaluationKind::ContractEnd, $employee->contract_end_date, null) !== null ? 1 : 0;
            });

        return $created;
    }

    /**
     * HRD membuka evaluasi secara manual (misalnya tanggal belum tercatat di data karyawan).
     */
    public function open(Employee $employee, EvaluationKind $kind, CarbonImmutable $dueDate, User $actor): EmployeeEvaluation
    {
        $this->ensure(self::canManage($actor), 'Evaluasi dibuka oleh HRD.');
        $this->ensure($employee->is_active, 'Hanya karyawan aktif yang bisa dievaluasi.');
        $this->ensure(! $dueDate->isBefore(today()->subDays(60)), 'Tanggal berakhir paling lama 60 hari ke belakang.');

        $evaluation = $this->openFor($employee, $kind, $dueDate, $actor);
        $this->ensure($evaluation !== null, 'Evaluasi '.$kind->getLabel().' '.$employee->name.' untuk tanggal itu sudah ada.');

        return $evaluation;
    }

    public function reassign(EmployeeEvaluation $evaluation, Employee $evaluator, User $actor): void
    {
        $this->ensure(self::canManage($actor), 'Penilai diganti oleh HRD.');
        $this->ensure($evaluation->status === EvaluationStatus::AwaitingSupervisor, 'Penilai hanya bisa diganti sebelum evaluasi diisi.');
        $this->ensure(! $evaluator->is($evaluation->employee), 'Karyawan tidak bisa menilai dirinya sendiri.');

        $evaluation->update(['evaluator_id' => $evaluator->id]);
        activity()->performedOn($evaluation)->causedBy($actor)->log('Penilai evaluasi diganti ke '.$evaluator->name);
        $this->notifyEvaluator($evaluation->fresh(['employee', 'evaluator.user']));
    }

    /**
     * @param  array<int|string, int|string>  $scores  nilai 1-5, urut sesuai kriteria
     */
    public function submit(EmployeeEvaluation $evaluation, User $actor, array $scores, EvaluationOutcome|string $recommendation, ?int $months, ?string $strengths, ?string $improvements): EmployeeEvaluation
    {
        $this->ensure(self::canFill($actor, $evaluation), $evaluation->status === EvaluationStatus::AwaitingSupervisor ? 'Evaluasi ini diisi oleh atasan langsung karyawan.' : 'Evaluasi ini sudah dikirim.');

        $recommendation = $recommendation instanceof EvaluationOutcome ? $recommendation : EvaluationOutcome::from($recommendation);
        $criteria = (array) $evaluation->criteria;
        $values = array_values(array_map('intval', $scores));

        $this->ensure(count($values) === count($criteria), 'Beri nilai untuk semua kriteria.');
        $this->ensure(collect($values)->every(fn (int $value): bool => $value >= 1 && $value <= 5), 'Nilai harus 1 sampai 5.');
        $this->ensure(in_array($recommendation, $evaluation->kind->outcomes(), true), 'Rekomendasi tidak cocok untuk '.$evaluation->kind->getLabel().'.');
        $this->ensureMonths($recommendation, $months);
        $this->ensure($recommendation !== EvaluationOutcome::End || mb_strlen(trim((string) $improvements)) >= 10, 'Bila tidak dilanjutkan, tuliskan alasannya di catatan perbaikan (minimal 10 huruf).');

        $evaluation->update([
            'scores' => $values,
            'average' => round(array_sum($values) / count($values), 2),
            'strengths' => filled($strengths) ? trim($strengths) : null,
            'improvements' => filled($improvements) ? trim($improvements) : null,
            'recommendation' => $recommendation,
            'recommended_months' => $recommendation->needsMonths() ? $months : null,
            'submitted_at' => now(),
            'status' => EvaluationStatus::AwaitingDecision,
        ]);
        activity()->performedOn($evaluation)->causedBy($actor)->log('Evaluasi diisi atasan');

        $employee = $evaluation->employee;
        Notification::send(
            User::role([User::ROLE_DIRECTOR, User::ROLE_HRD])->where('is_active', true)->get()->reject(fn (User $user): bool => $user->is($actor) || $user->is($employee->user)),
            new ActivityNotice(
                'Evaluasi '.$employee->name.' menunggu keputusan',
                $evaluation->kind->getLabel().' '.$evaluation->due_date->translatedFormat('j F Y').' · rata-rata '.number_format((float) $evaluation->average, 1, ',', '.').' · rekomendasi: '.$this->outcomeText($recommendation, $evaluation->recommended_months),
                EmployeeEvaluationResource::getUrl('view', ['record' => $evaluation]),
                'heroicon-o-clipboard-document-check',
                'warning',
            ),
        );

        return $evaluation->fresh();
    }

    public function decide(EmployeeEvaluation $evaluation, User $actor, EvaluationOutcome|string $decision, ?int $months, ?string $note): EmployeeEvaluation
    {
        $decision = $decision instanceof EvaluationOutcome ? $decision : EvaluationOutcome::from($decision);

        $this->ensure(self::canDecide($actor), 'Keputusan evaluasi diambil oleh Direksi.');
        $this->ensure($evaluation->status === EvaluationStatus::AwaitingDecision, 'Evaluasi ini belum diisi atasan atau sudah diputuskan.');
        $this->ensure(! $evaluation->employee->user?->is($actor), 'Direksi tidak memutuskan evaluasi dirinya sendiri.');
        $this->ensure(in_array($decision, $evaluation->kind->outcomes(), true), 'Keputusan tidak cocok untuk '.$evaluation->kind->getLabel().'.');
        $this->ensureMonths($decision, $months);
        $this->ensure($decision === $evaluation->recommendation || mb_strlen(trim((string) $note)) >= 5, 'Keputusan berbeda dari rekomendasi atasan. Tuliskan alasannya.');

        DB::transaction(function () use ($evaluation, $actor, $decision, $months, $note): void {
            $evaluation->update([
                'decision' => $decision,
                'decision_months' => $decision->needsMonths() ? $months : null,
                'decision_note' => filled($note) ? trim($note) : null,
                'decided_by_user_id' => $actor->id,
                'decided_at' => now(),
                'status' => EvaluationStatus::Decided,
            ]);

            if ($decision === EvaluationOutcome::ExtendProbation) {
                $evaluation->employee->update(['probation_end_date' => $evaluation->due_date->addMonthsNoOverflow((int) $months)]);
            }

            activity()->performedOn($evaluation)->causedBy($actor)->log('Evaluasi diputuskan: '.$this->outcomeText($decision, $months));
        });

        $evaluation->load(['employee.user', 'evaluator.user']);
        $employee = $evaluation->employee;
        $url = EmployeeEvaluationResource::getUrl('view', ['record' => $evaluation]);
        $text = $this->outcomeText($decision, $evaluation->decision_months);

        Notification::send(
            User::role(User::ROLE_HRD)->where('is_active', true)->get()->reject(fn (User $user): bool => $user->is($employee->user)),
            new ActivityNotice('Keputusan evaluasi '.$employee->name.': '.$text, $this->followUp($decision), $url, 'heroicon-o-clipboard-document-check', $decision->getColor() === 'danger' ? 'danger' : 'success'),
        );

        $evaluator = $evaluation->evaluator?->user;
        if ($evaluator !== null && ! $evaluator->is($actor) && ! $evaluator->hasRole(User::ROLE_HRD)) {
            $evaluator->notify(new ActivityNotice('Keputusan evaluasi '.$employee->name.': '.$text, 'Terima kasih sudah mengisi evaluasi.', $url, 'heroicon-o-clipboard-document-check'));
        }

        return $evaluation->fresh();
    }

    public function cancel(EmployeeEvaluation $evaluation, User $actor, string $reason): void
    {
        $this->ensure(self::canManage($actor), 'Evaluasi dibatalkan oleh HRD.');
        $this->ensure(in_array($evaluation->status, [EvaluationStatus::AwaitingSupervisor, EvaluationStatus::AwaitingDecision], true), 'Evaluasi yang sudah diputuskan tidak bisa dibatalkan.');
        $this->ensure(mb_strlen(trim($reason)) >= 3, 'Tuliskan alasan pembatalan.');

        $evaluation->update(['status' => EvaluationStatus::Cancelled, 'decision_note' => trim($reason)]);
        activity()->performedOn($evaluation)->causedBy($actor)->log('Evaluasi dibatalkan');
    }

    public function outcomeText(EvaluationOutcome $outcome, ?int $months): string
    {
        return $outcome->getLabel().($outcome->needsMonths() && $months ? ' '.$months.' bulan' : '');
    }

    private function openFor(Employee $employee, EvaluationKind $kind, CarbonImmutable $dueDate, ?User $actor): ?EmployeeEvaluation
    {
        $exists = EmployeeEvaluation::query()->where('employee_id', $employee->id)->where('kind', $kind)
            ->where(fn (Builder $query) => $query->whereDate('due_date', $dueDate)->orWhereIn('status', [EvaluationStatus::AwaitingSupervisor, EvaluationStatus::AwaitingDecision]))
            ->exists();

        if ($exists) {
            return null;
        }

        $supervisor = $employee->supervisor?->is_active ? $employee->supervisor : null;

        $evaluation = EmployeeEvaluation::query()->create([
            'employee_id' => $employee->id,
            'kind' => $kind,
            'due_date' => $dueDate,
            'evaluator_id' => $supervisor?->id,
            'status' => EvaluationStatus::AwaitingSupervisor,
            'criteria' => self::criteria(),
            'created_by_user_id' => $actor?->id,
        ]);
        activity()->performedOn($evaluation)->causedBy($actor)->log('Evaluasi '.$kind->getLabel().' dibuat');

        $this->notifyEvaluator($evaluation->load(['employee', 'evaluator.user']));

        return $evaluation;
    }

    private function notifyEvaluator(EmployeeEvaluation $evaluation): void
    {
        $title = 'Isi evaluasi '.$evaluation->kind->getLabel().' '.$evaluation->employee->name;
        $body = 'Berakhir '.$evaluation->due_date->translatedFormat('j F Y').'. Beri nilai dan rekomendasi sebelum tanggal itu (web atau HP: Evaluasi Karyawan).';
        $notice = new ActivityNotice($title, $body, EmployeeEvaluationResource::getUrl('view', ['record' => $evaluation]), 'heroicon-o-clipboard-document-check', 'warning');

        $user = $evaluation->evaluator?->user;

        if ($user !== null && $user->is_active) {
            $user->notify($notice);

            return;
        }

        // Tanpa atasan yang punya akun: HRD yang mengisi atau menunjuk penilai lain.
        Notification::send(User::role(User::ROLE_HRD)->where('is_active', true)->get(), new ActivityNotice(
            $title, 'Karyawan ini belum punya atasan dengan akun aplikasi. Isi sendiri atau pilih penilai lewat tombol "Ganti penilai".',
            EmployeeEvaluationResource::getUrl('view', ['record' => $evaluation]), 'heroicon-o-clipboard-document-check', 'warning',
        ));
    }

    private function followUp(EvaluationOutcome $decision): string
    {
        return match ($decision) {
            EvaluationOutcome::Pass => 'Sampaikan hasilnya ke karyawan.',
            EvaluationOutcome::ExtendProbation => 'Tanggal akhir masa percobaan sudah diperbarui otomatis. Sampaikan ke karyawan.',
            EvaluationOutcome::RenewContract => 'Buat kontrak PKWT baru di menu Kontrak Kerja.',
            EvaluationOutcome::MakePermanent => 'Buat kontrak PKWTT (karyawan tetap) di menu Kontrak Kerja.',
            EvaluationOutcome::End => 'Proses berakhirnya hubungan kerja di menu Karyawan Keluar.',
        };
    }

    private function ensureMonths(EvaluationOutcome $outcome, ?int $months): void
    {
        $this->ensure(! $outcome->needsMonths() || ($months !== null && $months >= 1 && $months <= self::MAX_MONTHS), 'Isi lama perpanjangan 1 sampai '.self::MAX_MONTHS.' bulan.');
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
