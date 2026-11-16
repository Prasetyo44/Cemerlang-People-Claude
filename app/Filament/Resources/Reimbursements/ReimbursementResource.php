<?php

namespace App\Filament\Resources\Reimbursements;

use App\Filament\Resources\Reimbursements\Pages\CreateReimbursement;
use App\Filament\Resources\Reimbursements\Pages\ListReimbursements;
use App\Filament\Resources\Reimbursements\Pages\ViewReimbursement;
use App\Filament\Resources\Reimbursements\Schemas\ReimbursementInfolist;
use App\Filament\Resources\Reimbursements\Tables\ReimbursementsTable;
use App\Models\Reimbursement;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ReimbursementResource extends Resource
{
    protected static ?string $model = Reimbursement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Pengajuan';

    protected static ?string $modelLabel = 'reimbursement';

    protected static ?string $pluralModelLabel = 'Reimbursement';

    protected static ?string $slug = 'reimbursement';

    protected static ?int $navigationSort = 50;

    protected static ?string $recordTitleAttribute = 'code';

    public static function infolist(Schema $schema): Schema
    {
        return ReimbursementInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ReimbursementsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReimbursements::route('/'),
            'create' => CreateReimbursement::route('/ajukan'),
            'view' => ViewReimbursement::route('/{record}'),
        ];
    }

    /**
     * HRD, Direksi, dan Finance melihat semua. Lainnya melihat milik sendiri, bawahan, dan yang pernah/sedang mereka setujui.
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['employee.department'])->withCount('items');

        if ($user?->isHrd() || $user?->hasAnyRole([User::ROLE_FINANCE, User::ROLE_DIRECTOR])) {
            return $query;
        }

        $employeeId = $user?->employee?->id;
        $roles = $user?->getRoleNames()->all() ?? [];

        return $query->where(fn (Builder $query) => $query
            ->whereIn('employee_id', $user?->visibleEmployeeIds() ?? [])
            ->orWhereHas('approvalSteps', fn (Builder $steps) => $steps
                ->where('approver_employee_id', $employeeId)
                ->orWhereIn('approver_role', $roles)));
    }
}
