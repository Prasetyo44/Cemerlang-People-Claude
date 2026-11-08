<?php

namespace App\Services;

use App\Enums\AttendanceMode;
use App\Enums\EmploymentType;
use App\Enums\PtkpStatus;
use App\Enums\TaxMethod;
use App\Exceptions\BusinessRuleException;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\LeaveBalance;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Impor data awal dari Excel: data karyawan, data gaji & rekening, dan saldo cuti. Kunci tiap baris adalah NIK:
 * NIK baru dibuat, NIK yang sudah ada diperbarui. Untuk data yang sudah ada, kolom kosong berarti "tidak diubah".
 * File diperiksa dulu; data baru disimpan bila tidak ada satu pun baris yang salah.
 */
class DataImport
{
    public const EMPLOYEES = 'karyawan';

    public const PAYROLL = 'gaji';

    public const LEAVE_BALANCES = 'saldo_cuti';

    /**
     * Kolom tiap jenis impor: judul kolom di Excel => [kunci, wajib untuk data baru, contoh, keterangan].
     *
     * @var array<string, array<string, array{0: string, 1: bool, 2: string, 3: string}>>
     */
    public const COLUMNS = [
        self::EMPLOYEES => [
            'NIK' => ['nik', true, 'K0001', 'Nomor induk karyawan, juga ID di mesin absensi bila PIN mesin kosong. Wajib.'],
            'Nama' => ['name', true, 'Ahmad Fauzi', 'Nama lengkap. Wajib untuk karyawan baru.'],
            'Email' => ['email', false, 'ahmad@contoh.com', 'Boleh kosong.'],
            'No HP' => ['phone', false, '081234567890', 'Boleh kosong. Format kolom sebagai Teks supaya angka 0 di depan tidak hilang.'],
            'Jenis kelamin' => ['gender', false, 'L', 'L atau P.'],
            'Tanggal lahir' => ['birth_date', false, '1995-08-17', 'Format tanggal Excel, atau tulis 17/08/1995.'],
            'Cabang' => ['branch', true, '', 'Nama atau kode cabang persis seperti di menu Cabang & Lokasi.'],
            'Departemen' => ['department', true, '', 'Nama departemen persis seperti di menu Departemen & Bagian.'],
            'Jabatan' => ['position', true, '', 'Nama jabatan persis seperti di menu Jabatan.'],
            'NIK atasan' => ['supervisor', false, '', 'NIK atasan langsung. Atasan boleh ada di file yang sama.'],
            'Shift' => ['shift', false, '', 'Nama shift seperti di menu Shift & Jam Kerja. Boleh kosong.'],
            'Status kerja' => ['employment_type', true, 'Tetap', 'Tetap, Kontrak, atau Harian Lepas.'],
            'Tanggal masuk' => ['join_date', true, '2024-01-15', 'Tanggal mulai bekerja. Wajib untuk karyawan baru.'],
            'Akhir kontrak' => ['contract_end_date', false, '', 'Untuk karyawan kontrak.'],
            'Cara absen' => ['attendance_mode', false, 'Mesin', 'Mesin, Lapangan (GPS), atau Mesin + GPS. Kosong = Mesin.'],
            'PIN mesin' => ['machine_pin', false, '', 'ID karyawan di mesin Magic FiFace. Kosong = sama dengan NIK.'],
            'Aktif' => ['is_active', false, 'Ya', 'Ya atau Tidak. Kosong = Ya.'],
        ],
        self::PAYROLL => [
            'NIK' => ['nik', true, 'K0001', 'NIK karyawan yang sudah ada. Wajib.'],
            'Gaji pokok' => ['base_salary', false, '5000000', 'Angka saja, tanpa Rp dan titik.'],
            'Upah harian' => ['daily_wage', false, '', 'Untuk Harian Lepas.'],
            'Tunjangan tetap' => ['fixed_allowance', false, '500000', ''],
            'Tarif lembur per jam' => ['overtime_hourly_rate', false, '30000', ''],
            'Status PTKP' => ['ptkp_status', false, 'TK/0', 'TK/0 sampai TK/3, K/0 sampai K/3.'],
            'Metode pajak' => ['tax_method', false, 'TER', 'TER, Manual, atau Tanpa.'],
            'NPWP' => ['npwp', false, '', 'Boleh kosong.'],
            'BPJS Kesehatan' => ['bpjs_health', false, 'Ya', 'Ya atau Tidak.'],
            'BPJS Ketenagakerjaan' => ['bpjs_employment', false, 'Ya', 'Ya atau Tidak.'],
            'BPJS Pensiun' => ['bpjs_pension', false, 'Ya', 'Ya atau Tidak.'],
            'No rekening' => ['bank_account_number', false, '0123456789', 'Format kolom sebagai Teks supaya angka 0 di depan tidak hilang.'],
            'Nama rekening' => ['bank_account_name', false, 'Ahmad Fauzi', ''],
            'Ikut penggajian' => ['is_included', false, 'Ya', 'Ya atau Tidak. Kosong = Ya.'],
        ],
        self::LEAVE_BALANCES => [
            'NIK' => ['nik', true, 'K0001', 'NIK karyawan yang sudah ada. Wajib.'],
            'Tahun' => ['year', true, '2026', 'Tahun saldo cuti.'],
            'Jatah' => ['entitled_days', true, '12', 'Jatah cuti tahunan (hari).'],
            'Sisa tahun lalu' => ['carried_over_days', false, '0', 'Hari cuti tahun lalu yang dibawa.'],
            'Sudah dipakai' => ['used_days', false, '3', 'Hari cuti yang sudah dipakai sebelum memakai aplikasi.'],
        ],
    ];

