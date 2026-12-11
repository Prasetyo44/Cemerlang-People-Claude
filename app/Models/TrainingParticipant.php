<?php

namespace App\Models;

use App\Enums\TrainingAttendance;
use Database\Factories\TrainingParticipantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu karyawan di satu pelatihan: hadir atau tidak, lulus atau tidak, nilai, dan sertifikat (disimpan sebagai dokumen karyawan).
 */
#[Fillable(['training_id', 'employee_id', 'attendance', 'passed', 'score', 'notes', 'employee_document_id'])]
class TrainingParticipant extends Model
{
    /** @use HasFactory<TrainingParticipantFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'attendance' => TrainingAttendance::class,
            'passed' => 'boolean',
            'score' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Training, $this>
     */
    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<EmployeeDocument, $this>
     */
    public function certificate(): BelongsTo
    {
        return $this->belongsTo(EmployeeDocument::class, 'employee_document_id');
    }

    public function resultLabel(): string
    {
        return match (true) {
            $this->attendance !== TrainingAttendance::Attended => $this->attendance->getLabel(),
            $this->passed === true => 'Lulus',
            $this->passed === false => 'Tidak lulus',
            default => 'Hadir',
        };
    }
}
