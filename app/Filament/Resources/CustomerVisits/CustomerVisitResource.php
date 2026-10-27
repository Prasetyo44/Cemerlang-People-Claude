<?php

namespace App\Filament\Resources\CustomerVisits;

use App\Filament\Resources\CustomerVisits\Pages\ListCustomerVisits;
use App\Filament\Resources\CustomerVisits\Pages\ViewCustomerVisit;
use App\Filament\Resources\CustomerVisits\Schemas\CustomerVisitInfolist;
use App\Filament\Resources\CustomerVisits\Tables\CustomerVisitsTable;
use App\Models\CustomerVisit;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CustomerVisitResource extends Resource
{
    protected static ?string $model = CustomerVisit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Lapangan';

    protected static ?string $modelLabel = 'kunjungan';

    protected static ?string $pluralModelLabel = 'Laporan Kunjungan';

    protected static ?string $navigationLabel = 'Kunjungan';

    protected static ?string $slug = 'kunjungan';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'customer_name';

    public static function infolist(Schema $schema): Schema
    {
        return CustomerVisitInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CustomerVisitsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomerVisits::route('/'),
            'view' => ViewCustomerVisit::route('/{record}'),
        ];
    }

    /**
     * HRD dan Direksi melihat semua kunjungan. Lainnya melihat milik sendiri dan bawahan berjenjang.
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['employee.department', 'photo']);

        if ($user?->isHrd() || $user?->hasRole(User::ROLE_DIRECTOR)) {
            return $query;
        }

        return $query->whereIn('employee_id', $user?->visibleEmployeeIds() ?? []);
    }
}
