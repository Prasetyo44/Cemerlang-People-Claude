<?php

namespace App\Filament\Resources\InventoryItems\Pages;

use App\Filament\Resources\InventoryItems\InventoryItemResource;
use App\Models\InventoryItem;
use App\Services\XlsxWriter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ManageInventoryItems extends ManageRecords
{
    protected static string $resource = InventoryItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label('Unduh Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (XlsxWriter $writer): BinaryFileResponse => response()->download(
                    $writer->write(['Inventaris' => $this->exportRows()]),
                    'Inventaris-'.now()->format('Ymd').'.xlsx',
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                )->deleteFileAfterSend()),
            CreateAction::make()
                ->label('Catat inventaris')
                ->modalWidth('5xl')
                ->createAnother(false)
                ->mutateDataUsing(fn (array $data): array => [...InventoryItemResource::guardDepartment($data), 'created_by_user_id' => auth()->id()]),
        ];
    }

    /**
     * Semua barang yang tampil sesuai filter tabel saat ini.
     *
     * @return list<list<string|int|null>>
     */
    private function exportRows(): array
    {
        $rows = [['Kode', 'Nama barang', 'Departemen', 'Kategori', 'Merek', 'Model', 'Nomor seri', 'Jumlah', 'Satuan', 'Lokasi', 'Penanggung jawab',
            'Kondisi', 'Status', 'Perolehan', 'Harga per unit', 'Vendor', 'Garansi sampai', 'Cek fisik', 'Jumlah fisik', 'Selisih', 'Catatan']];

        foreach ($this->getFilteredSortedTableQuery()->with('department')->get() as $item) {
            /** @var InventoryItem $item */
            $rows[] = [
                $item->code, $item->name, $item->department->name, $item->category->getLabel(), $item->brand, $item->model, $item->serial_number,
                $item->quantity, $item->unit, $item->location, $item->custodian, $item->condition->getLabel(), $item->status->getLabel(),
                $item->acquired_on?->format('d/m/Y'), $item->unit_cost, $item->vendor, $item->warranty_until?->format('d/m/Y'),
                $item->verified_on?->format('d/m/Y'), $item->verified_quantity, $item->physicalDifference(), $item->notes,
            ];
        }

        return $rows;
    }
}
