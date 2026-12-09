<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Announcements\AnnouncementResource;
use App\Models\Announcement;
use App\Services\MenuAccess;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Pengumuman yang sedang tayang untuk pengguna, tampil di beranda semua orang selama ada isinya.
 */
class LatestAnnouncementsWidget extends TableWidget
{
    protected static ?int $sort = -1;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return MenuAccess::allows(auth()->user(), 'announcements') && Announcement::query()->visibleTo(auth()->user()?->employee)->exists();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Pengumuman terbaru')
            ->query(fn (): Builder => Announcement::query()->visibleTo(auth()->user()?->employee))
            ->paginated([3])
            ->columns([
                IconColumn::make('is_pinned')->label('')->icon(fn (bool $state): string => $state ? 'heroicon-s-bookmark' : 'heroicon-o-megaphone')
                    ->color(fn (bool $state): string => $state ? 'warning' : 'primary')->width('1%'),
                TextColumn::make('title')->label('Judul')->weight('medium')->wrap()
                    ->description(fn (Announcement $record): string => Str::limit($record->body, 140)),
                TextColumn::make('published_at')->label('Terbit')->since(),
            ])
            ->recordUrl(fn (Announcement $record): string => AnnouncementResource::getUrl('view', ['record' => $record]));
    }
}
