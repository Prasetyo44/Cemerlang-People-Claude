<?php

namespace App\Services;

use App\Enums\GuestVisitSource;
use App\Enums\GuestVisitStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\GuestVisits\GuestVisitResource;
use App\Models\GuestVisit;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

/**
 * Kunjungan customer ke perusahaan. Customer mengisi form website tanpa login, data langsung masuk dan HRD + Tim IT
 * diberi tahu. Hanya HRD dan Tim IT yang bisa melihat, mengubah data, dan mengatur isi form.
 */
class GuestVisitService
{
    public const SETTING_KEY = 'guest_visit_form';

    /**
     * Customer boleh memilih tanggal kunjungan sampai sekian hari ke depan.
     */
    public const MAX_DAYS_AHEAD = 90;

    public static function canManage(?User $user): bool
    {
        return $user !== null && $user->is_active && $user->isHrd();
    }

    /**
     * @return array{is_open: bool, title: string, intro: string, success_message: string, ask_email: bool, ask_vehicle: bool}
     */
    public static function formSettings(): array
    {
        $defaults = Setting::DEFAULTS[self::SETTING_KEY];
        $stored = (array) (Setting::get(self::SETTING_KEY) ?? []);

        return [
            'is_open' => (bool) ($stored['is_open'] ?? $defaults['is_open']),
            'title' => (string) (($stored['title'] ?? '') !== '' ? $stored['title'] : $defaults['title']),
            'intro' => (string) ($stored['intro'] ?? $defaults['intro']),
            'success_message' => (string) (($stored['success_message'] ?? '') !== '' ? $stored['success_message'] : $defaults['success_message']),
            'ask_email' => (bool) ($stored['ask_email'] ?? $defaults['ask_email']),
            'ask_vehicle' => (bool) ($stored['ask_vehicle'] ?? $defaults['ask_vehicle']),
        ];
    }

    /**
     * @param  array{is_open?: bool, title?: string|null, intro?: string|null, success_message?: string|null, ask_email?: bool, ask_vehicle?: bool}  $settings
     */
    public function saveFormSettings(array $settings, User $actor): void
    {
        $this->ensure(self::canManage($actor), 'Hanya HRD atau Tim IT yang mengatur form kunjungan.');

        Setting::put(self::SETTING_KEY, [
            'is_open' => (bool) ($settings['is_open'] ?? true),
            'title' => mb_substr(trim((string) ($settings['title'] ?? '')), 0, 120),
            'intro' => mb_substr(trim((string) ($settings['intro'] ?? '')), 0, 1000),
            'success_message' => mb_substr(trim((string) ($settings['success_message'] ?? '')), 0, 500),
            'ask_email' => (bool) ($settings['ask_email'] ?? true),
            'ask_vehicle' => (bool) ($settings['ask_vehicle'] ?? true),
        ]);
    }

    /**
     * Aturan isian form website (juga dipakai saat HRD mencatat manual).
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'visitor_name' => ['required', 'string', 'min:3', 'max:120'],
            'company_name' => ['required', 'string', 'min:2', 'max:150'],
            'phone' => ['required', 'string', 'regex:/^[0-9+()\s-]{8,20}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'visitor_count' => ['required', 'integer', 'min:1', 'max:50'],
            'host_name' => ['required', 'string', 'min:2', 'max:150'],
            'visit_date' => ['required', 'date'],
            'visit_time' => ['required', 'date_format:H:i'],
            'purpose' => ['required', 'string', 'min:5', 'max:2000'],
            'vehicle_plate' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * Data dari form website publik. Tanggal kunjungan tidak boleh lampau atau terlalu jauh.
     *
     * @param  array<string, mixed>  $data
     */
    public function submitFromWeb(array $data, ?string $ip): GuestVisit
    {
        $settings = self::formSettings();
        $this->ensure($settings['is_open'], 'Form kunjungan sedang ditutup. Silakan hubungi perusahaan langsung.');

        $plannedAt = $this->plannedAt($data);
        $this->ensure(! $plannedAt->isBefore(now()->subHour()), 'Waktu kunjungan sudah lewat. Pilih tanggal dan jam yang akan datang.');
        $this->ensure($plannedAt->isBefore(now()->addDays(self::MAX_DAYS_AHEAD)), 'Tanggal kunjungan paling lambat '.self::MAX_DAYS_AHEAD.' hari dari sekarang.');

        $visit = GuestVisit::query()->create([
            ...$this->attributes($data, $plannedAt),
            'email' => $settings['ask_email'] && filled($data['email'] ?? null) ? trim((string) $data['email']) : null,
            'vehicle_plate' => $settings['ask_vehicle'] && filled($data['vehicle_plate'] ?? null) ? mb_strtoupper(trim((string) $data['vehicle_plate'])) : null,
            'code' => $this->nextCode(),
            'status' => GuestVisitStatus::Scheduled,
            'source' => GuestVisitSource::WebForm,
            'submitted_ip' => $ip,
        ]);

        Notification::send(
            User::role([User::ROLE_HRD, User::ROLE_SUPER_ADMIN])->where('is_active', true)->get(),
            new ActivityNotice(
                "Kunjungan customer baru: {$visit->company_name}",
                "{$visit->visitor_name} ({$visit->visitor_count} orang) ingin bertemu {$visit->host_name} pada {$visit->planned_at->translatedFormat('l, j M Y H:i')}.",
                GuestVisitResource::getUrl('view', ['record' => $visit]),
                'heroicon-o-building-office-2',
            ),
        );

        return $visit;
    }

