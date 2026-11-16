<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use ZipArchive;

/**
 * Cadangan data harian: satu file zip berisi database dan semua file unggahan (foto SKD, lampiran, foto kunjungan).
 * Disimpan di server (storage/app/cadangan) dan dihapus otomatis setelah lewat {@see self::KEEP_DAYS} hari.
 * Tim IT sebaiknya mengunduh salinannya secara berkala ke tempat lain dari menu Sistem > Cadangan Data.
 */
class BackupService
{
    public const KEEP_DAYS = 14;

    private const PREFIX = 'cadangan-';

    public function directory(): string
    {
        return storage_path('app/cadangan');
    }

    /**
     * Membuat cadangan baru dan mengembalikan nama filenya.
     */
    public function create(): string
    {
        File::ensureDirectoryExists($this->directory());

        $name = self::PREFIX.CarbonImmutable::now()->format('Y-m-d-His').'.zip';
        $temporary = $this->directory().'/.database-'.uniqid();
        $databaseName = $this->dumpDatabase($temporary);

        $zip = new ZipArchive;
        if ($zip->open($this->directory().'/'.$name, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            File::delete($temporary);
            throw new BusinessRuleException('File cadangan tidak bisa dibuat. Periksa sisa ruang disk server.');
        }

        $zip->addFile($temporary, $databaseName);
        foreach (['private', 'public'] as $folder) {
            $this->addFolder($zip, storage_path("app/{$folder}"), "file/{$folder}");
        }
        $zip->addFromString('BACA-SAYA.txt', $this->readme($databaseName));
        $zip->close();
        File::delete($temporary);

        $this->prune();

        return $name;
    }

    /**
     * @return Collection<int, array{name: string, size: int, created_at: CarbonImmutable}>
     */
    public function all(): Collection
    {
        if (! File::isDirectory($this->directory())) {
            return collect();
        }

        return collect(File::files($this->directory()))
            ->filter(fn (SplFileInfo $file): bool => $this->isBackupName($file->getFilename()))
            ->map(fn (SplFileInfo $file): array => [
                'name' => $file->getFilename(),
                'size' => $file->getSize(),
                'created_at' => CarbonImmutable::createFromTimestamp($file->getMTime(), config('app.timezone')),
            ])
            ->sortByDesc('created_at')
            ->values();
    }

    /**
     * Path lengkap sebuah cadangan, atau null bila nama tidak sah (mencegah akses file lain lewat "../").
     */
    public function path(string $name): ?string
    {
        $path = $this->directory().'/'.$name;

        return $this->isBackupName($name) && File::isFile($path) ? $path : null;
    }

    public function prune(): int
    {
        $limit = CarbonImmutable::now()->subDays(self::KEEP_DAYS);
        $old = $this->all()->filter(fn (array $backup): bool => $backup['created_at']->isBefore($limit));
        $old->each(fn (array $backup) => File::delete($this->directory().'/'.$backup['name']));

        return $old->count();
    }

    private function isBackupName(string $name): bool
    {
        return preg_match('/^'.self::PREFIX.'\d{4}-\d{2}-\d{2}-\d{6}\.zip$/', $name) === 1;
    }

    /**
     * Menyalin database ke file sementara dan mengembalikan nama file di dalam zip.
     */
    private function dumpDatabase(string $target): string
    {
        $connection = DB::connection();

        if ($connection->getDriverName() === 'sqlite') {
            // VACUUM INTO menghasilkan salinan utuh walau aplikasi sedang dipakai.
            $connection->statement('VACUUM INTO ?', [$target]);

            return 'database.sqlite';
        }

        if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $config = $connection->getConfig();
            $result = Process::env(['MYSQL_PWD' => (string) ($config['password'] ?? '')])->run([
                'mysqldump', '--single-transaction', '--quick', '--routines',
                '-h', (string) $config['host'], '-P', (string) $config['port'], '-u', (string) $config['username'],
                '--result-file='.$target, (string) $config['database'],
            ]);

            if ($result->failed()) {
                throw new BusinessRuleException('Database gagal dicadangkan: '.trim($result->errorOutput()));
            }

            return 'database.sql';
        }

        throw new BusinessRuleException('Jenis database '.$connection->getDriverName().' belum didukung untuk cadangan otomatis.');
    }

    private function addFolder(ZipArchive $zip, string $folder, string $prefix): void
    {
        if (! File::isDirectory($folder)) {
            return;
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            /** @var SplFileInfo $file */
            if ($file->isFile() && ! str_starts_with($file->getFilename(), '.')) {
                $zip->addFile($file->getPathname(), $prefix.'/'.ltrim(substr($file->getPathname(), strlen($folder)), '/'));
            }
        }
    }

    private function readme(string $databaseName): string
    {
        return implode("\n", [
            'Cadangan data '.config('app.brand_name').', dibuat '.CarbonImmutable::now()->translatedFormat('j F Y H:i').' WIB.',
            '',
            "- {$databaseName}: seluruh isi database (karyawan, absensi, pengajuan, gaji, dll).",
            '- file/private: lampiran, foto SKD, foto kunjungan, dokumen.',
            '- file/public: file yang tampil di web (misalnya logo).',
            '',
            'File ini berisi data pribadi dan gaji karyawan. Simpan di tempat aman dan jangan dibagikan.',
            'Cara memulihkan (dikerjakan tim IT): hentikan web, ganti file database server dengan database.sqlite',
            'dari zip ini (atau impor database.sql ke MySQL), salin isi folder file/ ke storage/app/, lalu nyalakan lagi.',
        ]);
    }
}
