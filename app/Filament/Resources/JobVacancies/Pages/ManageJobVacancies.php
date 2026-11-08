<?php

namespace App\Filament\Resources\JobVacancies\Pages;

use App\Filament\Resources\JobVacancies\JobVacancyResource;
use App\Services\RecruitmentService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageJobVacancies extends ManageRecords
{
    protected static string $resource = JobVacancyResource::class;

    public function getSubheading(): string
    {
        return 'Lowongan yang dibuka tampil di halaman karir: '.route('careers.index').'. Bagikan tautan ini ke media sosial, grup WhatsApp, atau situs lowongan. Lamaran masuk ke menu Rekrutmen.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('careerPage')->label('Buka halaman karir')->icon(Heroicon::OutlinedGlobeAlt)->color('gray')
                ->url(route('careers.index'), shouldOpenInNewTab: true),
            Action::make('careerSettings')->label('Atur halaman karir')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                ->fillForm(fn (): array => RecruitmentService::careerSettings())
                ->schema([
                    Toggle::make('is_open')->label('Halaman karir dibuka')->helperText('Bila dimatikan, semua lowongan tidak bisa dilamar.'),
                    TextInput::make('title')->label('Judul halaman')->maxLength(120),
                    Textarea::make('intro')->label('Kalimat pembuka')->rows(3)->maxLength(1500),
                    Textarea::make('success_message')->label('Pesan setelah melamar')->rows(3)->maxLength(500),
                ])
                ->action(function (array $data, RecruitmentService $service): void {
                    $service->saveCareerSettings($data, auth()->user());
                    Notification::make()->title('Halaman karir diperbarui')->success()->send();
                }),
            CreateAction::make()->label('Buat lowongan')
                ->mutateDataUsing(fn (array $data): array => [...$data, 'created_by_user_id' => auth()->id()]),
        ];
    }
}
