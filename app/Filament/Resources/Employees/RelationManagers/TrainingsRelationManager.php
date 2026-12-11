<?php

namespace App\Filament\Resources\Employees\RelationManagers;

use App\Enums\TrainingStatus;
use App\Filament\Resources\Trainings\TrainingResource;
use App\Models\Employee;
use App\Models\TrainingParticipant;
use App\Models\User;
use App\Services\MenuAccess;
use App\Services\TrainingService;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Riwayat pelatihan satu karyawan beserta total jam pelatihan tahun ini.
 */
class TrainingsRelationManager extends RelationManager
{
    protected static string $relationship = 'trainingParticipations';

    protected static ?string $title = 'Pelatihan';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null
            && MenuAccess::allows($user, 'training')
            && TrainingService::canView($user)
            && ($user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR) || ($ownerRecord instanceof Employee && $user->canSeeEmployee($ownerRecord)));
    }

    public function table(Table $table): Table
    {
        /** @var Employee $employee */
        $employee = $this->getOwnerRecord();
        $year = (int) today()->format('Y');
        $hours = TrainingService::hoursInYear($employee, $year);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['training', 'certificate'])->whereHas('training', fn (Builder $training) => $training->where('status', '!=', TrainingStatus::Cancelled)))
            ->description('Total jam pelatihan '.$year.': '.rtrim(rtrim(number_format($hours, 1, ',', ''), '0'), ',').' jam')
            ->emptyStateHeading('Belum pernah ikut pelatihan')
            ->emptyStateIcon(Heroicon::OutlinedAcademicCap)
            ->columns([
                TextColumn::make('training.title')->label('Pelatihan')->weight('medium')->wrap()
                    ->description(fn (TrainingParticipant $record): string => $record->training->dateLabel().' · '.rtrim(rtrim(number_format($record->training->hours, 1, ',', ''), '0'), ',').' jam')
                    ->url(fn (TrainingParticipant $record): ?string => TrainingResource::canView($record->training) ? TrainingResource::getUrl('view', ['record' => $record->training]) : null),
                TextColumn::make('training.status')->label('Status')->badge(),
                TextColumn::make('attendance')->label('Hasil')->badge()
                    ->formatStateUsing(fn (TrainingParticipant $record): string => $record->resultLabel())
                    ->color(fn (TrainingParticipant $record): string => $record->passed === false ? 'danger' : $record->attendance->getColor()),
                TextColumn::make('certificate.expires_on')->label('Sertifikat')
                    ->state(fn (TrainingParticipant $record): ?string => match (true) {
                        $record->certificate === null => null,
                        $record->certificate->expires_on === null => 'Seumur hidup',
                        default => 's.d. '.$record->certificate->expires_on->translatedFormat('j M Y'),
                    })
                    ->placeholder('-'),
            ]);
    }
}
