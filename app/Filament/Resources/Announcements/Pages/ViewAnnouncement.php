<?php

namespace App\Filament\Resources\Announcements\Pages;

use App\Filament\Resources\Announcements\AnnouncementResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewAnnouncement extends ViewRecord
{
    protected static string $resource = AnnouncementResource::class;

    public function getTitle(): string
    {
        return 'Pengumuman';
    }

    protected function getHeaderActions(): array
    {
        return [
            AnnouncementResource::publishAction(),
            EditAction::make(),
        ];
    }
}
