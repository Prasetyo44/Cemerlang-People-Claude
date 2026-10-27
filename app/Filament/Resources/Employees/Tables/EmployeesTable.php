<?php

namespace App\Filament\Resources\Employees\Tables;

use App\Enums\AttendanceMode;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class EmployeesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('nik')->label('NIK')->searchable()->sortable(),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('department.name')->label('Departemen')->sortable(),
                TextColumn::make('position.name')->label('Jabatan'),
                TextColumn::make('supervisor.name')->label('Atasan')->placeholder('-')->toggleable(),
                TextColumn::make('branch.name')->label('Cabang')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('attendance_mode')->label('Absen')->badge(),
                TextColumn::make('machine_pin')->label('ID mesin')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('user_id')->label('Akun')->boolean()->state(fn ($record): bool => $record->user_id !== null),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([
                SelectFilter::make('department_id')->label('Departemen')->relationship('department', 'name')->preload(),
                SelectFilter::make('branch_id')->label('Cabang')->relationship('branch', 'name')->preload(),
                SelectFilter::make('attendance_mode')->label('Cara absen')->options(AttendanceMode::class),
                TernaryFilter::make('is_active')->label('Aktif')->default(true),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }
}