    /** @var array<string, Collection<string, int>> */
    private array $lookups = [];

    /**
     * Jenis impor yang boleh dipakai: data karyawan & saldo cuti oleh Tim IT; data gaji hanya Direksi (sama dengan menu Data Gaji).
     *
     * @return array<string, string>
     */
    public static function typesFor(?User $user): array
    {
        $types = [];

        if ($user?->isSystemOwner()) {
            $types[self::EMPLOYEES] = 'Data karyawan';
            $types[self::LEAVE_BALANCES] = 'Saldo cuti';
        }

        if ($user?->hasRole(User::ROLE_DIRECTOR)) {
            $types[self::PAYROLL] = 'Data gaji, BPJS & rekening';
        }

        return $types;
    }

    /**
     * File contoh: sheet "Data" berisi judul kolom + satu baris contoh, sheet "Petunjuk" berisi penjelasan dan pilihan yang berlaku.
     */
    public function template(string $type): string
    {
        $columns = self::COLUMNS[$type];
        $guide = [['Kolom', 'Wajib untuk data baru', 'Keterangan']];

        foreach ($columns as $header => [, $required, , $help]) {
            $guide[] = [$header, $required ? 'Ya' : '', $help];
        }

        $guide[] = [];
        $guide[] = ['Aturan', '', 'Baris dengan NIK yang sudah ada akan diperbarui; kolom yang dikosongkan tidak diubah. Baris pertama harus judul kolom.'];

        if ($type === self::EMPLOYEES) {
            $guide[] = [];
            $guide[] = ['Pilihan Cabang', '', Branch::query()->orderBy('name')->pluck('name')->implode(', ')];
            $guide[] = ['Pilihan Departemen', '', Department::query()->orderBy('name')->pluck('name')->implode(', ')];
            $guide[] = ['Pilihan Jabatan', '', Position::query()->orderBy('name')->pluck('name')->implode(', ')];
            $guide[] = ['Pilihan Shift', '', Shift::query()->orderBy('name')->pluck('name')->implode(', ')];
        }

        $example = array_map(fn (array $column): string => $column[2], array_values($columns));

        if ($type === self::EMPLOYEES) {
            $example[6] = (string) Branch::query()->orderBy('id')->value('name');
            $example[7] = (string) Department::query()->orderBy('id')->value('name');
            $example[8] = (string) Position::query()->orderBy('id')->value('name');
        }

        return app(XlsxWriter::class)->write(['Data' => [array_keys($columns), $example], 'Petunjuk' => $guide]);
    }

