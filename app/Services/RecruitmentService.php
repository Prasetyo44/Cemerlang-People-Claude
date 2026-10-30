<?php

namespace App\Services;

use App\Enums\CandidateStage;
use App\Exceptions\BusinessRuleException;
use App\Models\Candidate;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Pencatatan kandidat oleh HRD: tahap lamaran sampai diterima atau ditolak, dengan riwayat tiap perpindahan.
 * Kandidat yang diterima bisa langsung dibuatkan data karyawan.
 */
class RecruitmentService
{
    public const MAX_FILES = 3;

    public function __construct(private AttachmentStorage $attachments) {}

    /**
     * @param  array{name: string, email?: string|null, phone?: string|null, position_applied: string, department_id?: int|string|null, source?: string|null, applied_on: string, notes?: string|null}  $data
     * @param  list<UploadedFile>  $files
     */
    public function register(array $data, array $files, User $actor): Candidate
    {
        $this->ensure($actor->isHrd(), 'Data kandidat hanya dikelola HRD.');
        $this->ensure(count($files) <= self::MAX_FILES, 'Maksimal '.self::MAX_FILES.' berkas lamaran.');
        $this->ensure(! CarbonImmutable::parse($data['applied_on'])->isAfter(today()), 'Tanggal lamaran tidak boleh di masa depan.');

        return DB::transaction(function () use ($data, $files, $actor): Candidate {
            $candidate = Candidate::query()->create([
                ...collect($data)->only(['name', 'email', 'phone', 'position_applied', 'department_id', 'source', 'applied_on', 'notes'])->all(),
                'stage' => CandidateStage::Applied,
                'created_by_user_id' => $actor->id,
            ]);

            foreach ($files as $file) {
                $this->attachments->store($candidate, $file, $actor);
            }

            $this->log($candidate, $actor, 'Lamaran dicatat', $candidate->position_applied);

            return $candidate;
        });
    }

    public function canMove(Candidate $candidate, User $user): bool
    {
        return $user->isHrd() && ! $candidate->stage->isClosed();
    }

    /**
     * @param  array{stage: CandidateStage|string, note?: string|null, interview_at?: string|null, interviewer?: string|null, planned_join_date?: string|null, rejection_reason?: string|null}  $data
     */
    public function move(Candidate $candidate, User $actor, array $data): void
    {
        $stage = $data['stage'] instanceof CandidateStage ? $data['stage'] : CandidateStage::from($data['stage']);
        $this->ensure($this->canMove($candidate, $actor), 'Kandidat yang sudah diterima atau ditolak tidak bisa dipindah lagi.');
        $this->ensure($stage !== $candidate->stage, 'Pilih tahap yang berbeda dari tahap sekarang.');

        $changes = ['stage' => $stage];
        $detail = trim((string) ($data['note'] ?? ''));

        if ($stage === CandidateStage::Interview) {
            $this->ensure(! empty($data['interview_at']) && mb_strlen(trim((string) ($data['interviewer'] ?? ''))) >= 3, 'Isi jadwal dan pewawancara.');
            $changes += ['interview_at' => $data['interview_at'], 'interviewer' => trim($data['interviewer'])];
            $detail = trim('Interview '.CarbonImmutable::parse($data['interview_at'])->translatedFormat('j M Y H:i').' dengan '.$changes['interviewer'].'. '.$detail);
        }

        if ($stage === CandidateStage::Hired) {
            $this->ensure(! empty($data['planned_join_date']), 'Isi rencana tanggal mulai bekerja.');
            $changes['planned_join_date'] = $data['planned_join_date'];
            $detail = trim('Mulai bekerja '.CarbonImmutable::parse($data['planned_join_date'])->translatedFormat('j M Y').'. '.$detail);
        }

        if ($stage === CandidateStage::Rejected) {
            $reason = trim((string) ($data['rejection_reason'] ?? ''));
            $this->ensure(mb_strlen($reason) >= 3, 'Isi alasan penolakan.');
            $changes['rejection_reason'] = $reason;
            $detail = trim($reason.'. '.$detail);
        }

        DB::transaction(function () use ($candidate, $actor, $stage, $changes, $detail): void {
            $candidate->update($changes);
            $this->log($candidate, $actor, 'Pindah ke '.$stage->getLabel(), $detail ?: null);
        });
    }

    public function linkEmployee(Candidate $candidate, Employee $employee, User $actor): void
    {
        $this->ensure($candidate->stage === CandidateStage::Hired && $candidate->employee_id === null, 'Hanya kandidat diterima yang belum punya data karyawan.');

        $candidate->update(['employee_id' => $employee->id]);
        $this->log($candidate, $actor, 'Data karyawan dibuat', "{$employee->nik} · {$employee->name}");
    }

    private function log(Candidate $candidate, User $actor, string $action, ?string $note): void
    {
        $candidate->events()->create([
            'user_id' => $actor->id,
            'actor_name' => $actor->employee?->name ?? $actor->name,
            'action' => $action,
            'note' => $note,
        ]);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
