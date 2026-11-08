<?php

namespace App\Services;

use App\Enums\CandidateStage;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Candidates\CandidateResource;
use App\Models\Candidate;
use App\Models\CandidateAssessment;
use App\Models\Employee;
use App\Models\JobVacancy;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Rekrutmen dari lamaran sampai diterima kerja: pelamar melamar sendiri di halaman karir (atau dicatat HRD),
 * lalu seleksi berkas, tes, wawancara, penawaran, dan diterima/ditolak. Setiap langkah tercatat di riwayat kandidat.
 */
class RecruitmentService
{
    public const MAX_FILES = 3;

    public const CAREER_SETTING_KEY = 'recruitment.career_page';

    public const WEB_SOURCE = 'Website karir';

    /**
     * Pendidikan terakhir yang bisa dipilih pelamar.
     *
     * @var array<string, string>
     */
    public const EDUCATION = [
        'sd' => 'SD', 'smp' => 'SMP', 'sma' => 'SMA', 'smk' => 'SMK', 'd3' => 'D3', 'd4' => 'D4', 's1' => 'S1', 's2' => 'S2',
    ];

    public function __construct(private AttachmentStorage $attachments) {}

    /**
     * @return array{is_open: bool, title: string, intro: string, success_message: string}
     */
    public static function careerSettings(): array
    {
        $defaults = Setting::DEFAULTS[self::CAREER_SETTING_KEY];
        $stored = (array) (Setting::get(self::CAREER_SETTING_KEY) ?? []);
        $text = fn (string $key): string => (string) (filled($stored[$key] ?? null) ? $stored[$key] : $defaults[$key]);

        return [
            'is_open' => (bool) ($stored['is_open'] ?? $defaults['is_open']),
            'title' => $text('title'),
            'intro' => (string) ($stored['intro'] ?? $defaults['intro']),
            'success_message' => $text('success_message'),
        ];
    }

    /**
     * @param  array{is_open?: bool, title?: string|null, intro?: string|null, success_message?: string|null}  $settings
     */
    public function saveCareerSettings(array $settings, User $actor): void
    {
        $this->ensure($actor->isHrd(), 'Halaman karir hanya diatur HRD.');

        Setting::put(self::CAREER_SETTING_KEY, [
            'is_open' => (bool) ($settings['is_open'] ?? true),
            'title' => mb_substr(trim((string) ($settings['title'] ?? '')), 0, 120),
            'intro' => mb_substr(trim((string) ($settings['intro'] ?? '')), 0, 1500),
            'success_message' => mb_substr(trim((string) ($settings['success_message'] ?? '')), 0, 500),
        ]);
    }

