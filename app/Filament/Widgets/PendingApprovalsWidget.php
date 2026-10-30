<?php

namespace App\Filament\Widgets;

use App\Filament\Actions\DecisionActions;
use App\Filament\Pages\ApprovalInbox;
use App\Models\ApprovalStep;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lima pengajuan terlama yang menunggu keputusan pengguna, bisa langsung disetujui/ditolak dari beranda.
 */
class PendingApprovalsWidget extends TableWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return ApprovalInbox::pendingStepsFor(auth()->user())->exists();
    }

    public function table(Table $table): Table
    {
        $step = fn (ApprovalStep $record): ApprovalStep => $record;

        return $table
            ->heading('Menunggu persetujuan Anda')
            ->query(fn (): Builder => ApprovalInbox::pendingStepsFor(auth()->user())->with(['approvable', 'requester']))
            ->defaultSort('created_at')
            ->paginated(false)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->limit(5))
            ->columns([
                TextColumn::make('requester.name')->label('Pemohon')->weight('medium')->wrap()
                    ->description(fn (ApprovalStep $record): string => str($record->approvable->approvalSummary())->limit(80)),
                TextColumn::make('kind')->label('Jenis')->badge()->color('gray')
                    ->state(fn (ApprovalStep $record): string => $record->approvable->approvalKind()->getLabel())
                    ->description(fn (ApprovalStep $record): string => $record->created_at->diffForHumans()),
            ])
            ->recordActions([
                DecisionActions::approve($step)->iconButton(),
                DecisionActions::reject($step)->iconButton(),
                Action::make('detail')->label('Detail')->icon(Heroicon::OutlinedEye)->color('gray')->iconButton()
                    ->url(fn (ApprovalStep $record): string => $record->approvable->approvalUrl()),
            ])
            ->headerActions([
                Action::make('all')->label('Lihat semua')->link()->url(ApprovalInbox::getUrl()),
            ]);
    }
}
