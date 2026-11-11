<?php

namespace App\Filament\Resources\EmployeeRequests\Pages;

use App\Enums\RequestStatus;
use App\Filament\Actions\SubmitRequestActions;
use App\Filament\Pages\Concerns\HasFullPageSubmitForm;
use App\Filament\Resources\EmployeeRequests\EmployeeRequestResource;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\LeaveBalance;
use App\Services\EmployeeRequestService;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;

/**
 * Halaman pengajuan cuti / izin / sakit (dulu jendela kecil), dengan ringkasan sisa cuti di samping.
 *
 * @property-read Schema $form
 */
class CreateEmployeeRequest extends Page
{
    use HasFullPageSubmitForm;

    protected static string $resource = EmployeeRequestResource::class;

    protected static ?string $title = 'Ajukan cuti / izin / sakit';

    protected static ?string $breadcrumb = 'Ajukan';

    public static function canAccess(array $parameters = []): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->employee !== null || $user->isHrd());
    }

    public function getSubheading(): string
    {
        return 'Pengajuan dikirim ke atasan untuk disetujui. Status dan notifikasinya bisa dipantau di menu Semua Pengajuan.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(3)
            ->components([
                Section::make('Data pengajuan')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->columnSpan(['default' => 3, 'lg' => 2])
                    ->columns(2)
                    ->schema(SubmitRequestActions::absenceFields()),
                Section::make('Ringkasan')
                    ->icon(Heroicon::OutlinedInformationCircle)
                    ->columnSpan(['default' => 3, 'lg' => 1])
                    ->schema([
                        Text::make(fn (Get $get): string => 'Sisa cuti tahunan '.$this->year($get('start_date')))->color('gray'),
                        Text::make(fn (Get $get): string => $this->remainingLeaveLabel($get('employee_id'), $get('start_date')))
                            ->weight(FontWeight::Bold)->size('lg'),
                        Text::make('Sudah dikurangi pengajuan yang masih menunggu.')->color('gray')->size('xs'),
                        Text::make('Foto lampiran hanya untuk Sakit (Surat Keterangan Dokter). Cuti, izin, dinas luar, dan training cukup menulis alasan.')
                            ->color('gray'),
                    ]),
            ]);
    }

    protected function cancelUrl(): string
    {
        return EmployeeRequestResource::getUrl('index');
    }

    /**
     * Pelanggaran aturan (misalnya saldo cuti kurang) tampil sebagai notifikasi lewat penangan umum di AppServiceProvider.
     */
    public function submit(EmployeeRequestService $service): void
    {
        $request = SubmitRequestActions::submitAbsence($this->form->getState(), $service);
        $this->redirect(EmployeeRequestResource::getUrl('view', ['record' => $request]));
    }

    private function year(mixed $date): int
    {
        return filled($date) ? CarbonImmutable::parse($date)->year : today()->year;
    }

    /**
     * Dibaca tanpa membuat data saldo baru, supaya membuka halaman tidak mengubah apa pun.
     */
    private function remainingLeaveLabel(mixed $employeeId, mixed $startDate): string
    {
        $user = auth()->user();
        $employee = $user->isHrd() && filled($employeeId) ? Employee::query()->find($employeeId) : $user->employee;

        if ($employee === null) {
            return 'Pilih karyawan dulu';
        }

        $year = $this->year($startDate);
        $balance = LeaveBalance::query()->where('employee_id', $employee->id)->where('year', $year)->first();

        if ($balance === null) {
            return 'Belum diatur HRD';
        }

        $pendingDays = (float) EmployeeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', RequestStatus::Pending)
            ->whereHas('leaveType', fn ($query) => $query->where('deducts_balance', true))
            ->whereYear('start_date', $year)
            ->sum('days');

        return rtrim(rtrim(number_format($balance->remainingDays() - $pendingDays, 1, ',', ''), '0'), ',').' hari';
    }
}