    /**
     * Memeriksa semua baris tanpa menyimpan apa pun.
     *
     * @param  list<list<string>>  $rows  baris pertama = judul kolom
     * @return array{errors: list<string>, rows: list<array{line: int, nik: string, name: string, action: string, errors: list<string>, data: array<string, mixed>}>}
     */
    public function check(string $type, array $rows, User $actor): array
    {
        if (! array_key_exists($type, self::typesFor($actor))) {
            return ['errors' => ['Anda tidak berhak mengimpor data ini.'], 'rows' => []];
        }

        $rows = array_values(array_filter($rows, fn (array $row): bool => implode('', $row) !== ''));

        if ($rows === []) {
            return ['errors' => ['File kosong.'], 'rows' => []];
        }

        $columns = self::COLUMNS[$type];
        $normalize = fn (string $header): string => preg_replace('/[^a-z0-9]/', '', mb_strtolower($header)) ?? '';
        $positions = [];

        foreach (array_shift($rows) as $index => $header) {
            foreach ($columns as $title => [$key]) {
                if ($normalize((string) $header) === $normalize($title)) {
                    $positions[$key] = $index;
                }
            }
        }

        if (! isset($positions['nik'])) {
            return ['errors' => ['Kolom NIK tidak ditemukan. Baris pertama file harus berisi judul kolom seperti di file contoh.'], 'rows' => []];
        }

        if ($rows === []) {
            return ['errors' => ['Belum ada baris data di bawah judul kolom.'], 'rows' => []];
        }

        if (count($rows) > 5000) {
            return ['errors' => ['Maksimal 5.000 baris sekali impor. Bagi file menjadi beberapa bagian.'], 'rows' => []];
        }

        $records = [];

        foreach ($rows as $offset => $row) {
            $values = [];

            foreach ($positions as $key => $index) {
                $values[$key] = trim((string) ($row[$index] ?? ''));
            }

            $records[] = ['line' => $offset + 2, 'values' => $values];
        }

        $niks = array_map(fn (array $record): string => mb_strtoupper($record['values']['nik']), $records);
        $duplicates = array_keys(array_filter(array_count_values(array_filter($niks)), fn (int $count): bool => $count > 1));
        $existing = Employee::withTrashed()->whereIn('nik', array_filter($niks))->get()->keyBy(fn (Employee $employee): string => mb_strtoupper($employee->nik));

        $checked = [];

        foreach ($records as $record) {
            $values = $record['values'];
            $nik = $values['nik'];
            $errors = [];
            $employee = $existing->get(mb_strtoupper($nik));

            if ($nik === '') {
                $errors[] = 'NIK kosong.';
            } elseif (in_array(mb_strtoupper($nik), $duplicates, true)) {
                $errors[] = "NIK {$nik} muncul lebih dari sekali di file.";
            } elseif ($employee?->trashed()) {
                $errors[] = "NIK {$nik} milik karyawan yang sudah dihapus. Pulihkan dulu di Data Karyawan.";
            }

            [$data, $more, $action] = match ($type) {
                self::EMPLOYEES => $this->checkEmployee($values, $employee, $niks, $records),
                self::PAYROLL => $this->checkPayroll($values, $employee, $actor),
                self::LEAVE_BALANCES => $this->checkLeaveBalance($values, $employee),
            };

            $checked[] = [
                'line' => $record['line'],
                'nik' => $nik,
                'name' => ($values['name'] ?? '') !== '' ? $values['name'] : ($employee->name ?? ''),
                'action' => $action,
                'errors' => [...$errors, ...$more],
                'data' => $data,
            ];
        }

        return ['errors' => [], 'rows' => $checked];
    }

    /**
     * Menyimpan hasil pemeriksaan. Semua baris disimpan sekaligus; bila satu gagal, tidak ada yang tersimpan.
     *
     * @param  list<array{line: int, nik: string, name: string, action: string, errors: list<string>, data: array<string, mixed>}>  $rows
     * @return array{created: int, updated: int}
     */
    public function import(string $type, array $rows, User $actor): array
    {
        abort_unless(array_key_exists($type, self::typesFor($actor)), 403);

        if (collect($rows)->contains(fn (array $row): bool => $row['errors'] !== [])) {
            throw new BusinessRuleException('Masih ada baris yang salah. Perbaiki file lalu periksa ulang.');
        }

        return DB::transaction(function () use ($type, $rows): array {
            $counts = ['created' => 0, 'updated' => 0];

            foreach ($rows as $row) {
                $counts[$row['action'] === 'baru' ? 'created' : 'updated']++;
                match ($type) {
                    self::EMPLOYEES => $this->saveEmployee($row['data']),
                    self::PAYROLL => EmployeePayrollProfile::query()->updateOrCreate(['employee_id' => $row['data']['employee_id']], $row['data']['attributes']),
                    self::LEAVE_BALANCES => LeaveBalance::query()->updateOrCreate(['employee_id' => $row['data']['employee_id'], 'year' => $row['data']['year']], $row['data']['attributes']),
                };
            }

            if ($type === self::EMPLOYEES) {
                // Atasan diisi setelah semua karyawan tersimpan, karena atasan boleh ada di baris bawah file yang sama.
                $ids = Employee::query()->pluck('id', 'nik')->mapWithKeys(fn (int $id, string $nik): array => [mb_strtoupper($nik) => $id]);

                foreach ($rows as $row) {
                    if (($row['data']['supervisor'] ?? '') !== '') {
                        Employee::query()->where('nik', $row['data']['attributes']['nik'])->sole()
                            ->update(['supervisor_id' => $ids[mb_strtoupper($row['data']['supervisor'])]]);
                    }
                }
            }

            return $counts;
        });
    }

