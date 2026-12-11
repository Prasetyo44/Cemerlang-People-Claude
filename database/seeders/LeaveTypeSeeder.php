<?php

namespace Database\Seeders;

use App\Enums\LeaveCategory;
use App\Models\LeaveType;
use Illuminate\Database\Seeder;

class LeaveTypeSeeder extends Seeder
{
    /**
     * Jenis cuti/izin dari aplikasi lama. Batas hari cuti khusus mengikuti Pasal 93 UU 13/2003.
     */
    public function run(): void
    {
        $types = [
            ['CT', 'Cuti Tahunan', LeaveCategory::Leave, true, false, null],
            ['CM', 'Cuti Melahirkan', LeaveCategory::Leave, false, false, null],
            ['CIM', 'Cuti Istri Melahirkan / Keguguran', LeaveCategory::Leave, false, false, 2],
            ['CKG', 'Cuti Keguguran', LeaveCategory::Leave, false, false, null],
            ['CN', 'Cuti Menikah', LeaveCategory::Leave, false, false, 3],
            ['CNA', 'Cuti Menikahkan Anak', LeaveCategory::Leave, false, false, 2],
            ['CKB', 'Cuti Khitan / Baptis Anak', LeaveCategory::Leave, false, false, 2],
            ['CD', 'Cuti Kedukaan Keluarga Inti', LeaveCategory::Leave, false, false, 2],
            ['CH', 'Cuti Haid', LeaveCategory::Leave, false, false, 2],
            ['CKC', 'Cuti Kecelakaan', LeaveCategory::Leave, false, false, null],
            ['IZ', 'Izin Keperluan Pribadi', LeaveCategory::Permission, false, false, null],
            ['PC', 'Izin Pulang Cepat', LeaveCategory::Permission, false, false, 1],
            ['SK', 'Sakit (Surat Keterangan Dokter)', LeaveCategory::Sick, false, true, null],
            ['DL', 'Dinas Luar Kantor', LeaveCategory::FieldDuty, false, false, null],
            ['TR', 'Training', LeaveCategory::FieldDuty, false, false, null],
        ];

        foreach ($types as [$code, $name, $category, $deducts, $attachment, $maxDays]) {
            LeaveType::query()->updateOrCreate(['code' => $code], [
                'name' => $name,
                'category' => $category,
                'deducts_balance' => $deducts,
                'requires_attachment' => $attachment,
                'max_days' => $maxDays,
                'is_active' => true,
            ]);
        }
    }
}
