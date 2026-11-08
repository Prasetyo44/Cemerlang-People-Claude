<?php

namespace App\Models;

use App\Enums\BiodataStatus;
use App\Models\Concerns\RecordsChanges;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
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
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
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
        ];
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
