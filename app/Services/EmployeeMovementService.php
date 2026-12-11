<?php

namespace App\Services;

use App\Enums\MovementStatus;
use App\Enums\MovementType;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\EmployeeMovements\EmployeeMovementResource;
use App\Models\Employee;
use App\Models\EmployeeMovement;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Mutasi, promosi, demosi, dan rotasi: HRD mengusulkan, Direksi memutuskan, SK bernomor terbit,
 * dan data karyawan (jabatan, departemen, cabang, atasan) berubah otomatis pada tanggal berlaku.
 * Gaji tidak diubah di sini; penyesuaian gaji tetap dilakukan Direksi di menu Data Gaji.
 */
class EmployeeMovementService
{
    private const ROMAN_MONTHS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public static function canPropose(?User $user): bool
    {
        return $user?->isHrd() ?? false;
    }

    public static function canDecide(?User $user): bool
    {
        return $user?->hasRole(User::ROLE_DIRECTOR) ?? false;
    }

    /**
     * @param  array{employee_id: int|string, type: MovementType|string, effective_date: string, reason: string, to_branch_id?: int|string|null, to_department_id?: int|string|null, to_position_id?: int|string|null, to_supervisor_id?: int|string|null}  $data
     */
    public function propose(array $data, User $actor): EmployeeMovement
    {
        $this->ensure(self::canPropose($actor), 'Mutasi dan promosi diusulkan oleh HRD.');

        $employee = Employee::query()->findOrFail($data['employee_id']);
        $type = $data['type'] instanceof MovementType ? $data['type'] : MovementType::from($data['type']);
        $effective = CarbonImmutable::parse($data['effective_date']);
        $target = fn (string $key): ?int => filled($data[$key] ?? null) ? (int) $data[$key] : null;

        $changes = [
            'branch' => [$employee->branch_id, $target('to_branch_id')],
            'department' => [$employee->department_id, $target('to_department_id')],
            'position' => [$employee->position_id, $target('to_position_id')],
            'supervisor' => [$employee->supervisor_id, $target('to_supervisor_id')],
        ];
        $changed = array_filter($changes, fn (array $pair): bool => $pair[1] !== null && $pair[1] !== $pair[0]);

        $this->ensure($employee->is_active, 'Hanya karyawan aktif yang bisa dimutasi atau dipromosikan.');
        $this->ensure($changed !== [], 'Pilih minimal satu perubahan: jabatan, departemen, cabang, atau atasan.');
        $this->ensure(($changes['supervisor'][1] ?? null) !== $employee->id, 'Karyawan tidak bisa menjadi atasan dirinya sendiri.');
        $this->ensure(! in_array($type, [MovementType::Promotion, MovementType::Demotion], true) || isset($changed['position']), 'Promosi dan demosi harus mengubah jabatan.');
        $this->ensure(! $effective->isBefore(today()->subDays(30)), 'Tanggal berlaku paling lama 30 hari ke belakang.');
        $this->ensure(mb_strlen(trim($data['reason'])) >= 10, 'Tuliskan alasan atau dasar keputusan minimal 10 huruf.');
        $this->ensure(! EmployeeMovement::query()->where('employee_id', $employee->id)->whereIn('status', [MovementStatus::Pending, MovementStatus::Approved])->exists(),
            $employee->name.' masih punya usulan mutasi/promosi yang belum berlaku. Selesaikan atau batalkan dulu.');

        $movement = EmployeeMovement::query()->create([
            'employee_id' => $employee->id,
            'type' => $type,
            'effective_date' => $effective,
            'from_branch_id' => $employee->branch_id,
            'to_branch_id' => isset($changed['branch']) ? $changed['branch'][1] : null,
            'from_department_id' => $employee->department_id,
            'to_department_id' => isset($changed['department']) ? $changed['department'][1] : null,
            'from_position_id' => $employee->position_id,
            'to_position_id' => isset($changed['position']) ? $changed['position'][1] : null,
            'from_supervisor_id' => $employee->supervisor_id,
            'to_supervisor_id' => isset($changed['supervisor']) ? $changed['supervisor'][1] : null,
            'reason' => trim($data['reason']),
            'status' => MovementStatus::Pending,
            'requested_by_user_id' => $actor->id,
        ]);

        activity()->performedOn($movement)->causedBy($actor)->log('Usulan '.$type->getLabel().' dibuat');

        Notification::send(User::role(User::ROLE_DIRECTOR)->where('is_active', true)->get()->reject(fn (User $user): bool => $user->is($actor)), new ActivityNotice(
            'Usulan '.$type->getLabel().' '.$employee->name.' menunggu keputusan',
            implode(' · ', $movement->changes()).' · berlaku '.$effective->translatedFormat('j F Y'),
            EmployeeMovementResource::getUrl('view', ['record' => $movement]),
            'heroicon-o-arrows-right-left',
            'warning',
        ));

        return $movement;
    }

