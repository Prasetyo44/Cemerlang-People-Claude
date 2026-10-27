<?php

namespace App\Filament\Resources\ApprovalRules;

use App\Filament\Resources\ApprovalRules\Pages\CreateApprovalRule;
use App\Filament\Resources\ApprovalRules\Pages\EditApprovalRule;
use App\Filament\Resources\ApprovalRules\Pages\ListApprovalRules;
use App\Filament\Resources\ApprovalRules\Pages\ViewApprovalRule;
use App\Filament\Resources\ApprovalRules\Schemas\ApprovalRuleForm;
use App\Filament\Resources\ApprovalRules\Schemas\ApprovalRuleInfolist;
use App\Filament\Resources\ApprovalRules\Tables\ApprovalRulesTable;
use App\Models\ApprovalRule;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ApprovalRuleResource extends Resource
{
    protected static ?string $model = ApprovalRule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $modelLabel = 'aturan approval';

    protected static ?string $pluralModelLabel = 'Alur Approval';

    protected static ?string $slug = 'alur-approval';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return ApprovalRuleForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ApprovalRuleInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ApprovalRulesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApprovalRules::route('/'),
            'create' => CreateApprovalRule::route('/create'),
            'view' => ViewApprovalRule::route('/{record}'),
            'edit' => EditApprovalRule::route('/{record}/edit'),
        ];
    }
}
