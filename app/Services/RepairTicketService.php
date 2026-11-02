<?php

namespace App\Services;

use App\Enums\PositionLevel;
use App\Enums\PurchaseStatus;
use App\Enums\RepairAssetCondition;
use App\Enums\RepairAssetType;
use App\Enums\RepairMethod;
use App\Enums\RepairPriority;
use App\Enums\RepairTicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\RepairTicket;
use App\Models\User;
use App\Notifications\RepairTicketNeedsAction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Alur e-tiket perbaikan, mengikuti aplikasi lama:
 * Kepala/Manager melapor → teknisi Maintenance memeriksa dan memutuskan penanganan serta PIC →
 * PIC mencatat perkembangan dan hasil uji fungsi → pemohon memverifikasi (terima atau kembalikan).
 * Setiap langkah tercatat di riwayat tiket.
 */
class RepairTicketService
{
    public const MAX_PHOTOS = 3;

    public const MAX_COST = 1_000_000_000_000;

    public function __construct(private AttachmentStorage $attachments) {}

    /**
     * Kepala ke atas (dan HRD/GA) yang masih aktif boleh membuat tiket untuk departemennya.
     */
    public static function canSubmit(User $user): bool
    {
        $employee = $user->employee;

        return $employee !== null && $employee->is_active
            && ($user->isHrd() || self::isTechnician($user) || $employee->positionLevel()->value >= PositionLevel::Kepala->value);
    }

    public static function isTechnician(User $user): bool
    {
        return $user->hasRole(User::ROLE_MAINTENANCE) && $user->employee?->is_active === true;
    }

    /**
     * Teknisi Maintenance dan Tim IT (super admin) boleh memeriksa dan menugaskan tiket.
     */
    public static function isHandler(User $user): bool
    {
        return self::isTechnician($user) || $user->hasRole(User::ROLE_SUPER_ADMIN);
    }

    /**
     * @return Builder<Employee>
     */
    public static function technicians(): Builder
    {
        return Employee::query()->where('is_active', true)
            ->whereHas('user', fn (Builder $query) => $query->where('is_active', true)->role(User::ROLE_MAINTENANCE));
    }

    /**
     * Teknisi Maintenance, HRD/GA, dan Tim IT boleh mencatat laporan atas nama karyawan lain (pemilik area yang nanti memeriksa hasilnya).
     */
    public static function canSubmitForOthers(User $user): bool
    {
        return self::isHandler($user) || $user->isHrd();
    }

    /**
     * Karyawan aktif yang bisa dipilih sebagai pemohon saat laporan dicatat atas nama orang lain.
     *
     * @return Builder<Employee>
     */
    public static function requesterOptions(): Builder
    {
        return Employee::query()->where('is_active', true)->whereHas('user', fn (Builder $query) => $query->where('is_active', true));
    }

    /**
     * @param  array{asset_type: RepairAssetType|string, asset_name: string, asset_code: string, location: string, incident_date: string, priority: RepairPriority|string, asset_condition: RepairAssetCondition|string, description: string, impact: string, contact: string, requester_employee_id?: int|string|null}  $data
     * @param  list<UploadedFile>  $photos
     */
    public function submit(array $data, array $photos, User $actor): RepairTicket
    {
        $this->ensure(self::canSubmit($actor), 'Tiket perbaikan dibuat oleh Kepala/Manager atau HRD dengan data karyawan aktif.');
        $this->validateReport($data, $photos);

        $employee = $this->requesterFor($data, $actor);

        return DB::transaction(function () use ($data, $photos, $actor, $employee): RepairTicket {
            $ticket = RepairTicket::query()->create([
                'code' => $this->nextCode(),
                'requester_employee_id' => $employee->id,
                'department_id' => $employee->department_id,
                ...$this->reportFields($data),
                'status' => RepairTicketStatus::New,
                'created_by_user_id' => $actor->id,
            ]);

            foreach ($photos as $photo) {
                $this->attachments->store($ticket, $photo, $actor);
            }

            $this->log($ticket, $actor, 'Diajukan', ($employee->id === $actor->employee?->id ? '' : "Atas nama {$employee->name} · ").$ticket->description);

            DB::afterCommit(fn () => Notification::send(
                $this->technicianUsers()->reject(fn (User $user): bool => $user->is($actor)),
                new RepairTicketNeedsAction($ticket, 'laporan kerusakan baru'),
            ));

            return $ticket;
        });
    }

