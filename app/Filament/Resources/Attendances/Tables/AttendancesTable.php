<?php

namespace App\Filament\Resources\Attendances\Tables;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AttendancesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('work_date')->label('Tanggal')->date('D, d M Y')->sortable(),
                TextColumn::make('employee.nik')->label('NIK')->searchable(),
                TextColumn::make('employee.name')->label('Karyawan')->searchable()
                    ->description(fn (Attendance $record): ?string => $record->employee->department?->name),
                TextColumn::make('check_in_at')->label('Masuk')->time('H:i')->placeholder('-')
                    ->description(fn (Attendance $record): ?string => $record->check_in_source?->getLabel()),
                TextColumn::make('check_out_at')->label('Pulang')->time('H:i')->placeholder('-')
                    ->description(fn (Attendance $record): ?string => $record->check_out_at !== null && ! $record->check_out_at->isSameDay($record->work_date) ? 'hari berikutnya' : $record->check_out_source?->getLabel()),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('late_minutes')->label('Telat')->formatStateUsing(fn (int $state): string => $state > 0 ? $state.' mnt' : '-'),
                TextColumn::make('location')->label('Lokasi GPS')
                    ->state(fn (Attendance $record): ?string => $record->check_in_latitude !== null ? 'Lihat peta' : null)
                    ->url(fn (Attendance $record): ?string => $record->check_in_latitude !== null ? "https://www.google.com/maps?q={$record->check_in_latitude},{$record->check_in_longitude}" : null, shouldOpenInNewTab: true)
                    ->placeholder('-')
                    ->toggleable(),
                IconColumn::make('is_locked')->label('Dikunci HRD')->boolean()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal')->default(now()->startOfMonth()),
                        DatePicker::make('until')->label('Sampai tanggal')->default(now()),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('work_date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('work_date', '<=', $date))),
                SelectFilter::make('status')->label('Status')->options(AttendanceStatus::class)->multiple(),
                SelectFilter::make('department')->label('Departemen')
                    ->relationship('employee.department', 'name')
                    ->preload(),
                SelectFilter::make('employee')->label('Karyawan')->relationship('employee', 'name')->searchable(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->label('Koreksi'),
            ]);
    }
}
