<?php

namespace App\Filament\Pages;

use App\Enums\OvertimeTiming;
use App\Enums\RequestStatus;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Models\OvertimeParticipant;
use App\Models\User;
use App\Services\MenuAccess;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Rekap lembur per karyawan dari SPL yang disetujui, untuk HRD dan Direksi (bahan payroll).
 */
class OvertimeRecap extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Pengajuan';

    protected static ?string $slug = 'rekap-lembur';

    protected static ?string $navigationLabel = 'Rekap Lembur';

    protected static ?string $title = 'Rekap Lembur';

    protected static ?int $navigationSort = 40;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && ($user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR)) && MenuAccess::allows($user, 'overtime');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => OvertimeParticipant::query()
                ->join('overtime_requests', 'overtime_requests.id', '=', 'overtime_participants.overtime_request_id')
                ->where('overtime_requests.status', RequestStatus::Approved)
                ->whereNull('overtime_requests.deleted_at')
                ->select('overtime_participants.*', 'overtime_requests.work_date', 'overtime_requests.timing', 'overtime_requests.code')
                ->with(['employee.department', 'overtimeRequest']))
            ->defaultSort('overtime_requests.work_date', 'desc')
            ->groups([
                Group::make('employee.name')->label('Karyawan')->collapsible(),
            ])
            ->defaultGroup('employee.name')
            ->columns([
                TextColumn::make('employee.nik')->label('NIK'),
                TextColumn::make('employee.name')->label('Nama')->searchable(),
                TextColumn::make('employee.department.name')->label('Departemen'),
                TextColumn::make('work_date')->label('Tanggal')->date('d M Y'),
                TextColumn::make('timing')->label('Jenis')
                    ->formatStateUsing(fn (string $state): string => OvertimeTiming::from($state)->getLabel()),
                TextColumn::make('code')->label('SPL')
                    ->url(fn (OvertimeParticipant $record): string => OvertimeRequestResource::getUrl('view', ['record' => $record->overtime_request_id])),
                TextColumn::make('actual_minutes')->label('Menit')->summarize(Sum::make()->label('')),
                TextColumn::make('paid_hours')->label('Jam')->summarize(Sum::make()->label('')),
                TextColumn::make('multiplier')->label('Kali')->formatStateUsing(fn ($state): string => '×'.rtrim(rtrim((string) $state, '0'), '.')),
                TextColumn::make('meal_allowance')->label('Uang makan')->money('IDR', locale: 'id', decimalPlaces: 0)->summarize(Sum::make()->label('')->money('IDR', locale: 'id', decimalPlaces: 0)),
                TextColumn::make('calculation_note')->label('Catatan')->placeholder('-')->color('warning'),
            ])
            ->filters([
                SelectFilter::make('month')->label('Bulan')
                    ->options(fn (): array => collect(range(0, 11))->mapWithKeys(fn (int $back): array => [
                        now()->startOfMonth()->subMonths($back)->format('Y-m') => now()->startOfMonth()->subMonths($back)->translatedFormat('F Y'),
                    ])->all())
                    ->default(now()->format('Y-m'))
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $query, string $month) => $query
                        ->whereDate('overtime_requests.work_date', '>=', $month.'-01')
                        ->whereDate('overtime_requests.work_date', '<=', date('Y-m-t', strtotime($month.'-01'))))),
                SelectFilter::make('department')->label('Departemen')
                    ->relationship('employee.department', 'name')
                    ->preload(),
            ]);
    }
}
