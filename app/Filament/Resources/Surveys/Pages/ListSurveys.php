<?php

namespace App\Filament\Resources\Surveys\Pages;

use App\Filament\Resources\Surveys\SurveyResource;
use App\Services\SurveyService;
use Filament\Resources\Pages\ListRecords;

class ListSurveys extends ListRecords
{
    protected static string $resource = SurveyResource::class;

    public function getSubheading(): ?string
    {
        return SurveyService::canSeeResults(auth()->user())
            ? 'Survei anonim: nama pengisi tidak disimpan bersama jawabannya. Rekap tampil bila pengisi minimal '.SurveyService::minResponses().' orang.'
            : 'Survei yang sedang dibuka untuk Anda. Jawaban Anda anonim.';
    }

    protected function getHeaderActions(): array
    {
        return [SurveyResource::createAction()];
    }
}