    /**
     * Laporan masih bisa diubah atau dibatalkan oleh pemohon atau pembuatnya selama belum diperiksa Maintenance.
     */
    public function canEdit(RepairTicket $ticket, User $user): bool
    {
        return $ticket->status === RepairTicketStatus::New
            && ($user->employee?->id === $ticket->requester_employee_id
                || $user->id === $ticket->created_by_user_id
                || $user->hasRole(User::ROLE_SUPER_ADMIN));
    }

    /**
     * @param  array{asset_type: RepairAssetType|string, asset_name: string, asset_code: string, location: string, incident_date: string, priority: RepairPriority|string, asset_condition: RepairAssetCondition|string, description: string, impact: string, contact: string, requester_employee_id?: int|string|null}  $data
     * @param  list<UploadedFile>  $photos  Foto tambahan
     */
    public function update(RepairTicket $ticket, array $data, array $photos, User $actor): RepairTicket
    {
        $this->ensure($this->canEdit($ticket, $actor), 'Laporan hanya bisa diubah oleh pemohon/pembuatnya selama belum diperiksa Maintenance.');
        $this->ensure($ticket->attachments()->count() + count($photos) <= self::MAX_PHOTOS, 'Maksimal '.self::MAX_PHOTOS.' foto kerusakan per tiket.');
        $this->validateReport($data, $photos);

        $requester = filled($data['requester_employee_id'] ?? null) && self::canSubmitForOthers($actor)
            ? $this->requesterFor($data, $actor)
            : $ticket->requester;

        return DB::transaction(function () use ($ticket, $data, $photos, $actor, $requester): RepairTicket {
            $ticket->update([
                'requester_employee_id' => $requester->id,
                'department_id' => $requester->department_id,
                ...$this->reportFields($data),
            ]);

            foreach ($photos as $photo) {
                $this->attachments->store($ticket, $photo, $actor);
            }

            $this->log($ticket, $actor, 'Laporan diubah', $ticket->description.($photos === [] ? '' : ' · +'.count($photos).' foto'));

            return $ticket;
        });
    }

    public function canCancel(RepairTicket $ticket, User $user): bool
    {
        return $this->canEdit($ticket, $user);
    }

    public function cancel(RepairTicket $ticket, User $actor, string $note): void
    {
        $this->ensure($this->canCancel($ticket, $actor), 'Hanya tiket baru milik sendiri yang bisa dibatalkan.');
        $this->ensure(mb_strlen(trim($note)) >= 5, 'Isi alasan pembatalan minimal 5 karakter.');

        DB::transaction(function () use ($ticket, $actor, $note): void {
            $ticket->update(['status' => RepairTicketStatus::Cancelled, 'closed_at' => now()]);
            $this->log($ticket, $actor, 'Dibatalkan', trim($note));
        });
    }

    public function canAssess(RepairTicket $ticket, User $user): bool
    {
        return self::isHandler($user) && in_array($ticket->status, RepairTicketStatus::handling(), true);
    }

