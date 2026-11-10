<?php

namespace App\Services;

use App\Enums\KpiDirection;
use App\Enums\KpiSource;
use App\Models\Department;
use App\Models\DepartmentKpi;
use Illuminate\Support\Str;

/**
 * Contoh KPI siap pakai per jenis departemen, dipilih dari kata pada nama departemen (misal "Sales Retail" → contoh Sales).
 * Hanya titik awal: setelah dipasang, nama, satuan, bobot, dan targetnya bebas diubah Direksi/IT di panel.
 */
class DepartmentKpiLibrary
{
    /**
     * Kata kunci nama departemen => jenis contoh. Dicek berurutan; yang pertama cocok dipakai.
     *
     * @var array<string, string>
     */
    private const KEYWORDS = [
        'teknisi' => 'teknisi',
        'technical' => 'teknisi',
        'qc' => 'qc',
        'quality' => 'qc',
        'sales' => 'sales',
        'penjualan' => 'sales',
        'marketing' => 'marketing',
        'finance' => 'finance',
        'keuangan' => 'finance',
        'accounting' => 'finance',
        'hrd' => 'hrd',
        'hr' => 'hrd',
        'personalia' => 'hrd',
        'maintenance' => 'maintenance',
        'gudang' => 'gudang',
        'warehouse' => 'gudang',
        'logistik' => 'gudang',
        'delivery' => 'gudang',
        'purchas' => 'purchasing',
        'pembelian' => 'purchasing',
        'it' => 'it',
        'direksi' => 'direksi',
        'tinta' => 'produksi',
        'cat' => 'produksi',
        'produksi' => 'produksi',
        'production' => 'produksi',
    ];

    /**
     * Jenis => [nama, satuan, arah, sumber, bobot, keterangan].
     *
     * @var array<string, list<array{0: string, 1: string, 2: KpiDirection, 3: KpiSource, 4: int, 5: string}>>
     */
    private const EXAMPLES = [
        'sales' => [
            ['Omzet penjualan', 'Rp', KpiDirection::Higher, KpiSource::Manual, 3, 'Total faktur penjualan bulan ini.'],
            ['Kunjungan dapat order', 'order', KpiDirection::Higher, KpiSource::CustomerOrders, 2, 'Dihitung dari menu Kunjungan.'],
            ['Kunjungan customer', 'kunjungan', KpiDirection::Higher, KpiSource::CustomerVisits, 1, 'Dihitung dari menu Kunjungan.'],
            ['Customer baru', 'customer', KpiDirection::Higher, KpiSource::Manual, 1, 'Customer yang pertama kali order bulan ini.'],
            ['Piutang lewat 60 hari', 'Rp', KpiDirection::Lower, KpiSource::Manual, 1, 'Sisa tagihan customer yang lewat 60 hari.'],
        ],
        'marketing' => [
            ['Prospek (leads) baru', 'leads', KpiDirection::Higher, KpiSource::Manual, 2, 'Calon customer dari media sosial, website, pameran.'],
            ['Leads menjadi order', '%', KpiDirection::Higher, KpiSource::Manual, 2, 'Persentase leads yang akhirnya order.'],
            ['Konten terbit', 'konten', KpiDirection::Higher, KpiSource::Manual, 1, 'Posting/artikel/video yang terbit.'],
        ],
        'produksi' => [
            ['Hasil produksi', 'kg', KpiDirection::Higher, KpiSource::Manual, 3, 'Total barang jadi bulan ini.'],
            ['Produk reject', '%', KpiDirection::Lower, KpiSource::Manual, 2, 'Barang gagal dibagi total produksi.'],
            ['Order selesai tepat jadwal', '%', KpiDirection::Higher, KpiSource::Manual, 2, 'Order yang selesai sesuai tanggal janji.'],
            ['Jam lembur', 'jam', KpiDirection::Lower, KpiSource::OvertimeHours, 1, 'Dihitung dari SPL lembur yang disetujui.'],
        ],
        'qc' => [
            ['Batch lolos uji pertama', '%', KpiDirection::Higher, KpiSource::Manual, 3, 'Batch yang lolos tanpa perbaikan.'],
            ['Komplain mutu dari customer', 'komplain', KpiDirection::Lower, KpiSource::Manual, 2, 'Komplain kualitas yang masuk bulan ini.'],
            ['Rata-rata waktu uji', 'jam', KpiDirection::Lower, KpiSource::Manual, 1, 'Dari sampel masuk sampai hasil uji keluar.'],
        ],
        'teknisi' => [
            ['Laporan kunjungan teknisi', 'laporan', KpiDirection::Higher, KpiSource::TechnicianReports, 2, 'Dihitung dari menu Laporan Teknisi.'],
            ['Masalah customer selesai tuntas', '%', KpiDirection::Higher, KpiSource::Manual, 3, 'Kasus yang tidak dikeluhkan ulang.'],
            ['Rata-rata waktu respon', 'jam', KpiDirection::Lower, KpiSource::Manual, 1, 'Dari permintaan customer sampai teknisi datang.'],
        ],
        'finance' => [
            ['Laporan bulanan selesai', 'hari setelah tutup bulan', KpiDirection::Lower, KpiSource::Manual, 2, 'Berapa hari setelah akhir bulan laporan keuangan selesai.'],
            ['Piutang tertagih', '%', KpiDirection::Higher, KpiSource::Manual, 3, 'Tagihan jatuh tempo yang berhasil ditagih.'],
            ['Pembayaran supplier tepat waktu', '%', KpiDirection::Higher, KpiSource::Manual, 1, 'Tagihan supplier yang dibayar sebelum jatuh tempo.'],
        ],
        'hrd' => [
            ['Lowongan terisi tepat waktu', '%', KpiDirection::Higher, KpiSource::Manual, 2, 'Lowongan yang terisi sebelum tanggal dibutuhkan.'],
            ['Karyawan keluar (turnover)', '%', KpiDirection::Lower, KpiSource::Manual, 2, 'Karyawan keluar dibagi jumlah karyawan.'],
            ['Pelatihan terlaksana', 'kegiatan', KpiDirection::Higher, KpiSource::Manual, 1, 'Training yang terlaksana bulan ini.'],
        ],
        'maintenance' => [
            ['Downtime mesin', 'jam', KpiDirection::Lower, KpiSource::Manual, 3, 'Total jam mesin berhenti karena rusak.'],
            ['Perbaikan selesai dalam 24 jam', '%', KpiDirection::Higher, KpiSource::Manual, 2, 'Tiket perbaikan yang selesai di hari yang sama.'],
            ['Perawatan rutin terlaksana', '%', KpiDirection::Higher, KpiSource::Manual, 1, 'Jadwal preventive maintenance yang dikerjakan.'],
        ],
        'gudang' => [
            ['Pengiriman tepat waktu', '%', KpiDirection::Higher, KpiSource::Manual, 3, 'Pengiriman yang sampai sesuai jadwal.'],
            ['Selisih stok opname', '%', KpiDirection::Lower, KpiSource::Manual, 2, 'Selisih hitung fisik dibanding sistem.'],
            ['Barang rusak di gudang', 'Rp', KpiDirection::Lower, KpiSource::Manual, 1, 'Nilai barang rusak/kedaluwarsa.'],
        ],
        'purchasing' => [
            ['Barang datang tepat waktu', '%', KpiDirection::Higher, KpiSource::Manual, 2, 'PO yang datang sesuai tanggal janji supplier.'],
            ['Penghematan harga beli', 'Rp', KpiDirection::Higher, KpiSource::Manual, 2, 'Selisih harga hasil negosiasi.'],
        ],
        'it' => [
            ['Tiket IT selesai dalam 1 hari', '%', KpiDirection::Higher, KpiSource::Manual, 2, 'Permintaan bantuan IT yang selesai di hari yang sama.'],
            ['Sistem berjalan (uptime)', '%', KpiDirection::Higher, KpiSource::Manual, 2, 'Waktu aplikasi/server bisa dipakai.'],
        ],
        'direksi' => [
            ['Omzet perusahaan', 'Rp', KpiDirection::Higher, KpiSource::Manual, 3, 'Total penjualan seluruh perusahaan.'],
            ['Margin laba kotor', '%', KpiDirection::Higher, KpiSource::Manual, 2, 'Laba kotor dibagi omzet.'],
        ],
    ];

