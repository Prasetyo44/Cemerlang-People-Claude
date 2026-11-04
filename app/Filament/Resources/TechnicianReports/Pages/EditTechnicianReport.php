<?php

namespace App\Filament\Resources\TechnicianReports\Pages;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\TechnicianReports\Schemas\TechnicianReportFormSchema;
use App\Filament\Resources\TechnicianReports\TechnicianReportResource;
use App\Models\TechnicianReport;
use App\Services\TechnicianReportService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Mengubah laporan teknisi. Hanya teknisi pembuatnya dan HRD.
 *
 * @property-read Schema $form
 */
class EditTechnicianReport extends Page
{
    use InteractsWithRecord;

    protected static string $resource = TechnicianReportResource::class;

    protected static ?string $title = 'Ubah laporan kunjungan teknisi';

    protected static ?string $breadcrumb = 'Ubah';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(auth()->user()->can('update', $this->getReport()), 403);

        $report = $this->getReport();
        $this->form->fill([
            ...$report->only(['form', 'customer_name', 'contact_person', 'address', 'phone', 'sales_name', 'topic', 'details', 'report', 'conclusion', 'customer_signer_name']),
            'visit_date' => $report->visit_date->toDateString(),
            'purposes' => $report->purposes?->map->value->values()->all() ?? [],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(3)->components(TechnicianReportFormSchema::components($this->getReport()->load('attachments')));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('submit')
                ->footer([
                    Actions::make([
                        Action::make('submit')->label('Simpan perubahan')->icon(Heroicon::OutlinedCheck)->submit('submit'),
                        Action::make('cancel')->label('Batal')->color('gray')->url(TechnicianReportResource::getUrl('view', ['record' => $this->getReport()])),
                    ]),
                ]),
        ]);
    }

    public function submit(TechnicianReportService $service): void
    {
        $data = $this->form->getState();

        try {
            $report = $service->update(
                $this->getReport(),
                auth()->user(),
                $data,
                CreateTechnicianReport::uploadedPhotos($data),
                array_map('intval', $data['remove_photo_ids'] ?? []),
            );
        } catch (BusinessRuleException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title('Laporan teknisi diperbarui')->success()->send();
        $this->redirect(TechnicianReportResource::getUrl('view', ['record' => $report]));
    }

    private function getReport(): TechnicianReport
    {
        /** @var TechnicianReport */
        return $this->getRecord();
    }
}
