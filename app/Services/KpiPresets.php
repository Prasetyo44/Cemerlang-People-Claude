<?php

namespace App\Services;

use App\Enums\KpiDirection;

/**
 * Contoh indikator KPI per jenis departemen, diambil dari perencana KPI aplikasi lama.
 * Tiga indikator utama (bobot 30/25/15 atau 35/20/15) ditambah dua indikator perilaku (15/15).
 */
class KpiPresets
{
    /**
     * @return list<array{name: string, weight: float, target: float, unit: string, direction: string, evidence_source: string}>
     */
    public static function forDepartment(?string $departmentName): array
    {
        $name = mb_strtolower((string) $departmentName);
        $metric = fn (string $label, float $weight, float $target, string $unit, KpiDirection $direction, string $source): array => [
            'name' => $label, 'weight' => $weight, 'target' => $target, 'unit' => $unit, 'direction' => $direction->value, 'evidence_source' => $source,
        ];
        $higher = KpiDirection::Higher;
        $lower = KpiDirection::Lower;

        $main = match (true) {
            (bool) preg_match('/sales|marketing|cabang/', $name) => [
                $metric('Penjualan bersih terhadap target', 35, 100, 'juta rupiah', $higher, 'Laporan penjualan setelah retur, divalidasi Finance'),
                $metric('Piutang tertagih tepat waktu', 20, 95, '%', $higher, 'Aging piutang dan penerimaan pembayaran'),
                $metric('Keluhan selesai sesuai SLA', 15, 95, '%', $higher, 'Register keluhan tervalidasi'),
            ],
            (bool) preg_match('/gudang|warehouse|gbj|gbb|forklift/', $name) => [
                $metric('Akurasi stok', 30, 99, '%', $higher, 'Stock opname dan rekonsiliasi'),
                $metric('Pengiriman/penerimaan tepat waktu', 25, 98, '%', $higher, 'Log gudang/surat jalan'),
                $metric('Kesalahan picking per 1.000 baris', 15, 2, 'kesalahan', $lower, 'Audit picking'),
            ],
            (bool) preg_match('/qc|quality|lab|r&d/', $name) => [
                $metric('Pengujian selesai sesuai SLA', 30, 98, '%', $higher, 'Log sampel/pengujian'),
                $metric('Akurasi hasil pengujian', 25, 99, '%', $higher, 'Audit dan pengujian ulang'),
                $metric('Penyelesaian tindakan koreksi', 15, 95, '%', $higher, 'Register tindakan koreksi'),
            ],
            (bool) preg_match('/tinta|cat|produksi|production/', $name) => [
                $metric('Output produksi sesuai rencana', 30, 100, 'ton', $higher, 'Laporan produksi tervalidasi'),
                $metric('Produk lolos pemeriksaan pertama', 25, 98, '%', $higher, 'Laporan QC per batch'),
                $metric('Persentase rework', 15, 2, '%', $lower, 'Rekap rework dibanding produksi'),
            ],
            (bool) preg_match('/hr|ga|personalia/', $name) => [
                $metric('Layanan karyawan selesai sesuai SLA', 30, 95, '%', $higher, 'Register permintaan HRGA'),
                $metric('Akurasi administrasi karyawan', 25, 99, '%', $higher, 'Audit sampel data dan dokumen'),
                $metric('Pemenuhan rencana layanan/fasilitas', 15, 95, '%', $higher, 'Rencana kerja bulanan dan bukti penyelesaian'),
            ],
            (bool) preg_match('/finance|account|keuangan/', $name) => [
                $metric('Laporan keuangan tepat waktu', 30, 100, '%', $higher, 'Jadwal closing dan tanggal penyerahan'),
                $metric('Akurasi transaksi dan rekonsiliasi', 25, 99, '%', $higher, 'Audit transaksi'),
                $metric('Penyelesaian rekonsiliasi', 15, 100, '%', $higher, 'Daftar akun dan berita acara'),
            ],
            (bool) preg_match('/purchas|pembelian/', $name) => [
                $metric('Barang diterima tepat waktu', 30, 95, '%', $higher, 'PO dan bukti penerimaan'),
                $metric('Penerimaan sesuai spesifikasi', 25, 98, '%', $higher, 'Hasil pemeriksaan barang'),
                $metric('Efisiensi harga dengan mutu setara', 15, 3, '%', $higher, 'Perbandingan harga disahkan'),
            ],
            (bool) preg_match('/maintenance|engineering|teknik|\bit\b/', $name) => [
                $metric('Pemeliharaan terjadwal selesai', 30, 95, '%', $higher, 'Checklist preventive maintenance'),
                $metric('Tiket selesai sesuai target', 25, 95, '%', $higher, 'Log e-Tiket perbaikan'),
                $metric('Waktu pemulihan rata-rata', 15, 4, 'jam', $lower, 'Log tiket dengan tingkat keparahan setara'),
            ],
            default => [
                $metric('Penyelesaian target kerja', 30, 100, '%', $higher, 'Rencana kerja dan bukti hasil'),
                $metric('Kualitas hasil kerja', 25, 98, '%', $higher, 'Audit mutu yang disepakati'),
                $metric('Pekerjaan selesai tepat waktu', 15, 95, '%', $higher, 'Tanggal target dan penyelesaian'),
            ],
        };

        return [
            ...$main,
            $metric('Kepatuhan SOP & keselamatan', 15, 4, 'skala 1–5', KpiDirection::Rating, 'Checklist perilaku aman; pelaporan insiden tidak dihukum'),
            $metric('Kolaborasi & pengembangan', 15, 4, 'skala 1–5', KpiDirection::Rating, 'Contoh perilaku dan hasil pelatihan terverifikasi'),
        ];
    }
}