    /**
     * @param  array<string, string>  $values
     * @param  list<string>  $fileNiks
     * @param  list<array{line: int, values: array<string, string>}>  $records
     * @return array{0: array<string, mixed>, 1: list<string>, 2: string}
     */
    private function checkEmployee(array $values, ?Employee $employee, array $fileNiks, array $records): array
    {
        $isNew = $employee === null;
        $errors = [];
        $attributes = ['nik' => $values['nik']];
        $set = fn (string $key): bool => ($values[$key] ?? '') !== '';

        foreach (['name' => 'Nama', 'branch' => 'Cabang', 'department' => 'Departemen', 'position' => 'Jabatan', 'join_date' => 'Tanggal masuk'] as $key => $label) {
            if ($isNew && ! $set($key)) {
                $errors[] = "{$label} wajib diisi untuk karyawan baru.";
            }
        }

        if ($set('name')) {
            $attributes['name'] = mb_substr($values['name'], 0, 255);
        }

        if ($set('email')) {
            filter_var($values['email'], FILTER_VALIDATE_EMAIL) ? $attributes['email'] = $values['email'] : $errors[] = "Email \"{$values['email']}\" tidak valid.";
        }

        if ($set('phone')) {
            $attributes['phone'] = mb_substr($values['phone'], 0, 30);
        }

        if ($set('gender')) {
            $gender = mb_strtoupper(mb_substr($values['gender'], 0, 1));
            in_array($gender, ['L', 'P'], true) ? $attributes['gender'] = $gender : $errors[] = 'Jenis kelamin harus L atau P.';
        }

        foreach (['branch' => [Branch::class, 'branch_id', 'Cabang', 'menu Cabang & Lokasi'], 'department' => [Department::class, 'department_id', 'Departemen', 'menu Departemen & Bagian'], 'position' => [Position::class, 'position_id', 'Jabatan', 'menu Jabatan'], 'shift' => [Shift::class, 'shift_id', 'Shift', 'menu Shift & Jam Kerja']] as $key => [$model, $column, $label, $menu]) {
            if ($set($key)) {
                $id = $this->lookup($model, $values[$key]);
                $id !== null ? $attributes[$column] = $id : $errors[] = "{$label} \"{$values[$key]}\" tidak ada di {$menu}.";
            }
        }

        if ($set('employment_type')) {
            $type = match (preg_replace('/[^a-z]/', '', mb_strtolower($values['employment_type']))) {
                'tetap', 'pkwtt', 'permanent' => EmploymentType::Permanent,
                'kontrak', 'pkwt', 'contract' => EmploymentType::Contract,
                'harianlepas', 'hl', 'harian' => EmploymentType::DailyWorker,
                default => null,
            };
            $type !== null ? $attributes['employment_type'] = $type : $errors[] = 'Status kerja harus Tetap, Kontrak, atau Harian Lepas.';
        } elseif ($isNew) {
            $attributes['employment_type'] = EmploymentType::Permanent;
        }

        if ($set('attendance_mode')) {
            $mode = match (preg_replace('/[^a-z]/', '', mb_strtolower($values['attendance_mode']))) {
                'mesin', 'mesinabsensi', 'mesinabsensikantor' => AttendanceMode::Machine,
                'lapangan', 'gps', 'lapangangps', 'gpsaplikasi', 'gpsaplikasilapangan' => AttendanceMode::Field,
                'mesingps', 'gpsmesin', 'mesindangps', 'keduanya' => AttendanceMode::MachineAndGps,
                default => null,
            };
            $mode !== null ? $attributes['attendance_mode'] = $mode : $errors[] = 'Cara absen harus Mesin, Lapangan, atau Mesin + GPS.';
        }

        foreach (['birth_date' => 'Tanggal lahir', 'join_date' => 'Tanggal masuk', 'contract_end_date' => 'Akhir kontrak'] as $key => $label) {
            if ($set($key)) {
                $date = $this->date($values[$key]);
                $date !== null ? $attributes[$key] = $date : $errors[] = "{$label} \"{$values[$key]}\" bukan tanggal yang benar. Contoh: 17/08/2024.";
            }
        }

        $pin = $set('machine_pin') ? $values['machine_pin'] : ($isNew ? $values['nik'] : null);

        if ($pin !== null) {
            $taken = Employee::withTrashed()->where('machine_pin', $pin)->when(! $isNew, fn ($query) => $query->whereKeyNot($employee->id))->exists();
            $inFile = collect($records)
                ->reject(fn (array $record): bool => mb_strtoupper($record['values']['nik']) === mb_strtoupper($values['nik']))
                ->contains(fn (array $record): bool => (($record['values']['machine_pin'] ?? '') !== '' ? $record['values']['machine_pin'] : $record['values']['nik']) === $pin);
            $taken || $inFile ? $errors[] = "PIN mesin {$pin} sudah dipakai karyawan lain." : $attributes['machine_pin'] = $pin;
        }

        if ($set('is_active')) {
            $active = $this->boolean($values['is_active']);
            $active !== null ? $attributes['is_active'] = $active : $errors[] = 'Aktif harus Ya atau Tidak.';
        }

        if ($set('supervisor')) {
            $supervisor = mb_strtoupper($values['supervisor']);

            if ($supervisor === mb_strtoupper($values['nik'])) {
                $errors[] = 'Atasan tidak boleh dirinya sendiri.';
            } elseif (! in_array($supervisor, $fileNiks, true) && ! Employee::query()->where('nik', $values['supervisor'])->exists()) {
                $errors[] = "NIK atasan {$values['supervisor']} tidak ditemukan di data karyawan maupun di file.";
            }
        }

        return [['attributes' => $attributes, 'supervisor' => $values['supervisor'] ?? ''], $errors, $isNew ? 'baru' : 'ubah'];
    }

