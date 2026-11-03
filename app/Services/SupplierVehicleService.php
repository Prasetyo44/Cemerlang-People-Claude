<?php

namespace App\Services;

use App\Enums\GateVehicleType;
use App\Exceptions\BusinessRuleException;
use App\Models\SupplierVehicleCheck;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pengecekan kendaraan supplier di pos security: catat saat datang (jam masuk, kendaraan, sopir, PT supplier, barang),
 * lalu catat saat keluar. Foto surat jalan atau barang boleh dilampirkan.
 */
class SupplierVehicleService
{
    public const MAX_PHOTOS = 3;

    public function __construct(private AttachmentStorage $attachments) {}

    /**
     * Jenis kendaraan supplier yang bisa dipilih.
     *
     * @return list<GateVehicleType>
     */
    public static function vehicleTypes(): array
    {
        return [GateVehicleType::Car, GateVehicleType::Motorcycle, GateVehicleType::Truck];
    }

    /**
     * Nama PT supplier yang pernah datang, untuk saran isian.
     *
     * @return Collection<int, string>
     */
    public function knownSuppliers(): Collection
    {
        return SupplierVehicleCheck::query()->distinct()->orderBy('supplier_name')->limit(300)->pluck('supplier_name');
    }

    /**
     * @param  array{vehicle_plate: string, vehicle_type: GateVehicleType|string, driver_name: string, supplier_name: string, goods: string, delivery_note_number?: string|null, note?: string|null}  $data
     * @param  list<UploadedFile>  $photos
     */
    public function arrive(array $data, array $photos, User $actor): SupplierVehicleCheck
    {
        $this->ensure(GatePassService::canRecord($actor), 'Hanya security atau HRD/GA yang mencatat kendaraan supplier.');

        $type = $data['vehicle_type'] instanceof GateVehicleType ? $data['vehicle_type'] : GateVehicleType::tryFrom((string) $data['vehicle_type']);
        $text = fn (string $key): string => trim((string) ($data[$key] ?? ''));
        $plate = mb_strtoupper(preg_replace('/\s+/', ' ', $text('vehicle_plate')));

        $this->ensure(in_array($type, self::vehicleTypes(), true), 'Pilih jenis kendaraan.');
        $this->ensure(mb_strlen($plate) >= 3, 'Isi nomor polisi kendaraan.');
        $this->ensure(mb_strlen($text('driver_name')) >= 3, 'Isi nama pengendara / sopir.');
        $this->ensure(mb_strlen($text('supplier_name')) >= 3, 'Isi nama PT supplier.');
        $this->ensure(mb_strlen($text('goods')) >= 3, 'Isi nama barang yang dikirim.');
        $this->ensure(count($photos) <= self::MAX_PHOTOS, 'Maksimal '.self::MAX_PHOTOS.' foto.');
        $this->ensure(
            ! SupplierVehicleCheck::query()->inside()->where('vehicle_plate', $plate)->exists(),
            "Kendaraan {$plate} masih tercatat di dalam. Catat keluarnya dulu.",
        );

        return DB::transaction(function () use ($photos, $actor, $type, $plate, $text): SupplierVehicleCheck {
            $check = SupplierVehicleCheck::query()->create([
                'code' => $this->nextCode(),
                'vehicle_plate' => $plate,
                'vehicle_type' => $type,
                'driver_name' => $text('driver_name'),
                'supplier_name' => $text('supplier_name'),
                'goods' => $text('goods'),
                'delivery_note_number' => $text('delivery_note_number') === '' ? null : $text('delivery_note_number'),
                'arrived_at' => now(),
                'arrived_by_user_id' => $actor->id,
                'arrival_note' => $text('note') === '' ? null : $text('note'),
            ]);

            foreach (array_values($photos) as $index => $photo) {
                $this->attachments->store($check, $photo, $actor, 'Kedatangan '.($index + 1));
            }

            return $check;
        });
    }

    public function depart(SupplierVehicleCheck $check, User $actor, ?string $note): SupplierVehicleCheck
    {
        $this->ensure(GatePassService::canRecord($actor), 'Hanya security atau HRD/GA yang mencatat kendaraan supplier.');
        $this->ensure($check->isInside(), 'Kendaraan ini sudah dicatat keluar.');

        $check->update([
            'left_at' => now(),
            'left_by_user_id' => $actor->id,
            'departure_note' => filled($note) ? trim((string) $note) : null,
        ]);

        return $check;
    }

    private function nextCode(): string
    {
        $prefix = 'SUP/'.now()->format('Ymd').'/';
        $last = SupplierVehicleCheck::query()->where('code', 'like', $prefix.'%')->orderByDesc('code')->value('code');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 3, '0', STR_PAD_LEFT);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