    /**
     * Keputusan teknis Maintenance. Bisa diulang (ganti metode, PIC, atau target) selama tiket masih ditangani.
     *
     * @param  array{method: RepairMethod|string, diagnosis: string, plan: string, pic_employee_id: int|string, target_date: string, estimated_cost?: int|string|null, vendor?: string|null, vendor_contact?: string|null, vendor_handover?: string|null}  $data
     */
    public function assess(RepairTicket $ticket, User $actor, array $data): void
    {
        $method = $data['method'] instanceof RepairMethod ? $data['method'] : RepairMethod::from($data['method']);

        $this->ensure($this->canAssess($ticket, $actor), 'Hanya teknisi Maintenance yang bisa menentukan penanganan tiket yang masih berjalan.');
        $this->ensure(mb_strlen(trim($data['diagnosis'])) >= 10 && mb_strlen(trim($data['plan'])) >= 10, 'Isi diagnosis dan rencana penanganan minimal 10 karakter.');
        $this->ensure(! CarbonImmutable::parse($data['target_date'])->isBefore(today()), 'Target penyelesaian tidak boleh tanggal yang sudah lewat.');

        $pic = self::technicians()->with('user')->find($data['pic_employee_id']);
        $this->ensure($pic !== null, 'PIC harus teknisi Maintenance yang aktif.');
        $this->ensure($pic->id !== $ticket->requester_employee_id, 'Pilih PIC selain pemohon agar verifikasi tetap independen. Jika laporan dicatat teknisi sendiri, ubah dulu pemohonnya ke pemilik area/atasannya.');

        $vendor = $method === RepairMethod::Vendor ? [
            'vendor' => trim((string) ($data['vendor'] ?? '')),
            'vendor_contact' => trim((string) ($data['vendor_contact'] ?? '')),
            'vendor_handover' => trim((string) ($data['vendor_handover'] ?? '')),
        ] : ['vendor' => null, 'vendor_contact' => null, 'vendor_handover' => null];

        if ($method === RepairMethod::Vendor) {
            $this->ensure(mb_strlen($vendor['vendor']) >= 3 && mb_strlen($vendor['vendor_contact']) >= 3 && mb_strlen($vendor['vendor_handover']) >= 5, 'Isi nama vendor, kontak, dan nomor/rencana serah terima.');
        }

        $estimatedCost = $this->amount($data['estimated_cost'] ?? 0);
        $previousPicId = $ticket->pic_employee_id;

        DB::transaction(function () use ($ticket, $actor, $data, $method, $pic, $vendor, $estimatedCost): void {
            $ticket->update([
                'method' => $method,
                'diagnosis' => trim($data['diagnosis']),
                'plan' => trim($data['plan']),
                'pic_employee_id' => $pic->id,
                'target_date' => $data['target_date'],
                'estimated_cost' => $estimatedCost,
                ...$vendor,
                'status' => $method->workingStatus(),
                'assessed_at' => now(),
            ]);

            $this->log($ticket, $actor, 'Keputusan: '.$method->getLabel(), implode(' · ', array_filter([
                $ticket->diagnosis,
                $ticket->plan,
                'PIC '.$pic->name,
                'Target '.$ticket->target_date->translatedFormat('j M Y'),
                'Estimasi '.self::rupiah($estimatedCost),
                $vendor['vendor'] ? 'Vendor '.$vendor['vendor'].' ('.$vendor['vendor_contact'].'), serah terima '.$vendor['vendor_handover'] : null,
            ])));
        });

        if ($previousPicId !== $pic->id && ! $pic->user->is($actor)) {
            $pic->user->notify(new RepairTicketNeedsAction($ticket, 'Anda ditunjuk sebagai PIC'));
        }
    }

    /**
     * PIC yang ditunjuk (atau Tim IT) mengerjakan tiket setelah ada keputusan penanganan.
     */
    public function canWork(RepairTicket $ticket, User $user): bool
    {
        return $ticket->method !== null
            && in_array($ticket->status, RepairTicketStatus::handling(), true)
            && ($user->employee?->id === $ticket->pic_employee_id || $user->hasRole(User::ROLE_SUPER_ADMIN));
    }

