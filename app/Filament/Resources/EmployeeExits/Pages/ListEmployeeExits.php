<?php

namespace App\Filament\Resources\EmployeeExits\Pages;

use App\Enums\ExitStatus;
use App\Filament\Resources\EmployeeExits\EmployeeExitResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListEmployeeExits extends ListRecords
{
    protected static string $resource = EmployeeExitResource::class;

    protected function getHeaderActions(): array
    {
        return EmployeeExitResource::listActions();
    }

    public function getTabs(): array
    {
        return [
            'proses' => Tab::make('Dalam proses')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [ExitStatus::Submitted, ExitStatus::Processing])),
            'selesai' => Tab::make('Selesai')->modifyQueryUsing(fn (Builder $query) => $query->where('status', ExitStatus::Completed)),
            'semua' => Tab::make('Semua'),
        ];
    }
}
