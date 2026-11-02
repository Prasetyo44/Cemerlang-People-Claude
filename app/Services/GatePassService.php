<?php

namespace App\Services;

use App\Enums\GatePassKind;
use App\Enums\GateVehicleType;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\GatePasses\GatePassResource;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\GatePass;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Pemeriksaan keluar-masuk di pos security. Security mencatat siapa yang keluar, kendaraan, surat jalan, barang bawaan,
 * dan foto bagian dalam kendaraan; saat kembali dicatat lagi dengan foto. Karyawan yang keluar tanpa izin/dinas luar
 * yang disetujui tetap dicatat, tetapi HRD dan atasannya langsung diberi tahu.
 */
class GatePassService
{
    /**
     * Foto yang bisa dilampirkan. Kunci dipakai di formulir web dan aplikasi HP.
     *
     * @var array<string, string>
     */
    public const PHOTO_SLOTS = [
        'cabin' => 'Dalam kendaraan',
        'delivery_note' => 'Surat jalan',
        'goods' => 'Barang bawaan',
        'person' => 'Orang / pengemudi',
    ];

    public function __construct(private AttachmentStorage $attachments) {}

    /**
     * Petugas security aktif, HRD/GA, dan Tim IT boleh mencatat.
     */
    public static function canRecord(?User $user): bool
    {
        if ($user === null || ! $user->is_active) {
            return false;
        }

        return $user->isHrd() || ($user->isSecurityGuard() && $user->securityGuard?->is_active === true);
    }

    /**
     * Izin keluar dan dinas luar yang sudah disetujui untuk hari ini, agar security bisa mencocokkan orang yang keluar.
     *
     * @return Collection<int, EmployeeRequest>
     */
    public function permitsOn(CarbonImmutable $date): Collection
    {
        return EmployeeRequest::query()
            ->with(['employee.department'])
            ->whereIn('kind', [RequestKind::Permission, RequestKind::FieldDuty])
            ->where('status', RequestStatus::Approved)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->orderBy('start_date')
            ->get();
    }

