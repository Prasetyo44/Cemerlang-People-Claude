<?php

namespace App\Models;

use App\Enums\BiodataStatus;
use App\Models\Concerns\RecordsChanges;
use App\Services\ProfilePhotoService;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'is_active', 'self_registered_at'])]
#[Hidden(['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasAvatar
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, RecordsChanges;

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_HRD = 'hrd';

    public const ROLE_DIRECTOR = 'direksi';

    public const ROLE_EMPLOYEE = 'karyawan';

    public const ROLE_FINANCE = 'finance';

    /**
     * Teknisi yang menangani e-tiket perbaikan.
     */
    public const ROLE_MAINTENANCE = 'maintenance';

    /**
     * Petugas security pihak ketiga: hanya bisa membuka halaman absen jaga.
     */
    public const ROLE_SECURITY = 'security';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /** @var list<int>|null */
    private ?array $visibleEmployeeIdsCache = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'self_registered_at' => 'immutable_datetime',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
        ];
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[\SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    /**
     * @return array<string>|null
     */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /**
     * @param  array<string>|null  $codes
     */
    public function saveAppAuthenticationRecoveryCodes(#[\SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes;
        $this->save();
    }

    /**
     * Mencatat perubahan peran akun ke Riwayat Perubahan (peran disimpan di tabel terpisah, jadi tidak tercatat otomatis).
     *
     * @param  list<string>  $before
     */
    public function logRoleChange(array $before): void
    {
        $after = $this->getRoleNames()->sort()->values()->all();
        sort($before);

        if ($before === $after) {
            return;
        }

        activity()
            ->performedOn($this)
            ->event('updated')
            ->withProperties(['attributes' => ['roles' => implode(', ', $after) ?: '–'], 'old' => ['roles' => implode(', ', $before) ?: '–']])
            ->log('Peran akun diubah');
    }

    public function hasTwoFactor(): bool
    {
        return filled($this->app_authentication_secret);
    }

    /**
     * Peran yang wajib memakai verifikasi 2 langkah (diatur Tim IT di Pengaturan Umum), karena bisa melihat gaji atau mengubah aturan.
     */
    public function requiresTwoFactor(): bool
    {
        $roles = (array) Setting::get('security.two_factor_roles');

        return $roles !== [] && $this->hasAnyRole($roles);
    }

    /**
     * Akun yang dibuat karyawan sendiri dan biodatanya belum diverifikasi HRD: hanya boleh membuka halaman Biodata Saya.
     */
    public function awaitsRegistrationApproval(): bool
    {
        return $this->self_registered_at !== null && $this->employee?->biodataStatus() !== BiodataStatus::Verified;
    }

    /**
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * @return HasOne<SecurityGuard, $this>
     */
    public function securityGuard(): HasOne
    {
        return $this->hasOne(SecurityGuard::class);
    }

    public function isSecurityGuard(): bool
    {
        return $this->hasRole(self::ROLE_SECURITY);
    }

    /**
     * @return HasOne<UserDevice, $this>
     */
    public function device(): HasOne
    {
        return $this->hasOne(UserDevice::class);
    }

    /**
     * Foto profil karyawan untuk avatar di panel; kosong = inisial nama.
     */
    public function getFilamentAvatarUrl(): ?string
    {
        $employee = $this->employee;

        return $employee?->photo_path === null ? null : route('profile-photo.show', ['employee' => $employee, 'v' => ProfilePhotoService::version($employee)]);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    /**
     * Pemegang kendali penuh aplikasi (Tim IT / super admin): satu-satunya yang boleh mengubah aturan sistem,
     * misalnya pengaturan, cara hitung lembur, dan alur approval. HRD hanya bisa melihatnya.
     */
    public function isSystemOwner(): bool
    {
        return $this->hasRole(self::ROLE_SUPER_ADMIN);
    }

    public function isHrd(): bool
    {
        return $this->hasAnyRole([self::ROLE_HRD, self::ROLE_SUPER_ADMIN]);
    }

    /**
     * HRD yang mengurus upah mingguan Harian Lepas. Tim IT (super admin) sengaja tidak termasuk:
     * IT memegang aturan, tetapi tidak boleh melihat nominal gaji/upah siapa pun.
     */
    public function handlesDailyWorkerPay(): bool
    {
        return $this->hasRole(self::ROLE_HRD) && ! $this->isSystemOwner();
    }

    /**
     * ID karyawan yang boleh dilihat pengguna ini: dirinya sendiri dan semua bawahan berjenjang.
     *
     * @return list<int>
     */
    public function visibleEmployeeIds(): array
    {
        if ($this->visibleEmployeeIdsCache !== null) {
            return $this->visibleEmployeeIdsCache;
        }

        $ownId = $this->employee?->id;

        if ($ownId === null) {
            return $this->visibleEmployeeIdsCache = [];
        }

        $childrenBySupervisor = Employee::query()
            ->whereNotNull('supervisor_id')
            ->pluck('supervisor_id', 'id')
            ->groupBy(fn (int $supervisorId): int => $supervisorId, preserveKeys: true)
            ->map(fn ($group): array => $group->keys()->all());

        $visible = [$ownId];
        $queue = [$ownId];

        while ($queue !== []) {
            foreach ($childrenBySupervisor->get(array_shift($queue), []) as $childId) {
                if (! in_array($childId, $visible, true)) {
                    $visible[] = $childId;
                    $queue[] = $childId;
                }
            }
        }

        return $this->visibleEmployeeIdsCache = $visible;
    }

    public function canSeeEmployee(?Employee $employee): bool
    {
        return $employee !== null && in_array($employee->id, $this->visibleEmployeeIds(), true);
    }
}
