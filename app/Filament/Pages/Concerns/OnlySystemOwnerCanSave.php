<?php

namespace App\Filament\Pages\Concerns;

use App\Models\User;

/**
 * Halaman pengaturan yang boleh dibuka HRD, tetapi hanya Tim IT (pemegang aplikasi) yang bisa menyimpan perubahan.
 */
trait OnlySystemOwnerCanSave
{
    public static function canSaveSettings(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->isSystemOwner() ?? false;
    }

    public function getSubheading(): ?string
    {
        return static::canSaveSettings() ? null : 'Hanya bisa dilihat. Perubahan aturan dilakukan oleh Tim IT (pemegang aplikasi).';
    }

    protected function ensureCanSaveSettings(): void
    {
        abort_unless(static::canSaveSettings(), 403, 'Hanya Tim IT yang bisa mengubah pengaturan ini.');
    }
}
