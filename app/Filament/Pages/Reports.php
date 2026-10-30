<?php

namespace App\Filament\Pages;

use App\Exceptions\BusinessRuleException;
use App\Models\Department;
use App\Models\User;
use App\Services\MenuAccess;
use App\Services\ReportExport;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Unduh laporan Excel: kehadiran, cuti, lembur, reimbursement. HRD dan Direksi melihat semua laporan,
 * Finance hanya lembur dan reimbursement (bahan pembayaran).
 *
 * @property-read Schema $form
 */
class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?string $slug = 'laporan';

    protected static ?string $navigationLabel = 'Laporan';

    protected static ?string $title = 'Laporan Excel';

    protected static ?int $navigationSort = 2;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return self::allowedReports() !== [] && MenuAccess::allows(auth()->user(), 'reports');
    }

    /**
     * @return array<string, string>
     */
    public static function allowedReports(): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        if ($user === null) {
            return [];
        }

        if ($user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR)) {
            return ReportExport::labels();
        }

        if ($user->hasRole(User::ROLE_FINANCE)) {
            return array_intersect_key(ReportExport::labels(), array_flip([ReportExport::OVERTIME, ReportExport::REIMBURSEMENT]));
        }

        return [];
    }

    public function mount(): void
    {
        $this->form->fill([
            'report' => array_key_first(self::allowedReports()),
            'start' => today()->startOfMonth()->toDateString(),
            'end' => today()->endOfMonth()->toDateString(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Pilih laporan')
                    ->description('File Excel langsung terunduh dan bisa dibuka di Excel, Google Sheets, atau WPS.')
                    ->schema([
                        Radio::make('report')->label('Jenis laporan')->options(self::allowedReports())->required()
                            ->descriptions([
                                ReportExport::ATTENDANCE => 'Kode H/T/C/I/S/D/A/L per tanggal per karyawan, ditambah detail jam masuk dan pulang.',
                                ReportExport::LEAVE => 'Semua cuti, izin, sakit, dan dinas luar di periode ini, serta saldo cuti setiap karyawan.',
                                ReportExport::OVERTIME => 'SPL yang disetujui: jam dibayar dan uang makan, per karyawan dan rinciannya.',
                                ReportExport::REIMBURSEMENT => 'Pengajuan reimbursement beserta status pembayaran dan rincian notanya.',
                                ReportExport::SECURITY => 'Giliran jaga petugas vendor: jam masuk/pulang, lama jaga, dan keterlambatan. Bahan cek tagihan vendor.',
                            ]),
                        Grid::make(3)->schema([
                            DatePicker::make('start')->label('Dari tanggal')->required(),
                            DatePicker::make('end')->label('Sampai tanggal')->required()->afterOrEqual('start'),
                            Select::make('department_id')->label('Departemen')->placeholder('Semua departemen')
                                ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
                        ]),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('download')
                ->footer([
                    Actions::make([Action::make('download')->label('Unduh Excel')->icon(Heroicon::OutlinedArrowDownTray)->submit('download')]),
                ]),
        ]);
    }

    public function download(ReportExport $export): BinaryFileResponse
    {
        $data = $this->form->getState();
        abort_unless(array_key_exists($data['report'], self::allowedReports()), 403);

        $start = CarbonImmutable::parse($data['start']);
        $end = CarbonImmutable::parse($data['end']);

        if ($start->diffInDays($end) > 366) {
            throw new BusinessRuleException('Rentang laporan maksimal satu tahun.');
        }

        $departmentId = filled($data['department_id'] ?? null) ? (int) $data['department_id'] : null;

        return response()->download($export->write($data['report'], $start, $end, $departmentId), $export->fileName($data['report'], $start, $end), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }
}
