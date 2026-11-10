<?php

namespace App\Models\Concerns;

use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Mencatat setiap perubahan isian (siapa, kapan, nilai lama dan baru) ke Riwayat Perubahan. Kata sandi tidak pernah dicatat.
 */
trait RecordsChanges
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept(['password', 'remember_token', 'api_key_hash'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