    /**
     * Aturan isian form lamaran di website.
     *
     * @return array<string, list<string>>
     */
    public static function applicationRules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'regex:/^[0-9+()\s-]{8,20}$/'],
            'birth_date' => ['required', 'date', 'before:-15 years', 'after:-70 years'],
            'last_education' => ['required', 'in:'.implode(',', array_keys(self::EDUCATION))],
            'school_major' => ['nullable', 'string', 'max:150'],
            'address' => ['required', 'string', 'min:10', 'max:500'],
            'experience' => ['nullable', 'string', 'max:3000'],
            'cv' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
            'other_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
            'consent' => ['accepted'],
        ];
    }

    /**
     * Lamaran dari halaman karir, tanpa login. HRD (dan Tim IT) langsung diberi tahu.
     *
     * @param  array<string, mixed>  $data
     */
    public function applyFromWeb(JobVacancy $vacancy, array $data, UploadedFile $cv, ?UploadedFile $otherFile, ?string $ip): Candidate
    {
        $this->ensure(self::careerSettings()['is_open'] && $vacancy->isAcceptingApplications(), 'Lowongan ini sudah ditutup. Silakan lihat lowongan lain.');

        $phoneDigits = preg_replace('/\D/', '', (string) $data['phone']);
        $alreadyApplied = $vacancy->candidates()
            ->whereNotIn('stage', [CandidateStage::Hired, CandidateStage::Rejected])
            ->get(['phone', 'email'])
            ->contains(fn (Candidate $candidate): bool => preg_replace('/\D/', '', (string) $candidate->phone) === $phoneDigits
                || mb_strtolower((string) $candidate->email) === mb_strtolower(trim((string) $data['email'])));
        $this->ensure(! $alreadyApplied, 'Anda sudah melamar lowongan ini dan lamaran masih kami proses. Tidak perlu mengirim ulang.');

        $candidate = DB::transaction(function () use ($vacancy, $data, $cv, $otherFile, $ip): Candidate {
            $candidate = Candidate::query()->create([
                'name' => trim((string) $data['name']),
                'email' => mb_strtolower(trim((string) $data['email'])),
                'phone' => trim((string) $data['phone']),
                'birth_date' => $data['birth_date'],
                'last_education' => $data['last_education'],
                'school_major' => filled($data['school_major'] ?? null) ? trim((string) $data['school_major']) : null,
                'address' => trim((string) $data['address']),
                'experience' => filled($data['experience'] ?? null) ? trim((string) $data['experience']) : null,
                'position_applied' => $vacancy->title,
                'department_id' => $vacancy->department_id,
                'job_vacancy_id' => $vacancy->id,
                'source' => self::WEB_SOURCE,
                'applied_on' => today()->toDateString(),
                'stage' => CandidateStage::Applied,
                'submitted_ip' => $ip,
            ]);

            $fileName = str_replace(['/', '\\'], '-', $candidate->name);
            $this->attachments->store($candidate, $cv, null, 'CV '.$fileName);

            if ($otherFile !== null) {
                $this->attachments->store($candidate, $otherFile, null, 'Berkas lain '.$fileName);
            }

            $this->log($candidate, null, 'Melamar lewat website', $vacancy->title);

            return $candidate;
        });

        Notification::send(
            User::role([User::ROLE_HRD, User::ROLE_SUPER_ADMIN])->where('is_active', true)->get(),
            new ActivityNotice(
                "Lamaran baru: {$candidate->name}",
                "Melamar {$vacancy->title} lewat halaman karir.",
                CandidateResource::getUrl('view', ['record' => $candidate]),
                'heroicon-o-user-plus',
            ),
        );

        return $candidate;
    }

    /**
     * @param  array{name: string, email?: string|null, phone?: string|null, position_applied?: string|null, department_id?: int|string|null, job_vacancy_id?: int|string|null, source?: string|null, applied_on: string, notes?: string|null, birth_date?: string|null, last_education?: string|null, school_major?: string|null, address?: string|null, experience?: string|null}  $data
     * @param  list<UploadedFile>  $files
     */
    public function register(array $data, array $files, User $actor): Candidate
    {
        $this->ensure($actor->isHrd(), 'Data kandidat hanya dikelola HRD.');
        $this->ensure(count($files) <= self::MAX_FILES, 'Maksimal '.self::MAX_FILES.' berkas lamaran.');
        $this->ensure(! CarbonImmutable::parse($data['applied_on'])->isAfter(today()), 'Tanggal lamaran tidak boleh di masa depan.');

        $vacancy = filled($data['job_vacancy_id'] ?? null) ? JobVacancy::query()->find($data['job_vacancy_id']) : null;

        if ($vacancy !== null) {
            $data['position_applied'] = filled($data['position_applied'] ?? null) ? $data['position_applied'] : $vacancy->title;
            $data['department_id'] = filled($data['department_id'] ?? null) ? $data['department_id'] : $vacancy->department_id;
        }

        $this->ensure(filled($data['position_applied'] ?? null), 'Isi posisi yang dilamar atau pilih lowongannya.');

        return DB::transaction(function () use ($data, $files, $actor): Candidate {
            $candidate = Candidate::query()->create([
                ...collect($data)->only([
                    'name', 'email', 'phone', 'position_applied', 'department_id', 'job_vacancy_id', 'source', 'applied_on', 'notes',
                    'birth_date', 'last_education', 'school_major', 'address', 'experience',
                ])->all(),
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
     * Pindah tahap. Tes dan wawancara wajib diberi jadwal dan penguji; jadwalnya tersimpan untuk diisi hasilnya nanti.
     *
     * @param  array{stage: CandidateStage|string, note?: string|null, scheduled_at?: string|null, assessor?: string|null, title?: string|null, interview_at?: string|null, interviewer?: string|null, planned_join_date?: string|null, rejection_reason?: string|null}  $data
     */
    public function move(Candidate $candidate, User $actor, array $data): void
    {
        $stage = $data['stage'] instanceof CandidateStage ? $data['stage'] : CandidateStage::from($data['stage']);
        $this->ensure($this->canMove($candidate, $actor), 'Kandidat yang sudah diterima atau ditolak tidak bisa dipindah lagi.');
        $this->ensure($stage !== $candidate->stage, 'Pilih tahap yang berbeda dari tahap sekarang.');

        $changes = ['stage' => $stage];
        $detail = trim((string) ($data['note'] ?? ''));
        $schedule = null;

        if ($stage->needsSchedule()) {
            $schedule = $this->scheduleData($stage, $data);
            $detail = trim($this->scheduleSummary($schedule).'. '.$detail);

            if ($stage === CandidateStage::Interview) {
                $changes += ['interview_at' => $schedule['scheduled_at'], 'interviewer' => $schedule['assessor']];
            }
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

        DB::transaction(function () use ($candidate, $actor, $stage, $changes, $detail, $schedule): void {
            $candidate->update($changes);

            if ($schedule !== null) {
                $candidate->assessments()->create($schedule);
                $candidate->unsetRelation('assessments');
            }

            $this->log($candidate, $actor, 'Pindah ke '.$stage->getLabel(), $detail ?: null);
        });
    }

    /**
     * Jadwal tambahan di tahap yang sama, misalnya wawancara kedua dengan Direksi atau tes praktik setelah psikotes.
     *
     * @param  array{scheduled_at?: string|null, assessor?: string|null, title?: string|null}  $data
     */
    public function addSchedule(Candidate $candidate, User $actor, array $data): CandidateAssessment
    {
        $this->ensure($this->canMove($candidate, $actor), 'Kandidat yang sudah diterima atau ditolak tidak bisa dijadwalkan lagi.');
        $this->ensure($candidate->stage->needsSchedule(), 'Jadwal tambahan hanya untuk kandidat di tahap Tes atau Wawancara.');

        $schedule = $this->scheduleData($candidate->stage, $data);

        return DB::transaction(function () use ($candidate, $actor, $schedule): CandidateAssessment {
            if ($candidate->stage === CandidateStage::Interview) {
                $candidate->update(['interview_at' => $schedule['scheduled_at'], 'interviewer' => $schedule['assessor']]);
            }

            $assessment = $candidate->assessments()->create($schedule);
            $candidate->unsetRelation('assessments');
            $this->log($candidate, $actor, 'Jadwal ditambah', $this->scheduleSummary($schedule));

            return $assessment;
        });
    }

    /**
     * Hasil tes/wawancara: nilai 0–100 (opsional untuk wawancara), hasil, dan catatan penguji.
     * Bila hasil tidak dipilih, nilai di atas batas lulus (Pengaturan Umum) dianggap lulus.
     *
     * @param  array{score?: int|string|null, result?: string|null, notes?: string|null}  $data
     */
    public function recordResult(CandidateAssessment $assessment, User $actor, array $data): void
    {
        $this->ensure($actor->isHrd(), 'Hasil tes dan wawancara hanya diisi HRD.');
        $this->ensure(! $assessment->candidate->stage->isClosed(), 'Kandidat yang sudah diterima atau ditolak tidak bisa diubah hasilnya.');

        $score = filled($data['score'] ?? null) ? (int) $data['score'] : null;
        $this->ensure($score === null || ($score >= 0 && $score <= 100), 'Nilai harus antara 0 dan 100.');

        $result = filled($data['result'] ?? null) ? (string) $data['result'] : null;

        if ($result === null && $score !== null) {
            $result = $score >= (int) Setting::get('recruitment.pass_score') ? 'lulus' : 'tidak_lulus';
        }

        $this->ensure($result !== null && array_key_exists($result, CandidateAssessment::RESULTS), 'Pilih hasilnya atau isi nilainya.');

        DB::transaction(function () use ($assessment, $actor, $data, $score, $result): void {
            $assessment->update([
                'score' => $score,
                'result' => $result,
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
                'recorded_by_user_id' => $actor->id,
                'recorded_at' => now(),
            ]);
            $assessment->candidate->unsetRelation('assessments');

            $this->log(
                $assessment->candidate,
                $actor,
                "Hasil {$assessment->title}: ".CandidateAssessment::RESULTS[$result],
                trim(($score !== null ? "Nilai {$score}. " : '').($assessment->notes ?? '')) ?: null,
            );
        });
    }

    public function linkEmployee(Candidate $candidate, Employee $employee, User $actor): void
    {
        $this->ensure($candidate->stage === CandidateStage::Hired && $candidate->employee_id === null, 'Hanya kandidat diterima yang belum punya data karyawan.');

        $candidate->update(['employee_id' => $employee->id]);
        $this->log($candidate, $actor, 'Data karyawan dibuat', "{$employee->nik} · {$employee->name}");
    }

    /**
     * Tautan WhatsApp ke pelamar dengan pesan sesuai tahapnya. HRD masih bisa mengubah pesan sebelum dikirim.
     */
    public function whatsappUrl(Candidate $candidate): ?string
    {
        $number = $candidate->whatsappNumber();

        if ($number === null) {
            return null;
        }

        $company = (string) Setting::get('company.name');
        $greeting = "Halo {$candidate->name}, kami dari HRD {$company} terkait lamaran Anda untuk posisi {$candidate->position_applied}.";
        $schedule = $candidate->pendingAssessment();
        $when = $schedule?->scheduled_at->translatedFormat('l, j F Y \p\u\k\u\l H.i');

        $message = match ($candidate->stage) {
            CandidateStage::Applied, CandidateStage::Screening => "{$greeting} Lamaran Anda sudah kami terima dan sedang kami periksa. Kami akan menghubungi Anda untuk tahap berikutnya.",
            CandidateStage::Test => $schedule !== null
                ? "{$greeting} Anda kami undang mengikuti {$schedule->title} pada {$when} WIB. Mohon balas pesan ini untuk konfirmasi kehadiran."
                : "{$greeting} Anda lolos ke tahap tes. Jadwal akan kami kirimkan segera.",
            CandidateStage::Interview => $schedule !== null
                ? "{$greeting} Anda kami undang {$schedule->title} pada {$when} WIB".($schedule->assessor ? " bersama {$schedule->assessor}" : '').'. Mohon balas pesan ini untuk konfirmasi kehadiran.'
                : "{$greeting} Anda lolos ke tahap wawancara. Jadwal akan kami kirimkan segera.",
            CandidateStage::Offering => "{$greeting} Selamat, kami ingin menyampaikan penawaran kerja untuk Anda. Mohon kabari kapan Anda bisa kami hubungi untuk membahasnya.",
            CandidateStage::Hired => "{$greeting} Selamat bergabung! Anda mulai bekerja ".($candidate->planned_join_date?->translatedFormat('l, j F Y') ?? 'pada tanggal yang akan kami kabarkan').'. Kontrak kerja akan kami kirim untuk ditandatangani.',
            CandidateStage::Rejected => "{$greeting} Terima kasih atas waktu dan minat Anda. Mohon maaf, saat ini kami belum dapat melanjutkan proses lamaran Anda. Semoga sukses selalu.",
        };

        return 'https://wa.me/'.$number.'?text='.rawurlencode($message);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, title: string, scheduled_at: string, assessor: string}
     */
    private function scheduleData(CandidateStage $stage, array $data): array
    {
        $scheduledAt = $data['scheduled_at'] ?? $data['interview_at'] ?? null;
        $assessor = trim((string) ($data['assessor'] ?? $data['interviewer'] ?? ''));
        $this->ensure(! empty($scheduledAt) && mb_strlen($assessor) >= 3, 'Isi jadwal dan penguji/pewawancara.');

        $isTest = $stage === CandidateStage::Test;
        $title = trim((string) ($data['title'] ?? ''));

        return [
            'type' => $isTest ? CandidateAssessment::TYPE_TEST : CandidateAssessment::TYPE_INTERVIEW,
            'title' => mb_substr($title !== '' ? $title : ($isTest ? 'Tes' : 'Wawancara'), 0, 120),
            'scheduled_at' => CarbonImmutable::parse($scheduledAt)->toDateTimeString(),
            'assessor' => $assessor,
        ];
    }

    /**
     * @param  array{title: string, scheduled_at: string, assessor: string}  $schedule
     */
    private function scheduleSummary(array $schedule): string
    {
        return $schedule['title'].' '.CarbonImmutable::parse($schedule['scheduled_at'])->translatedFormat('j M Y H:i').' dengan '.$schedule['assessor'];
    }

    private function log(Candidate $candidate, ?User $actor, string $action, ?string $note): void
    {
        $candidate->events()->create([
            'user_id' => $actor?->id,
            'actor_name' => $actor === null ? 'Pelamar (website)' : ($actor->employee?->name ?? $actor->name),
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
