<?php

namespace App\Filament\Resources\TechnicianReports\Pages;

use App\Enums\TechnicianReportForm;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\TechnicianReports\Schemas\TechnicianReportFormSchema;
use App\Filament\Resources\TechnicianReports\TechnicianReportResource;
use App\Models\TechnicianReport;
use App\Services\TechnicianReportService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;

/**
 * Mengisi laporan kunjungan teknisi dari website (di HP lebih praktis lewat aplikasi).
 *
 * @property-read Schema $form
 */
class CreateTechnicianReport extends Page
{
    protected static string $resource = TechnicianReportResource::class;

    protected static ?string $title = 'Isi laporan kunjungan teknisi';

    protected static ?string $breadcrumb = 'Isi laporan';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('create', TechnicianReport::class) ?? false;
    }

    public function mount(): void
    {
        $employee = auth()->user()->employee?->load(['department', 'position']);

        $this->form->fill([
            'form' => ($employee ? TechnicianReportForm::guessFor($employee) : null) ?? TechnicianReportForm::Paint,
            'visit_date' => today()->toDateString(),
            'sales_name' => $employee?->name,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(3)->components(TechnicianReportFormSchema::components());
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('submit')
                ->footer([
                    Actions::make([
                        Action::make('submit')->label('Simpan laporan')->icon(Heroicon::OutlinedCheck)->submit('submit'),
                        Action::make('cancel')->label('Batal')->color('gray')->url(TechnicianReportResource::getUrl('index')),
                    ]),
                ]),
        ]);
    }

    public function submit(TechnicianReportService $service): void
    {
        $data = $this->form->getState();
        $user = auth()->user();

        try {
            $report = $service->create($user->employee, $user, $data, self::uploadedPhotos($data));
        } catch (BusinessRuleException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title('Laporan teknisi disimpan')->success()
            ->actions([Action::make('print')->label('Cetak / PDF')->url(route('technician-reports.print', $report), shouldOpenInNewTab: true)])
            ->send();
        $this->redirect(TechnicianReportResource::getUrl('view', ['record' => $report]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<UploadedFile>
     */
    public static function uploadedPhotos(array $data): array
    {
        return array_values(array_filter(is_array($data['photos'] ?? null) ? $data['photos'] : [], fn (mixed $file): bool => $file instanceof UploadedFile));
    }
}
