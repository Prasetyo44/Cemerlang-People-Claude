<?php

namespace App\Services;

use App\Enums\HrLetterType;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\HrLetters\HrLetterResource;
use App\Models\Employee;
use App\Models\HrLetter;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Menerbitkan surat HR bernomor otomatis. Isi surat diambil dari data karyawan, jadi HRD cukup mengisi pelanggaran atau keperluannya.
 */
class HrLetterService
{
    private const ROMAN_MONTHS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /**
     * @param  array{type: HrLetterType|string, employee_id: int, issued_on: string, subject: string, details?: string|null, reference?: string|null, signer_employee_id?: int|null}  $data
     */
    public function issue(array $data, User $actor): HrLetter
    {
        $this->ensure($actor->isHrd(), 'Surat HR diterbitkan oleh HRD.');

        $type = $data['type'] instanceof HrLetterType ? $data['type'] : HrLetterType::from($data['type']);
        $employee = Employee::query()->withTrashed()->with(['position', 'department'])->findOrFail($data['employee_id']);
        $issuedOn = CarbonImmutable::parse($data['issued_on']);
        $subject = trim($data['subject']);
        $signer = filled($data['signer_employee_id'] ?? null) ? Employee::query()->findOrFail($data['signer_employee_id']) : $actor->employee;

        $this->ensure(mb_strlen($subject) >= 5, $type->isWarning() ? 'Tuliskan pelanggarannya.' : 'Tuliskan keperluan surat.');
        $this->ensure($signer === null || ! $signer->is($employee), 'Penanda tangan tidak boleh karyawan yang bersangkutan.');

        if ($type->isWarning()) {
            $this->ensure($employee->is_active, 'SP hanya untuk karyawan aktif.');
            $active = HrLetter::query()->activeWarnings()->where('employee_id', $employee->id)->get()
                ->sortByDesc(fn (HrLetter $letter): int => $letter->type->warningLevel())->first();
            $this->ensure(
                $active === null || $type->warningLevel() > $active->type->warningLevel(),
                $active === null ? '' : "{$employee->name} masih punya {$active->type->getLabel()} aktif sampai {$active->valid_until->translatedFormat('j F Y')}. Bila melanggar lagi, terbitkan SP tingkat berikutnya.",
            );
        }

        if ($type === HrLetterType::EmploymentCertificate) {
            $this->ensure($employee->is_active && $employee->resign_date === null, 'Surat keterangan kerja untuk karyawan aktif. Untuk yang sudah keluar gunakan paklaring.');
        }

        if ($type === HrLetterType::ExperienceLetter) {
            $this->ensure($employee->resign_date !== null, 'Paklaring untuk karyawan yang sudah keluar. Isi dulu tanggal keluar di data karyawan.');
        }

        $letter = DB::transaction(fn (): HrLetter => HrLetter::query()->create([
            'number' => $this->nextNumber($type, $issuedOn),
            'type' => $type,
            'employee_id' => $employee->id,
            'employee_position' => $employee->position?->name,
            'employee_department' => $employee->department?->name,
            'issued_on' => $issuedOn,
            'valid_until' => $type->isWarning() ? $issuedOn->addMonthsNoOverflow(HrLetter::WARNING_VALID_MONTHS)->subDay() : null,
            'subject' => $subject,
            'details' => filled($data['details'] ?? null) ? trim($data['details']) : null,
            'reference' => filled($data['reference'] ?? null) ? trim($data['reference']) : null,
            'signer_employee_id' => $signer?->id,
            'created_by_user_id' => $actor->id,
        ]));

        if ($type->isWarning() && $employee->user !== null) {
            $employee->user->notify(new ActivityNotice(
                "Anda menerima {$type->getLabel()}",
                "Nomor {$letter->number}, berlaku sampai {$letter->valid_until->translatedFormat('j F Y')}. Silakan temui HRD.",
                HrLetterResource::getUrl('index'),
                'heroicon-o-exclamation-triangle',
                'danger',
            ));
        }

        return $letter;
    }

    public function void(HrLetter $letter, User $actor, string $reason): HrLetter
    {
        $this->ensure($actor->isHrd(), 'Surat HR dibatalkan oleh HRD.');
        $this->ensure($letter->voided_at === null, 'Surat ini sudah dibatalkan.');
        $this->ensure(mb_strlen(trim($reason)) >= 5, 'Tuliskan alasan pembatalan.');

        $letter->update(['voided_at' => now(), 'void_reason' => trim($reason)]);

        return $letter;
    }

    /**
     * Tingkat SP yang disarankan berikutnya untuk karyawan ini (SP 1 bila tidak ada SP aktif).
     */
    public function suggestedWarning(Employee $employee): HrLetterType
    {
        $level = (int) HrLetter::query()->activeWarnings()->where('employee_id', $employee->id)->get()
            ->max(fn (HrLetter $letter): int => $letter->type->warningLevel());

        return match ($level) {
            0 => HrLetterType::Warning1,
            1 => HrLetterType::Warning2,
            default => HrLetterType::Warning3,
        };
    }

    private function nextNumber(HrLetterType $type, CarbonImmutable $issuedOn): string
    {
        $suffix = '/'.$type->code().'/HRD/';
        $count = HrLetter::query()->where('type', $type)->whereYear('issued_on', $issuedOn->year)->lockForUpdate()->count();

        do {
            $count++;
            $number = str_pad((string) $count, 3, '0', STR_PAD_LEFT).$suffix.self::ROMAN_MONTHS[$issuedOn->month - 1].'/'.$issuedOn->year;
        } while (HrLetter::query()->where('number', $number)->exists());

        return $number;
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
