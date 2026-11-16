<?php

namespace App\Filament\Resources\OvertimeRequests\Pages;

use App\Filament\Actions\OvertimeActions;
use App\Filament\Pages\Concerns\HasFullPageSubmitForm;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Services\OvertimeService;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;

/**
 * Halaman pengajuan SPL lembur (dulu jendela kecil), dengan ringkasan durasi dan jumlah peserta di samping.
 *
 * @property-read Schema $form
 */
class CreateOvertimeRequest extends Page
{
    use HasFullPageSubmitForm;

    protected static string $resource = OvertimeRequestResource::class;

    protected static ?string $title = 'Ajukan SPL lembur';

    protected static ?string $breadcrumb = 'Ajukan';

    public static function canAccess(array $parameters = []): bool
    {
        $user = auth()->user();

        return $user !== null && OvertimeActions::canSubmit($user);
    }

    public function getSubheading(): string
    {
        return 'Surat Perintah Lembur diajukan kepala bagian atau admin yang ditunjuk, lalu disetujui atasan sebelum lembur dimulai.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(3)
            ->components([
                Section::make('Rincian lembur')
                    ->icon(Heroicon::OutlinedClock)
                    ->columnSpan(['default' => 3, 'lg' => 2])
                    ->schema(OvertimeActions::submitFields()),
                Section::make('Ringkasan')
                    ->icon(Heroicon::OutlinedInformationCircle)
                    ->columnSpan(['default' => 3, 'lg' => 1])
                    ->schema([
                        Text::make('Lama lembur per orang')->color('gray'),
                        Text::make(fn (Get $get): string => $this->durationLabel($get('start_time'), $get('end_time'), $get('break_minutes')))
                            ->weight(FontWeight::Bold)->size('lg'),
                        Text::make('Karyawan yang lembur')->color('gray'),
                        Text::make(fn (Get $get): string => count((array) ($get('participant_ids') ?? [])).' orang')
                            ->weight(FontWeight::Bold)->size('lg'),
                        Text::make('Sabtu dan Minggu selalu dihitung lembur. Hasil pekerjaan diisi setelah lembur selesai.')->color('gray'),
                    ]),
            ]);
    }

    protected function cancelUrl(): string
    {
        return OvertimeRequestResource::getUrl('index');
    }

    /**
     * Pelanggaran aturan (misalnya jam bertabrakan) tampil sebagai notifikasi lewat penangan umum di AppServiceProvider.
     */
    public function submit(OvertimeService $service): void
    {
        $request = OvertimeActions::submitFromData($this->form->getState(), $service);

        $this->redirect(OvertimeRequestResource::getUrl('view', ['record' => $request]));
    }

    /**
     * Perkiraan untuk dilihat saja; jam yang dibayar tetap dihitung sistem dari hasil lembur.
     */
    private function durationLabel(mixed $start, mixed $end, mixed $breakMinutes): string
    {
        if (blank($start) || blank($end)) {
            return '–';
        }

        $startAt = CarbonImmutable::parse($start);
        $endAt = CarbonImmutable::parse($end);

        if ($endAt->lessThanOrEqualTo($startAt)) {
            $endAt = $endAt->addDay();
        }

        $minutes = max(0, (int) $startAt->diffInMinutes($endAt) - (int) $breakMinutes);

        return intdiv($minutes, 60).' jam'.($minutes % 60 ? ' '.($minutes % 60).' menit' : '');
    }
}
