<?php

namespace App\Filament\Resources\Employees\RelationManagers;

use App\Filament\Resources\EmployeeMovements\EmployeeMovementResource;
use App\Models\EmployeeMovement;
use App\Models\User;
use App\Services\MenuAccess;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Riwayat mutasi, promosi, demosi, dan rotasi satu karyawan.
 */
class MovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'movements';

    protected static ?string $title = 'Riwayat jabatan';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && MenuAccess::allows($user, 'movements') && $user->can('viewAny', EmployeeMovement::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['fromPosition', 'toPosition', 'fromDepartment', 'toDepartment', 'fromBranch', 'toBranch', 'fromSupervisor', 'toSupervisor']))
            ->defaultSort('effective_date', 'desc')
            ->emptyStateHeading('Belum ada mutasi atau promosi')
            ->emptyStateIcon(Heroicon::OutlinedArrowsRightLeft)
            ->columns([
                TextColumn::make('type')->label('Jenis')->badge(),
                TextColumn::make('changes')->label('Perubahan')->state(fn (EmployeeMovement $record): array => $record->changes())->listWithLineBreaks()->wrap()
                    ->url(fn (EmployeeMovement $record): string => EmployeeMovementResource::getUrl('view', ['record' => $record])),
                TextColumn::make('effective_date')->label('Berlaku')->date('j M Y'),
                TextColumn::make('number')->label('Nomor SK')->placeholder('-'),
                TextColumn::make('status')->label('Status')->badge(),
            ]);
    }
}