    /**
     * KPI absensi yang dipasang di semua departemen.
     *
     * @var list<array{0: string, 1: string, 2: KpiDirection, 3: KpiSource, 4: int, 5: string}>
     */
    private const COMMON = [
        ['Karyawan hadir tepat waktu', '%', KpiDirection::Higher, KpiSource::OnTimeRate, 1, 'Dihitung dari absensi.'],
        ['Hari alpa', 'hari', KpiDirection::Lower, KpiSource::AbsentDays, 1, 'Dihitung dari absensi.'],
    ];

    public function typeFor(Department $department): ?string
    {
        $words = Str::of($department->name.' '.$department->code)->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->explode(' ')->filter()->all();

        foreach (self::KEYWORDS as $keyword => $type) {
            foreach ($words as $word) {
                if ($word === $keyword || (strlen($keyword) > 3 && str_starts_with($word, $keyword))) {
                    return $type;
                }
            }
        }

        return null;
    }

    /**
     * @return list<array{name: string, unit: string, direction: KpiDirection, source: KpiSource, weight: int, description: string}>
     */
    public function suggestionsFor(Department $department): array
    {
        $type = $this->typeFor($department);

        return collect([...($type !== null ? self::EXAMPLES[$type] : []), ...self::COMMON])
            ->map(fn (array $row): array => ['name' => $row[0], 'unit' => $row[1], 'direction' => $row[2], 'source' => $row[3], 'weight' => $row[4], 'description' => $row[5]])
            ->all();
    }

    /**
     * Memasang contoh KPI yang belum ada (berdasarkan nama) ke departemen. Mengembalikan jumlah KPI baru.
     */
    public function apply(Department $department): int
    {
        $existing = DepartmentKpi::query()->where('department_id', $department->id)->pluck('name')->map(fn (string $name): string => Str::lower($name))->all();
        $sort = (int) DepartmentKpi::query()->where('department_id', $department->id)->max('sort');
        $created = 0;

        foreach ($this->suggestionsFor($department) as $suggestion) {
            if (in_array(Str::lower($suggestion['name']), $existing, true)) {
                continue;
            }

            DepartmentKpi::query()->create([...$suggestion, 'department_id' => $department->id, 'sort' => ++$sort]);
            $created++;
        }

        return $created;
    }
}