    /**
     * @param  array{kind: GatePassKind|string, employee_id?: int|string|null, person_name?: string|null, vehicle_type: GateVehicleType|string, is_company_vehicle?: bool|string|null, vehicle_plate?: string|null, driver_name?: string|null, delivery_note_number?: string|null, destination: string, purpose: string, goods?: string|null, note?: string|null}  $data
     * @param  array<string, UploadedFile|null>  $photos  Foto per jenis (lihat PHOTO_SLOTS)
     */
    public function checkOut(array $data, array $photos, User $actor): GatePass
    {
        $this->ensure(self::canRecord($actor), 'Hanya security atau HRD/GA yang mencatat keluar-masuk.');

        $kind = $data['kind'] instanceof GatePassKind ? $data['kind'] : GatePassKind::from($data['kind']);
        $vehicle = $data['vehicle_type'] instanceof GateVehicleType ? $data['vehicle_type'] : GateVehicleType::from($data['vehicle_type']);
        $employee = filled($data['employee_id'] ?? null) ? Employee::query()->with(['user', 'supervisor.user'])->find($data['employee_id']) : null;
        $photos = array_filter($photos);
        $text = fn (string $key): ?string => filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;

        $this->ensure($kind->requestKind() === null || $employee !== null, 'Pilih karyawan yang '.mb_strtolower($kind->getLabel()).'.');
        $this->ensure($employee !== null || mb_strlen((string) $text('person_name')) >= 3, 'Tuliskan nama orang yang keluar.');
        $this->ensure($employee === null || $employee->is_active, 'Karyawan ini sudah tidak aktif.');
        $this->ensure(
            $employee === null || ! GatePass::query()->outside()->where('employee_id', $employee->id)->exists(),
            $employee === null ? '' : "{$employee->name} masih tercatat di luar. Catat kembalinya dulu.",
        );
        $this->ensure(mb_strlen((string) $text('destination')) >= 3 && mb_strlen((string) $text('purpose')) >= 5, 'Isi tujuan dan keperluan keluar.');
        $this->ensure($vehicle === GateVehicleType::None || mb_strlen((string) $text('vehicle_plate')) >= 3, 'Isi nomor polisi kendaraan.');
        $this->ensure(! $vehicle->needsCabinPhoto() || isset($photos['cabin']), 'Foto bagian dalam kendaraan (kabin/bak) wajib untuk mobil dan truk.');

        if ($kind === GatePassKind::Delivery) {
            $this->ensure($vehicle !== GateVehicleType::None, 'Pengiriman barang harus memakai kendaraan.');
            $this->ensure(filled($text('delivery_note_number')) && isset($photos['delivery_note']), 'Pengiriman barang wajib mencatat nomor surat jalan dan memotret surat jalannya.');
            $this->ensure(filled($text('driver_name')), 'Isi nama sopir.');
        }

        $permit = $employee !== null && $kind->requestKind() !== null
            ? EmployeeRequest::query()
                ->where('employee_id', $employee->id)
                ->where('kind', $kind->requestKind())
                ->where('status', RequestStatus::Approved)
                ->whereDate('start_date', '<=', today())
                ->whereDate('end_date', '>=', today())
                ->latest('id')
                ->first()
            : null;
        $withoutPermit = $kind->requestKind() !== null && $permit === null;

        $pass = DB::transaction(function () use ($kind, $vehicle, $employee, $permit, $withoutPermit, $data, $text, $photos, $actor): GatePass {
            $pass = GatePass::query()->create([
                'code' => $this->nextCode(),
                'kind' => $kind,
                'employee_id' => $employee?->id,
                'person_name' => $employee?->name ?? $text('person_name'),
                'employee_request_id' => $permit?->id,
                'without_permit' => $withoutPermit,
                'vehicle_type' => $vehicle,
                'is_company_vehicle' => $vehicle !== GateVehicleType::None && filter_var($data['is_company_vehicle'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'vehicle_plate' => $vehicle === GateVehicleType::None ? null : mb_strtoupper((string) $text('vehicle_plate')),
                'driver_name' => $text('driver_name'),
                'delivery_note_number' => $text('delivery_note_number'),
                'destination' => $text('destination'),
                'purpose' => $text('purpose'),
                'goods' => $text('goods'),
                'out_at' => now(),
                'out_by_user_id' => $actor->id,
                'out_note' => $text('note'),
            ]);

            $this->storePhotos($pass, $photos, 'Keluar', $actor);

            return $pass;
        });

        if ($withoutPermit) {
            $this->notifyWithoutPermit($pass, $employee);
        }

        return $pass;
    }

    /**
     * @param  array<string, UploadedFile|null>  $photos
     */
    public function checkIn(GatePass $pass, User $actor, ?string $note, array $photos): GatePass
    {
        $this->ensure(self::canRecord($actor), 'Hanya security atau HRD/GA yang mencatat keluar-masuk.');
        $this->ensure($pass->isOutside(), 'Kembalinya sudah dicatat.');

        $photos = array_filter($photos);
        $this->ensure(! $pass->vehicle_type->needsCabinPhoto() || isset($photos['cabin']), 'Foto bagian dalam kendaraan saat kembali wajib untuk mobil dan truk.');

        DB::transaction(function () use ($pass, $actor, $note, $photos): void {
            $pass->update([
                'in_at' => now(),
                'in_by_user_id' => $actor->id,
                'in_note' => filled($note) ? trim($note) : null,
            ]);

            $this->storePhotos($pass, $photos, 'Kembali', $actor);
        });

        return $pass;
    }

    /**
     * @param  array<string, UploadedFile>  $photos
     */
    private function storePhotos(GatePass $pass, array $photos, string $moment, User $actor): void
    {
        foreach ($photos as $slot => $photo) {
            if (array_key_exists($slot, self::PHOTO_SLOTS)) {
                $this->attachments->store($pass, $photo, $actor, $moment.' - '.self::PHOTO_SLOTS[$slot]);
            }
        }
    }

    private function notifyWithoutPermit(GatePass $pass, ?Employee $employee): void
    {
        $recipients = User::role(User::ROLE_HRD)->where('is_active', true)->get();
        $supervisor = $employee?->supervisor?->user;

        if ($supervisor !== null && $supervisor->is_active) {
            $recipients->push($supervisor);
        }

        Notification::send($recipients->unique('id'), new ActivityNotice(
            "{$pass->person_name} keluar tanpa {$pass->kind->getLabel()} yang disetujui",
            "Dicatat security pukul {$pass->out_at->format('H:i')}. Tujuan: {$pass->destination}. Keperluan: {$pass->purpose}",
            GatePassResource::getUrl('index'),
            'heroicon-o-shield-exclamation',
            'danger',
        ));
    }

    private function nextCode(): string
    {
        $prefix = 'GTP/'.now()->format('Ym').'/';
        $last = GatePass::query()->where('code', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('code')->value('code');
        $number = $last === null ? 1 : ((int) substr($last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