    /**
     * @param  list<UploadedFile>  $photos  Foto kondisi saat dikerjakan (boleh kosong)
     */
    public function addProgress(RepairTicket $ticket, User $actor, string $note, array $photos = []): void
    {
        $this->ensure($this->canWork($ticket, $actor), 'Hanya PIC yang ditunjuk yang bisa mencatat perkembangan.');
        $this->ensure(mb_strlen(trim($note)) >= 5, 'Isi catatan perkembangan minimal 5 karakter.');
        $this->ensure(count($photos) <= self::MAX_PHOTOS, 'Maksimal '.self::MAX_PHOTOS.' foto per catatan.');

        DB::transaction(function () use ($ticket, $actor, $note, $photos): void {
            foreach ($photos as $photo) {
                $this->attachments->store($ticket, $photo, $actor);
            }

            $this->log($ticket, $actor, 'Perkembangan pekerjaan', trim($note).($photos === [] ? '' : ' · '.count($photos).' foto'));
        });
    }

    /**
     * @param  array{work_done: string, test_result: string, actual_cost?: int|string|null}  $data
     * @param  list<UploadedFile>  $photos
     */
    public function complete(RepairTicket $ticket, User $actor, array $data, array $photos): void
    {
        $this->ensure($this->canWork($ticket, $actor), 'Hanya PIC yang ditunjuk yang bisa menyelesaikan pekerjaan.');
        $this->ensure(mb_strlen(trim($data['work_done'])) >= 10 && mb_strlen(trim($data['test_result'])) >= 10, 'Isi pekerjaan yang dilakukan dan hasil uji fungsi, masing-masing minimal 10 karakter.');
        $this->ensure(count($photos) <= self::MAX_PHOTOS, 'Maksimal '.self::MAX_PHOTOS.' foto hasil pekerjaan.');

        if ($ticket->method === RepairMethod::Procurement) {
            $purchase = $ticket->load('purchases')->activePurchase();
            $this->ensure(in_array($purchase?->status, [PurchaseStatus::Received, PurchaseStatus::Completed], true), 'Purchase untuk tiket ini harus disetujui dan barangnya sudah diterima sebelum pekerjaan diselesaikan.');
        }

        $actualCost = $this->amount($data['actual_cost'] ?? 0);

        DB::transaction(function () use ($ticket, $actor, $data, $photos, $actualCost): void {
            foreach ($photos as $photo) {
                $this->attachments->store($ticket, $photo, $actor);
            }

            $ticket->update([
                'work_done' => trim($data['work_done']),
                'test_result' => trim($data['test_result']),
                'actual_cost' => $actualCost,
                'completed_at' => now(),
                'completed_by_user_id' => $actor->id,
                'status' => RepairTicketStatus::AwaitingVerification,
            ]);

            $this->log($ticket, $actor, 'Pekerjaan selesai, menunggu verifikasi pemohon', $ticket->work_done.' · Uji fungsi: '.$ticket->test_result.' · Biaya '.self::rupiah($actualCost));
        });

        $requester = $ticket->requester->user;

        if ($requester !== null && ! $requester->is($actor)) {
            $requester->notify(new RepairTicketNeedsAction($ticket, 'perbaikan selesai, mohon verifikasi'));
        }
    }

    public function canVerify(RepairTicket $ticket, User $user): bool
    {
        return $ticket->status === RepairTicketStatus::AwaitingVerification
            && $user->employee?->id === $ticket->requester_employee_id
            && $user->id !== $ticket->completed_by_user_id;
    }

