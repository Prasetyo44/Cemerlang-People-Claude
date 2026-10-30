<?php

namespace App\Filament\Resources\Candidates\Pages;

use App\Enums\CandidateStage;
use App\Filament\Resources\Candidates\CandidateResource;
use App\Models\Candidate;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListCandidates extends ListRecords
{
    protected static string $resource = CandidateResource::class;

    protected function getHeaderActions(): array
    {
        return [CandidateResource::registerAction()];
    }

    public function getTabs(): array
    {
        $open = fn (Builder $query) => $query->whereNotIn('stage', [CandidateStage::Hired, CandidateStage::Rejected]);

        return [
            'proses' => Tab::make('Dalam proses')->modifyQueryUsing($open)->badge(fn (): int => $open(Candidate::query())->count()),
            'diterima' => Tab::make('Diterima')->modifyQueryUsing(fn (Builder $query) => $query->where('stage', CandidateStage::Hired)),
            'ditolak' => Tab::make('Ditolak')->modifyQueryUsing(fn (Builder $query) => $query->where('stage', CandidateStage::Rejected)),
            'semua' => Tab::make('Semua'),
        ];
    }
}
