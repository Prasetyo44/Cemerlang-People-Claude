<?php

namespace App\Filament\Resources\EmploymentContracts\Pages;

use App\Filament\Resources\EmploymentContracts\EmploymentContractResource;
use App\Models\Setting;
use App\Models\User;
use App\Services\EmploymentContractService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListEmploymentContracts extends ListRecords
{
    protected static string $resource = EmploymentContractResource::class;

    protected function getHeaderActions(): array
    {
        $isOwner = fn (): bool => (bool) auth()->user()?->isSystemOwner();

        return [
            Action::make('templates')->label('Isi template kontrak')->icon(Heroicon::OutlinedDocumentText)->color('gray')
                ->visible(fn (): bool => EmploymentContractService::canManage(auth()->user()) || auth()->user()?->hasRole(User::ROLE_DIRECTOR))
                ->modalWidth('5xl')
                ->modalDescription(fn (): string => ($isOwner() ? '' : 'Hanya bisa dilihat; perubahan template dilakukan Tim IT. ')
                    .'Isian otomatis: '.implode(', ', array_keys(EmploymentContractService::PLACEHOLDERS)).'. Perubahan hanya berlaku untuk kontrak yang ditandatangani Direksi setelah ini.')
                ->fillForm(fn (): array => [
                    'pkwt' => Setting::get('contracts.template_pkwt'),
                    'pkwtt' => Setting::get('contracts.template_pkwtt'),
                ])
                ->disabledForm(fn (): bool => ! $isOwner())
                ->modalSubmitAction(fn (Action $action) => $isOwner() ? $action : false)
                ->schema([
                    Textarea::make('pkwt')->label('Template PKWT (kontrak)')->rows(16)->required()->maxLength(20000),
                    Textarea::make('pkwtt')->label('Template PKWTT (karyawan tetap)')->rows(16)->required()->maxLength(20000),
                ])
                ->action(function (array $data) use ($isOwner): void {
                    abort_unless($isOwner(), 403);
                    Setting::put('contracts.template_pkwt', trim($data['pkwt']));
                    Setting::put('contracts.template_pkwtt', trim($data['pkwtt']));
                    Notification::make()->title('Template kontrak disimpan')->success()->send();
                }),
            EmploymentContractResource::createAction(),
        ];
    }
}
