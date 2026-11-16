<?php

namespace App\Filament\Resources\EmployeeRequests;

use App\Filament\Resources\EmployeeRequests\Pages\CreateEmployeeRequest;
use App\Filament\Resources\EmployeeRequests\Pages\ListEmployeeRequests;
use App\Filament\Resources\EmployeeRequests\Pages\ViewEmployeeRequest;
use App\Filament\Resources\EmployeeRequests\Schemas\EmployeeRequestInfolist;
use App\Filament\Resources\EmployeeRequests\Tables\EmployeeRequestsTable;
use App\Models\EmployeeRequest;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class EmployeeRequestResource extends Resource
{
    protected static ?string $model = EmployeeRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Pengajuan';

    protected static ?string $modelLabel = 'pengajuan';

    protected static ?string $pluralModelLabel = 'Semua Pengajuan';

    protected static ?string $slug = 'pengajuan';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'code';

    public static function infolist(Schema $schema): Schema
    {
        return EmployeeRequestInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EmployeeRequestsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployeeRequests::route('/'),
            'create' => CreateEmployeeRequest::route('/ajukan'),
            'view' => ViewEmployeeRequest::route('/{record}'),
        ];
    }

    /**
     * HRD melihat semua pengajuan. Lainnya melihat pengajuan sendiri, bawahan, dan yang pernah/sedang mereka setujui.
     */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['employee', 'leaveType', 'approvalSteps.approver']);

        if ($user?->isHrd()) {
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
