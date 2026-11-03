<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Barang inventaris di pos jaga (buku mutasi, HT, senter, dan lain-lain) yang diperiksa setiap serah terima.
 */
#[Fillable(['name', 'quantity', 'sort', 'is_active'])]
class SecurityPostItem extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'sort' => 0,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }
}