    public function approve(EmployeeMovement $movement, User $actor, ?string $note = null): EmployeeMovement
    {
        $this->ensure(self::canDecide($actor), 'Mutasi dan promosi diputuskan oleh Direksi.');
        $this->ensure($movement->status === MovementStatus::Pending, 'Usulan ini sudah diputuskan.');
        $this->ensure(! $movement->employee->user?->is($actor), 'Direksi tidak memutuskan mutasi/promosi dirinya sendiri.');

        DB::transaction(function () use ($movement, $actor, $note): void {
            $movement->update([
                'number' => $this->nextNumber($movement->type, CarbonImmutable::today()),
                'status' => MovementStatus::Approved,
                'decided_by_user_id' => $actor->id,
                'decided_at' => now(),
                'decision_note' => filled($note) ? trim($note) : null,
                'signer_employee_id' => $actor->employee?->id,
            ]);
            activity()->performedOn($movement)->causedBy($actor)->log($movement->type->getLabel().' disetujui');
        });

        $this->notifyRequester($movement, $movement->type->getLabel().' '.$movement->employee->name.' disetujui', 'SK '.$movement->number.' · berlaku '.$movement->effective_date->translatedFormat('j F Y'), 'success');

        if (! $movement->effective_date->isAfter(today())) {
            $this->apply($movement->fresh());
        }

        return $movement->fresh();
    }

    public function reject(EmployeeMovement $movement, User $actor, string $note): void
    {
        $this->ensure(self::canDecide($actor), 'Mutasi dan promosi diputuskan oleh Direksi.');
        $this->ensure($movement->status === MovementStatus::Pending, 'Usulan ini sudah diputuskan.');
        $this->ensure(mb_strlen(trim($note)) >= 3, 'Tuliskan alasan penolakan.');

        $movement->update(['status' => MovementStatus::Rejected, 'decided_by_user_id' => $actor->id, 'decided_at' => now(), 'decision_note' => trim($note)]);
        activity()->performedOn($movement)->causedBy($actor)->log($movement->type->getLabel().' ditolak');
        $this->notifyRequester($movement, $movement->type->getLabel().' '.$movement->employee->name.' ditolak', 'Alasan: '.trim($note), 'danger');
    }

    public function cancel(EmployeeMovement $movement, User $actor, string $reason): void
    {
        $this->ensure(self::canPropose($actor) || self::canDecide($actor), 'Usulan dibatalkan oleh HRD atau Direksi.');
        $this->ensure(in_array($movement->status, [MovementStatus::Pending, MovementStatus::Approved], true), 'Hanya usulan yang belum berlaku yang bisa dibatalkan.');
        $this->ensure(mb_strlen(trim($reason)) >= 3, 'Tuliskan alasan pembatalan.');

        $movement->update(['status' => MovementStatus::Cancelled, 'decision_note' => trim($reason)]);
        activity()->performedOn($movement)->causedBy($actor)->log($movement->type->getLabel().' dibatalkan');
    }

    /**
     * Ubah data karyawan sesuai SK. Dipanggil saat disetujui (bila tanggalnya sudah tiba) dan tiap malam lewat mutasi:berlakukan.
     */
    public function apply(EmployeeMovement $movement): void
    {
        if ($movement->status !== MovementStatus::Approved || $movement->effective_date->isAfter(today())) {
            return;
        }

        DB::transaction(function () use ($movement): void {
            $employee = $movement->employee;
            $employee->update(array_filter([
                'branch_id' => $movement->to_branch_id,
                'department_id' => $movement->to_department_id,
                'position_id' => $movement->to_position_id,
                'supervisor_id' => $movement->to_supervisor_id,
            ], fn (?int $value): bool => $value !== null));

            $movement->update(['status' => MovementStatus::Applied, 'applied_at' => now()]);
            activity()->performedOn($employee)->withProperties(['sk' => $movement->number, 'perubahan' => $movement->changes()])->log($movement->type->getLabel().' berlaku');
        });

        $movement->load(['employee.user', 'fromSupervisor.user', 'toSupervisor.user']);
        $body = implode(' · ', $movement->changes());
        $movement->employee->user?->notify(new ActivityNotice(
            $movement->type->getLabel().' Anda berlaku mulai '.$movement->effective_date->translatedFormat('j F Y'),
            $body.' · SK '.$movement->number.' bisa dilihat di Dokumen & Surat.',
            null,
            'heroicon-o-arrows-right-left',
            $movement->type->getColor() === 'danger' ? 'warning' : 'success',
        ));

        foreach ([$movement->fromSupervisor, $movement->toSupervisor] as $supervisor) {
            if ($supervisor?->user !== null && ! $supervisor->is($movement->employee)) {
                $supervisor->user->notify(new ActivityNotice(
                    $movement->type->getLabel().' '.$movement->employee->name.' berlaku',
                    $body,
                    null,
                    'heroicon-o-arrows-right-left',
                ));
            }
        }
    }

    public function applyDue(): int
    {
        $count = 0;

        EmployeeMovement::query()
            ->where('status', MovementStatus::Approved)
            ->whereDate('effective_date', '<=', today())
            ->orderBy('effective_date')
            ->each(function (EmployeeMovement $movement) use (&$count): void {
                $this->apply($movement);
                $count++;
            });

        return $count;
    }

    private function notifyRequester(EmployeeMovement $movement, string $title, string $body, string $status): void
    {
        $requester = $movement->requester;

        if ($requester !== null) {
            $requester->notify(new ActivityNotice($title, $body, EmployeeMovementResource::getUrl('view', ['record' => $movement]), 'heroicon-o-arrows-right-left', $status));
        }
    }

    private function nextNumber(MovementType $type, CarbonImmutable $date): string
    {
        $suffix = '/'.$type->code().'/HRD/';
        $count = EmployeeMovement::query()->where('type', $type)->whereNotNull('number')->whereYear('decided_at', $date->year)->lockForUpdate()->count();

        do {
            $count++;
            $number = str_pad((string) $count, 3, '0', STR_PAD_LEFT).$suffix.self::ROMAN_MONTHS[$date->month - 1].'/'.$date->year;
        } while (EmployeeMovement::query()->where('number', $number)->exists());

        return $number;
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
