<?php

namespace App\Services;

use App\Enums\PositionLevel;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Bagan struktur organisasi yang selalu mengikuti data karyawan: garis atasan-bawahan (dari kolom Atasan langsung)
 * dan susunan departemen (dari Induk departemen). Tidak ada data yang diketik ulang, jadi bagan otomatis berubah
 * saat ada karyawan baru, mutasi, atau promosi.
 */
class OrganizationChart
{
    public static function canView(?User $user): bool
    {
        return $user !== null && MenuAccess::allows($user, 'org_chart');
    }

    /**
     * Pohon atasan-bawahan. Bila departemen dipilih, hanya karyawan departemen itu (dan sub-departemennya);
     * orang yang atasannya di luar departemen menjadi puncak pohon.
     *
     * @return array{roots: list<array<string, mixed>>, total: int}
     */
    public function people(?int $departmentId = null): array
    {
        $employees = $this->activeEmployees();

        if ($departmentId !== null) {
            $departmentIds = $this->descendantIds($departmentId);
            $employees = $employees->filter(fn (Employee $employee): bool => in_array($employee->department_id, $departmentIds, true));
        }

        $byId = $employees->keyBy('id');
        $childrenOf = $employees->groupBy(fn (Employee $employee): int => $byId->has($employee->supervisor_id) ? (int) $employee->supervisor_id : 0);
        $visited = [];

        $build = function (Employee $employee) use (&$build, $childrenOf, &$visited): array {
            $visited[$employee->id] = true;
            $children = $this->sorted($childrenOf->get($employee->id, collect()))
                ->reject(fn (Employee $child): bool => isset($visited[$child->id]))
                ->map(fn (Employee $child): array => $build($child))
                ->values()->all();

            return [
                ...$this->node($employee),
                'children' => $children,
                'team_size' => array_sum(array_map(fn (array $child): int => 1 + $child['team_size'], $children)),
            ];
        };

        $roots = $this->sorted($childrenOf->get(0, collect()))->map(fn (Employee $employee): array => $build($employee))->values()->all();

        // Data atasan yang berputar (A atasan B, B atasan A) tetap ditampilkan agar tidak ada yang hilang dari bagan.
        foreach ($this->sorted($employees) as $employee) {
            if (! isset($visited[$employee->id])) {
                $roots[] = $build($employee);
            }
        }

        return ['roots' => $roots, 'total' => $employees->count()];
    }

    /**
     * Susunan departemen beserta kepala (jabatan tertinggi di departemen itu) dan jumlah orangnya.
     *
     * @return list<array<string, mixed>>
     */
    public function departments(): array
    {
        $departments = Department::query()->where('is_active', true)->orderBy('name')->get();
        $employees = $this->activeEmployees()->groupBy('department_id');
        $known = $departments->keyBy('id');
        $childrenOf = $departments->groupBy(fn (Department $department): int => $known->has($department->parent_id) ? (int) $department->parent_id : 0);
        $visited = [];

        $build = function (Department $department) use (&$build, $childrenOf, $employees, &$visited): array {
            $visited[$department->id] = true;
            $members = $employees->get($department->id, collect());
            $head = $this->sorted($members)->first();
            $children = $childrenOf->get($department->id, collect())
                ->reject(fn (Department $child): bool => isset($visited[$child->id]))
                ->map(fn (Department $child): array => $build($child))->values()->all();

            // Departemen induk tanpa karyawan langsung memakai jabatan tertinggi dari sub-departemennya.
            $headNode = $head !== null ? $this->node($head) : collect($children)->pluck('head')->filter()->sortByDesc('level')->first();

            return [
                'id' => $department->id,
                'name' => $department->name,
                'code' => $department->code,
                'head' => $headNode,
                'count' => $members->count(),
                'total' => $members->count() + array_sum(array_column($children, 'total')),
                'children' => $children,
            ];
        };

        $roots = $childrenOf->get(0, collect())->map(fn (Department $department): array => $build($department))->values()->all();

        foreach ($departments as $department) {
            if (! isset($visited[$department->id])) {
                $roots[] = $build($department);
            }
        }

        return $roots;
    }

    /**
     * Karyawan aktif di bawah level Direktur yang belum punya atasan langsung: perlu dilengkapi HRD agar bagan benar.
     *
     * @return Collection<int, Employee>
     */
    public function withoutSupervisor(): Collection
    {
        return $this->activeEmployees()
            ->filter(fn (Employee $employee): bool => $employee->supervisor_id === null && $employee->positionLevel()->value < PositionLevel::Director->value)
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function node(Employee $employee): array
    {
        return [
            'id' => $employee->id,
            'name' => $employee->name,
            'nik' => $employee->nik,
            'position' => $employee->position?->name,
            'level' => $employee->positionLevel()->value,
            'department' => $employee->department?->name,
            'branch' => $employee->branch?->name,
            'initials' => collect(preg_split('/\s+/', trim($employee->name)) ?: [])->filter()->take(2)->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))->implode(''),
            'photo_url' => $employee->photo_path !== null ? route('profile-photo.show', $employee) : null,
        ];
    }

    /**
     * @return Collection<int, Employee>
     */
    private function activeEmployees(): Collection
    {
        return Employee::query()->where('is_active', true)->with(['position', 'department', 'branch'])->get();
    }

    /**
     * Jabatan tertinggi dulu, lalu nama.
     *
     * @param  Collection<int, Employee>  $employees
     * @return Collection<int, Employee>
     */
    private function sorted(Collection $employees): Collection
    {
        return $employees->sortBy([fn (Employee $a, Employee $b): int => $b->positionLevel()->value <=> $a->positionLevel()->value, fn (Employee $a, Employee $b): int => strcmp($a->name, $b->name)])->values();
    }

    /**
     * @return list<int>
     */
    private function descendantIds(int $departmentId): array
    {
        $all = Department::query()->get(['id', 'parent_id']);
        $ids = [$departmentId];

        for ($index = 0; $index < count($ids); $index++) {
            foreach ($all->where('parent_id', $ids[$index]) as $child) {
                if (! in_array($child->id, $ids, true)) {
                    $ids[] = $child->id;
                }
            }
        }

        return $ids;
    }
}
