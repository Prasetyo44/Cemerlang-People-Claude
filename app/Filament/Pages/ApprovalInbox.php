<?php

namespace App\Filament\Pages;

use App\Enums\ApprovalStepStatus;
use App\Filament\Actions\DecisionActions;
use App\Models\ApprovalStep;
use App\Models\User;
use App\Services\FeatureSwitch;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Kotak masuk persetujuan: semua tahap yang menunggu keputusan pengguna, sebagai atasan atau lewat perannya.
 */
class ApprovalInbox extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = 'Pengajuan';

    protected static ?string $slug = 'kotak-approval';

    protected static ?string $navigationLabel = 'Perlu Persetujuan Saya';

    protected static ?string $title = 'Perlu Persetujuan Saya';

    protected static ?int $navigationSort = 10;

    public static function getNavigationBadge(): ?string
    {
        $count = self::pendingStepsFor(auth()->user())->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    /**
     * @return Builder<ApprovalStep>
     */
    public static function pendingStepsFor(?User $user): Builder
    {
        $employeeId = $user?->employee?->id;
        $roles = $user?->getRoleNames()->all() ?? [];

        return ApprovalStep::query()
            ->where('status', ApprovalStepStatus::Pending)
            ->where(fn (Builder $query) => $query
                ->where('approver_employee_id', $employeeId)
                ->orWhereIn('approver_role', $roles))
            ->when($employeeId !== null, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereNull('requester_employee_id')
                ->orWhere('requester_employee_id', '!=', $employeeId)))
            ->whereNotIn('approvable_type', FeatureSwitch::disabledMorphTypes());
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        $step = fn (ApprovalStep $record): ApprovalStep => $record;

        return $table
            ->query(fn (): Builder => self::pendingStepsFor(auth()->user())->with(['approvable', 'requester.department']))
            ->defaultSort('created_at')
            ->emptyStateHeading('Tidak ada yang menunggu persetujuan Anda')
            ->emptyStateDescription('Semua pengajuan sudah diproses. Pengajuan baru akan muncul di sini dan dikirim ke notifikasi.')
            ->emptyStateIcon(Heroicon::OutlinedCheckBadge)
            ->columns([
                TextColumn::make('approvable.code')->label('Nomor'),
                TextColumn::make('requester.name')->label('Pemohon')
                    ->description(fn (ApprovalStep $record): string => $record->requester?->department?->name ?? ''),
                TextColumn::make('kind')->label('Jenis')->badge()->color('gray')
                    ->state(fn (ApprovalStep $record): string => $record->approvable->approvalKind()->getLabel()),
                TextColumn::make('summary')->label('Ringkasan')->wrap()->limit(90)
                    ->state(fn (ApprovalStep $record): string => $record->approvable->approvalSummary()),
                TextColumn::make('label')->label('Tahap Anda'),
                TextColumn::make('created_at')->label('Masuk')->since(),
            ])
            ->recordActions([
                DecisionActions::approve($step),
                DecisionActions::reject($step),
                Action::make('detail')->label('Detail')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->url(fn (ApprovalStep $record): string => $record->approvable->approvalUrl()),
            ]);
    }
}
