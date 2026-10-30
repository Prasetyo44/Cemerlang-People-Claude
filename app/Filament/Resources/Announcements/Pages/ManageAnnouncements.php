<?php

namespace App\Filament\Resources\Announcements\Pages;

use App\Filament\Resources\Announcements\AnnouncementResource;
use App\Models\Announcement;
use App\Services\AnnouncementService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Arr;

class ManageAnnouncements extends ManageRecords
{
    protected static string $resource = AnnouncementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Buat pengumuman')
                ->modalWidth('2xl')
                ->using(fn (array $data, AnnouncementService $service): Announcement => $service->create(
                    Arr::except($data, 'publish_now'),
                    auth()->user(),
                    (bool) ($data['publish_now'] ?? true),
                )),
        ];
    }
}