    /**
     * HRD atau Tim IT mencatat kunjungan sendiri, misalnya dari telepon.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(array $data, User $actor): GuestVisit
    {
        $this->ensure(self::canManage($actor), 'Hanya HRD atau Tim IT yang mencatat kunjungan customer.');
        $plannedAt = $this->plannedAt($data);

        return GuestVisit::query()->create([
            ...$this->attributes($data, $plannedAt),
            'email' => filled($data['email'] ?? null) ? trim((string) $data['email']) : null,
            'vehicle_plate' => filled($data['vehicle_plate'] ?? null) ? mb_strtoupper(trim((string) $data['vehicle_plate'])) : null,
            'host_employee_id' => $data['host_employee_id'] ?? null,
            'internal_note' => filled($data['internal_note'] ?? null) ? trim((string) $data['internal_note']) : null,
            'code' => $this->nextCode(),
            'status' => GuestVisitStatus::Scheduled,
            'source' => GuestVisitSource::Internal,
            'created_by_user_id' => $actor->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(GuestVisit $visit, array $data, User $actor): GuestVisit
    {
        $this->ensure(self::canManage($actor), 'Hanya HRD atau Tim IT yang mengubah kunjungan customer.');
        $plannedAt = $this->plannedAt($data);

        $visit->update([
            ...$this->attributes($data, $plannedAt),
            'email' => filled($data['email'] ?? null) ? trim((string) $data['email']) : null,
            'vehicle_plate' => filled($data['vehicle_plate'] ?? null) ? mb_strtoupper(trim((string) $data['vehicle_plate'])) : null,
            'host_employee_id' => $data['host_employee_id'] ?? null,
            'internal_note' => filled($data['internal_note'] ?? null) ? trim((string) $data['internal_note']) : null,
            'updated_by_user_id' => $actor->id,
        ]);

        return $visit;
    }

    public function changeStatus(GuestVisit $visit, GuestVisitStatus $status, User $actor): GuestVisit
    {
        $this->ensure(self::canManage($actor), 'Hanya HRD atau Tim IT yang mengubah kunjungan customer.');

        $allowed = match ($visit->status) {
            GuestVisitStatus::Scheduled => [GuestVisitStatus::Arrived, GuestVisitStatus::Cancelled],
            GuestVisitStatus::Arrived => [GuestVisitStatus::Finished],
            default => [],
        };
        $this->ensure(in_array($status, $allowed, true), "Kunjungan berstatus {$visit->status->getLabel()} tidak bisa diubah menjadi {$status->getLabel()}.");

        $visit->update([
            'status' => $status,
            'arrived_at' => $status === GuestVisitStatus::Arrived ? now() : $visit->arrived_at,
            'left_at' => $status === GuestVisitStatus::Finished ? now() : $visit->left_at,
            'updated_by_user_id' => $actor->id,
        ]);

        return $visit;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function plannedAt(array $data): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse(((string) $data['visit_date']).' '.((string) $data['visit_time']));
        } catch (\Throwable) {
            throw new BusinessRuleException('Tanggal atau jam kunjungan tidak valid.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, CarbonImmutable $plannedAt): array
    {
        $text = fn (string $key): string => trim((string) ($data[$key] ?? ''));

        return [
            'visitor_name' => $text('visitor_name'),
            'company_name' => $text('company_name'),
            'phone' => $text('phone'),
            'visitor_count' => max(1, min(50, (int) ($data['visitor_count'] ?? 1))),
            'host_name' => $text('host_name'),
            'planned_at' => $plannedAt,
            'purpose' => $text('purpose'),
        ];
    }

    private function nextCode(): string
    {
        $prefix = 'TMU/'.now()->format('Ymd').'/';
        $last = GuestVisit::query()->where('code', 'like', $prefix.'%')->orderByDesc('code')->value('code');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 3, '0', STR_PAD_LEFT);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
