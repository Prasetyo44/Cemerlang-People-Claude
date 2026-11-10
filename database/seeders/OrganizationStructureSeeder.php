<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Services\DepartmentKpiLibrary;
use Illuminate\Database\Seeder;

/**
 * Departemen sesuai Struktur Organisasi PT Warnatama Cemerlang (SO-TGR, revisi 04, 1 September 2026), lengkap dengan
 * contoh KPI-nya. Aman dijalankan berulang: departemen yang kodenya sudah ada tidak dibuat dua kali dan namanya tidak diubah.
 *
 * Di server: php artisan db:seed --class=OrganizationStructureSeeder --force
 */
class OrganizationStructureSeeder extends Seeder
{
    /**
     * Kode => [nama, kode induk, boleh mengajukan purchase].
     *
     * @var array<string, array{0: string, 1: string|null, 2: bool}>
     */
    public const DEPARTMENTS = [
        'DIR' => ['Direksi', null, false],
        'TNT' => ['Tinta (Ink)', null, false],
        'TKT' => ['TS Ink', 'TNT', false],
        'QCT' => ['QC Ink', 'TNT', false],
        'PRI' => ['Produksi Ink', 'TNT', false],
        'RDI' => ['R&D Ink', 'TNT', false],
        'CAT' => ['Cat', null, false],
        'RDC' => ['R&D Cat', 'CAT', false],
        'TSP' => ['TS Projek', 'CAT', false],
        'TSI' => ['TS Industri', 'CAT', false],
        'PRC' => ['Produksi Cat', 'CAT', false],
        'QCC' => ['QC Cat', 'CAT', false],
        'MKT' => ['Marketing', null, false],
        'DMK' => ['Digital Marketing', null, true],
        'FIN' => ['Finance & Accounting', null, false],
        'ITD' => ['IT', null, true],
        'PUR' => ['Purchasing', null, false],
        'HSE' => ['HSE', null, false],
        'HRD' => ['HRD', null, false],
        'GA' => ['GA', null, false],
        'MNT' => ['Maintenance', null, false],
        'PPC' => ['PPIC', null, false],
        'GBB' => ['Gudang Bahan Baku', null, false],
        'GBJ' => ['Gudang Barang Jadi', null, false],
        'MR' => ['Management Representative', null, false],
    ];

    public function run(DepartmentKpiLibrary $library): void
    {
        foreach (self::DEPARTMENTS as $code => [$name, $parentCode, $canPurchase]) {
            $department = Department::query()->withTrashed()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'parent_id' => $parentCode === null ? null : Department::query()->where('code', $parentCode)->value('id'),
                'can_request_purchase' => $canPurchase,
                'is_active' => true,
            ]);

            if (! $department->trashed() && $department->is_active) {
                $library->apply($department);
            }
        }

        // Penjualan (PJL): dibuat bila belum ada tim sales. Di data demo, PJL diwakili Sales Retail dan Sales Industri.
        if (! Department::query()->where('is_sales_team', true)->exists()) {
            $library->apply(Department::query()->firstOrCreate(['code' => 'PJL'], ['name' => 'Penjualan (PJL)', 'is_sales_team' => true, 'is_active' => true]));
        }
    }
}
