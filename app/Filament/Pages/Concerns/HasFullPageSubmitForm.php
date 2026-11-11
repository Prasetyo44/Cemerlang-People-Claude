<?php

namespace App\Filament\Pages\Concerns;

use Filament\Actions\Action;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Kerangka halaman pengajuan penuh (pengganti jendela kecil): isian di $data, tombol Kirim dan Batal di bawah.
 * Halaman yang memakai trait ini cukup mengisi form(), cancelUrl(), dan submit().
 */
trait HasFullPageSubmitForm
{
    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    abstract protected function cancelUrl(): string;

    protected function submitLabel(): string
    {
        return 'Kirim pengajuan';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('submit')
                ->footer([
                    Actions::make([
                        Action::make('submit')->label($this->submitLabel())->icon(Heroicon::OutlinedPaperAirplane)->submit('submit'),
                        Action::make('cancel')->label('Batal')->color('gray')->url($this->cancelUrl()),
                    ]),
                ]),
        ]);
    }
}