    /**
     * @param  array<string, string>  $values
     * @return array{0: array<string, mixed>, 1: list<string>, 2: string}
     */
    private function checkPayroll(array $values, ?Employee $employee, User $actor): array
    {
        if ($employee === null) {
            return [[], ["NIK {$values['nik']} belum ada di Data Karyawan. Impor data karyawan dulu."], 'ubah'];
        }

        if ($employee->id === $actor->employee?->id) {
            return [[], ['Data gaji Anda sendiri tidak bisa diubah oleh Anda. Minta Direksi lain.'], 'ubah'];
        }

        $errors = [];
        $attributes = [];

        foreach (['base_salary' => 'Gaji pokok', 'daily_wage' => 'Upah harian', 'fixed_allowance' => 'Tunjangan tetap', 'overtime_hourly_rate' => 'Tarif lembur per jam'] as $key => $label) {
            if (($values[$key] ?? '') !== '') {
                $amount = $this->money($values[$key]);
                $amount !== null ? $attributes[$key] = $amount : $errors[] = "{$label} \"{$values[$key]}\" bukan angka.";
            }
        }

        if (($values['ptkp_status'] ?? '') !== '') {
            $status = PtkpStatus::tryFrom(mb_strtoupper(str_replace(' ', '', $values['ptkp_status'])));
            $status !== null ? $attributes['ptkp_status'] = $status : $errors[] = 'Status PTKP harus TK/0–TK/3 atau K/0–K/3.';
        }

        if (($values['tax_method'] ?? '') !== '') {
            $method = match (mb_strtolower($values['tax_method'])) {
                'ter' => TaxMethod::Ter, 'manual' => TaxMethod::Manual, 'tanpa', 'tidak', 'none' => TaxMethod::None, default => null,
            };
            $method !== null ? $attributes['tax_method'] = $method : $errors[] = 'Metode pajak harus TER, Manual, atau Tanpa.';
        }

        foreach (['bpjs_health' => 'BPJS Kesehatan', 'bpjs_employment' => 'BPJS Ketenagakerjaan', 'bpjs_pension' => 'BPJS Pensiun', 'is_included' => 'Ikut penggajian'] as $key => $label) {
            if (($values[$key] ?? '') !== '') {
                $flag = $this->boolean($values[$key]);
                $flag !== null ? $attributes[$key] = $flag : $errors[] = "{$label} harus Ya atau Tidak.";
            }
        }

        foreach (['npwp' => 30, 'bank_account_number' => 30, 'bank_account_name' => 255] as $key => $max) {
            if (($values[$key] ?? '') !== '') {
                $attributes[$key] = mb_substr($values[$key], 0, $max);
            }
        }

        if (isset($attributes['bank_account_number']) && ! preg_match('/^[0-9]+$/', $attributes['bank_account_number'])) {
            $errors[] = 'No rekening hanya boleh angka.';
        }

        return [['employee_id' => $employee->id, 'attributes' => $attributes], $errors, $employee->payrollProfile === null ? 'baru' : 'ubah'];
    }