    /**
     * Pemohon menerima hasil (tiket selesai) atau mengembalikannya ke Maintenance untuk dikerjakan ulang.
     */
    public function verify(RepairTicket $ticket, User $actor, bool $accepted, string $note): void
    {
        $this->ensure($this->canVerify($ticket, $actor), 'Hanya pemohon yang bisa memverifikasi, dan pelaksana tidak boleh memverifikasi pekerjaannya sendiri.');
        $this->ensure(mb_strlen(trim($note)) >= 5, 'Isi catatan verifikasi minimal 5 karakter.');

        DB::transaction(function () use ($ticket, $actor, $accepted, $note): void {
            $ticket->update($accepted
                ? ['status' => RepairTicketStatus::Done, 'closed_at' => now()]
                : ['status' => $ticket->method->workingStatus(), 'completed_at' => null, 'completed_by_user_id' => null]);

            $this->log($ticket, $actor, $accepted ? 'Hasil diterima, tiket selesai' : 'Dikembalikan ke Maintenance', trim($note));
        });

        $pic = $ticket->pic?->user;

        if ($pic !== null && ! $pic->is($actor)) {
            $pic->notify(new RepairTicketNeedsAction($ticket, $accepted ? 'hasil diterima pemohon' : 'dikembalikan pemohon, mohon dicek lagi'));
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $photos
     */
    private function validateReport(array $data, array $photos): void
    {
        $this->ensure(mb_strlen(trim($data['asset_name'])) >= 3 && mb_strlen(trim($data['asset_code'])) >= 2 && mb_strlen(trim($data['location'])) >= 3, 'Lengkapi nama aset, kode aset/nomor polisi, dan lokasi.');
        $this->ensure(mb_strlen(trim($data['description'])) >= 10 && mb_strlen(trim($data['impact'])) >= 5, 'Jelaskan kerusakan (minimal 10 karakter) dan dampaknya pada pekerjaan.');
        $this->ensure(mb_strlen(trim($data['contact'])) >= 3, 'Isi kontak yang bisa dihubungi.');
        $this->ensure(! CarbonImmutable::parse($data['incident_date'])->isAfter(today()), 'Tanggal kejadian tidak boleh di masa depan.');
        $this->ensure(count($photos) <= self::MAX_PHOTOS, 'Maksimal '.self::MAX_PHOTOS.' foto kerusakan.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function reportFields(array $data): array
    {
        return [
            'asset_type' => $data['asset_type'],
            'asset_name' => trim($data['asset_name']),
            'asset_code' => trim($data['asset_code']),
            'location' => trim($data['location']),
            'incident_date' => $data['incident_date'],
            'priority' => $data['priority'],
            'asset_condition' => $data['asset_condition'],
            'description' => trim($data['description']),
            'impact' => trim($data['impact']),
            'contact' => trim($data['contact']),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function requesterFor(array $data, User $actor): Employee
    {
        if (blank($data['requester_employee_id'] ?? null) || (int) $data['requester_employee_id'] === $actor->employee?->id) {
            return $actor->employee;
        }

        $this->ensure(self::canSubmitForOthers($actor), 'Hanya teknisi Maintenance atau HRD/GA yang bisa mencatat laporan atas nama orang lain.');
        $requester = self::requesterOptions()->find($data['requester_employee_id']);
        $this->ensure($requester !== null, 'Pemohon harus karyawan aktif yang punya akun.');

        return $requester;
    }

    public static function rupiah(?int $amount): string
    {
        return 'Rp '.number_format($amount ?? 0, 0, ',', '.');
    }

    /**
     * @return Collection<int, User>
     */
    private function technicianUsers(): Collection
    {
        return self::technicians()->with('user')->get()->pluck('user');
    }

    private function amount(int|string|null $value): int
    {
        $amount = $value === null || $value === '' ? 0 : $value;
        $this->ensure(is_numeric($amount) && (int) $amount == $amount && (int) $amount >= 0 && (int) $amount <= self::MAX_COST, 'Biaya harus rupiah bulat, minimal 0.');

        return (int) $amount;
    }

    private function log(RepairTicket $ticket, User $actor, string $action, ?string $note): void
    {
        $ticket->events()->create([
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

    private function nextCode(): string
    {
        $prefix = 'TKT/'.now()->format('Ym').'/';
        $last = RepairTicket::query()->where('code', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('code')->value('code');
        $number = $last === null ? 1 : ((int) substr($last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
