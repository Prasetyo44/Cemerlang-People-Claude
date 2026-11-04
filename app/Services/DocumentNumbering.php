<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;

/**
 * Nomor transaksi (misalnya SPL/202611/0001) dan identitas form ISO (Kode Dok, Revisi, Tgl Terbit) untuk setiap jenis dokumen.
 * Awalan nomor dan identitas form diatur HRD di menu Penomoran Dokumen.
 */
class DocumentNumbering
{
    public const SETTING_KEY = 'documents.numbering';

    /**
     * Jenis dokumen => [nama, awalan bawaan]. Kunci pengajuan sama dengan nilai RequestKind.
     *
     * @var array<string, array{label: string, prefix: string}>
     */
    public const DOCUMENTS = [
        'cuti' => ['label' => 'Cuti', 'prefix' => 'CT'],
        'izin' => ['label' => 'Izin', 'prefix' => 'IZ'],
        'sakit' => ['label' => 'Sakit', 'prefix' => 'SK'],
        'dinas_luar' => ['label' => 'Dinas Luar', 'prefix' => 'DL'],
        'koreksi_absensi' => ['label' => 'Koreksi Absensi', 'prefix' => 'KA'],
        'lembur' => ['label' => 'Surat Perintah Lembur (SPL)', 'prefix' => 'SPL'],
        'reimburse' => ['label' => 'Reimbursement', 'prefix' => 'RB'],
        'atk' => ['label' => 'Bon ATK', 'prefix' => 'ATK'],
        'peminjaman_inventaris' => ['label' => 'Peminjaman Inventaris', 'prefix' => 'PIN'],
        'tiket_perbaikan' => ['label' => 'e-Tiket Perbaikan', 'prefix' => 'TKT'],
        'purchase' => ['label' => 'Purchase', 'prefix' => 'PUR'],
    ];

    /**
     * Awalan boleh huruf, angka, dan tanda strip (disimpan sebagai huruf besar), misalnya "SPL" atau "HRD-CT".
     */
    public const PREFIX_PATTERN = '/^[A-Z0-9][A-Z0-9-]{0,14}$/i';

    public static function prefix(string $document): string
    {
        $prefix = self::stored($document)['prefix'] ?? null;

        return filled($prefix) ? (string) $prefix : self::DOCUMENTS[$document]['prefix'];
    }

    /**
     * Identitas form ISO yang dicetak di pojok kanan atas, seperti pada form kertas.
     *
     * @return array{form_code: ?string, revision: ?string, issued_on: ?string}
     */
    public static function formHeader(string $document): array
    {
        $stored = self::stored($document);
        $value = fn (string $key): ?string => filled($stored[$key] ?? null) ? (string) $stored[$key] : null;

        return ['form_code' => $value('form_code'), 'revision' => $value('revision'), 'issued_on' => $value('issued_on')];
    }

    /**
     * Nomor berikutnya: AWALAN/TAHUNBULAN/URUTAN 4 digit. Urutan mulai dari 0001 setiap bulan.
     * Panggil di dalam transaksi database supaya dua pengajuan bersamaan tidak mendapat nomor sama.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    public static function next(string $document, Builder $query): string
    {
        $prefix = self::prefix($document).'/'.now()->format('Ym').'/';

        $last = $query->where('code', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('code')->value('code');
        $number = $last === null ? 1 : ((int) substr((string) $last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<string, array{prefix?: ?string, form_code?: ?string, revision?: ?string, issued_on?: ?string}>
     */
    public static function all(): array
    {
        return (array) Setting::get(self::SETTING_KEY);
    }

    /**
     * @param  array<string, array{prefix?: ?string, form_code?: ?string, revision?: ?string, issued_on?: ?string}>  $documents
     */
    public static function save(array $documents): void
    {
        Setting::put(self::SETTING_KEY, array_intersect_key($documents, self::DOCUMENTS));
    }

    /**
     * @return array{prefix?: ?string, form_code?: ?string, revision?: ?string, issued_on?: ?string}
     */
    private static function stored(string $document): array
    {
        return (array) (self::all()[$document] ?? []);
    }
}