    /**
     * @param  array<string, string>  $values
     * @return array{0: array<string, mixed>, 1: list<string>, 2: string}
     */
    private function checkLeaveBalance(array $values, ?Employee $employee): array
    {
        if ($employee === null) {
            return [[], ["NIK {$values['nik']} belum ada di Data Karyawan. Impor data karyawan dulu."], 'ubah'];
        }

        $errors = [];
        $year = ($values['year'] ?? '') !== '' ? (int) $values['year'] : (int) now()->year;

        if ($year < 2000 || $year > 2100) {
            $errors[] = 'Tahun tidak valid.';
        }

        $existing = LeaveBalance::query()->where('employee_id', $employee->id)->where('year', $year)->first();
        $attributes = [];

        foreach (['entitled_days' => 'Jatah', 'carried_over_days' => 'Sisa tahun lalu', 'used_days' => 'Sudah dipakai'] as $key => $label) {
            if (($values[$key] ?? '') !== '') {
                $days = str_replace(',', '.', $values[$key]);
                is_numeric($days) && (float) $days >= 0 && (float) $days <= 366 ? $attributes[$key] = (float) $days : $errors[] = "{$label} harus angka hari (0–366).";
            } elseif ($key === 'entitled_days' && $existing === null) {
                $errors[] = 'Jatah wajib diisi untuk saldo cuti baru.';
            }
        }

        return [['employee_id' => $employee->id, 'year' => $year, 'attributes' => $attributes], $errors, $existing === null ? 'baru' : 'ubah'];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveEmployee(array $data): void
    {
        $employee = Employee::query()->firstOrNew(['nik' => $data['attributes']['nik']]);
        $employee->fill($data['attributes']);
        $employee->save();
    }

    /**
     * Mencari ID berdasarkan nama (atau kode) tanpa membedakan huruf besar/kecil dan spasi berlebih.
     *
     * @param  class-string<Branch|Department|Position|Shift>  $model
     */
    private function lookup(string $model, string $value): ?int
    {
        $this->lookups[$model] ??= $model::query()->get()->flatMap(function ($record): array {
            $keys = [$this->key($record->name) => $record->id];

            if (isset($record->code) && $record->code !== '') {
                $keys[$this->key((string) $record->code)] = $record->id;
            }

            return $keys;
        });

        return $this->lookups[$model]->get($this->key($value));
    }

    private function key(string $value): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($value))) ?? '';
    }

    private function date(string $value): ?string
    {
        if (is_numeric($value) && (float) $value > 1000 && (float) $value < 80000) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value)->toDateString();
        }

        foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y', '!d.m.Y', '!j/n/Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat($format, $value);
            } catch (Throwable) {
                continue;
            }

            if ($date !== null && $date->format(ltrim($format, '!')) === $value && $date->year >= 1940 && $date->year <= 2100) {
                return $date->toDateString();
            }
        }

        return null;
    }

    private function money(string $value): ?int
    {
        $clean = preg_replace('/[^0-9,.\-]/', '', $value) ?? '';
        $clean = preg_replace('/[.,]00$/', '', $clean) ?? $clean;
        $clean = str_replace(['.', ','], '', $clean);

        return preg_match('/^[0-9]+$/', $clean) ? (int) $clean : null;
    }

    private function boolean(string $value): ?bool
    {
        return match (mb_strtolower(trim($value))) {
            'ya', 'y', 'yes', '1', 'aktif', 'true', 'iya' => true,
            'tidak', 't', 'no', '0', 'nonaktif', 'false', 'tdk' => false,
            default => null,
        };
    }
}
