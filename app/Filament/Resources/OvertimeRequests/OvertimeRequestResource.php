<?php

namespace App\Filament\Resources\OvertimeRequests;

use App\Filament\Resources\OvertimeRequests\Pages\CreateOvertimeRequest;
use App\Filament\Resources\OvertimeRequests\Pages\ListOvertimeRequests;
use App\Filament\Resources\OvertimeRequests\Pages\ViewOvertimeRequest;
use App\Filament\Resources\OvertimeRequests\Schemas\OvertimeRequestInfolist;
use App\Filament\Resources\OvertimeRequests\Tables\OvertimeRequestsTable;
use App\Models\OvertimeRequest;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class OvertimeRequestResource extends Resource
{
    protected static ?string $model = OvertimeRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMoon;

    protected static string|UnitEnum|null $navigationGroup = 'Pengajuan';

    protected static ?string $modelLabel = 'SPL lembur';

    protected static ?string $pluralModelLabel = 'Lembur (SPL)';

    protected static ?string $slug = 'lembur';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'code';

    public static function infolist(Schema $schema): Schema
    {
        return OvertimeRequestInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OvertimeRequestsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOvertimeRequests::route('/'),
            'create' => CreateOvertimeRequest::route('/ajukan'),
            'view' => ViewOvertimeRequest::route('/{record}'),
        ];
    }

    /**
     * HRD melihat semua SPL. Lainnya melihat SPL yang diajukan/diikuti dirinya atau bawahannya, dan yang pernah/sedang mereka setujui.
     */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['requester', 'department'])->withCount('participants');

        if ($user?->isHrd()) {
            return $query;
        }

        $visible = $user?->visibleEmployeeIds() ?? [];
        $employeeId = $user?->employee?->id;
        $roles = $user?->getRoleNames()->all() ?? [];

        return $query->where(fn (Builder $query) => $query
            ->whereIn('requester_employee_id', $visible)
            ->orWhereHas('participants', fn (Builder $participants) => $participants->whereIn('employee_id', $visible))
            ->orWhereHas('approvalSteps', fn (Builder $steps) => $steps
                ->where('approver_employee_id', $employeeId)
                ->orWhereIn('approver_role', $roles)));
    }
}
