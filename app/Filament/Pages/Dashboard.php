<?php

namespace App\Filament\Pages;

use App\Filament\Actions\OvertimeActions;
use App\Filament\Actions\ReimbursementActions;
use App\Filament\Actions\SubmitRequestActions;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

/**
 * Beranda: sapaan, tombol pengajuan cepat, lalu ringkasan sesuai peran (pribadi, tim, persetujuan).
 */
class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Beranda';

    protected static ?string $navigationLabel = 'Beranda';

    public function getHeading(): string
    {
        $user = auth()->user();
        $name = Str::of($user->employee?->name ?? $user->name)->before(' ')->toString();

        return self::greeting(now()->hour).', '.$name;
    }

    public function getSubheading(): string
    {
        $employee = auth()->user()->employee;

        return collect([now()->translatedFormat('l, j F Y'), $employee?->position?->name, $employee?->department?->name])
            ->filter()
            ->implode(' · ');
    }

    public static function greeting(int $hour): string
    {
        return match (true) {
            $hour < 11 => 'Selamat pagi',
            $hour < 15 => 'Selamat siang',
            $hour < 18 => 'Selamat sore',
            default => 'Selamat malam',
        };
    }

    /**
     * @return int|array<string, int|null>
     */
    public function getColumns(): int|array
    {
        return ['default' => 1, 'lg' => 2];
    }

    protected function getHeaderActions(): array
    {
        return [
            SubmitRequestActions::absence()->label('Ajukan cuti / izin')->icon(Heroicon::OutlinedCalendarDays),
            OvertimeActions::submit()->icon(Heroicon::OutlinedClock)->color('gray'),
            ReimbursementActions::submit()->icon(Heroicon::OutlinedReceiptPercent)->color('gray'),
        ];
    }
}
