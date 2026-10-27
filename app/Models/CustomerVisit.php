<?php

namespace App\Models;

use App\Enums\VisitActivity;
use App\Enums\VisitCategory;
use App\Enums\VisitOutcome;
use Database\Factories\CustomerVisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Laporan kunjungan customer / dinas luar dari aplikasi Android: foto kamera, GPS, dan hasil kunjungan. Tidak perlu persetujuan.
 */
#[Fillable([
    'employee_id', 'category', 'activities', 'customer_name', 'address', 'contact_person', 'store_code', 'reference_no',
    'outcome', 'notes', 'next_action', 'follow_up_on', 'latitude', 'longitude', 'accuracy_m', 'captured_at', 'device_id',
    'created_by_user_id',
])]
class CustomerVisit extends Model
{
    /** @use HasFactory<CustomerVisitFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'category' => VisitCategory::class,
            'activities' => AsEnumCollection::of(VisitActivity::class),
            'outcome' => VisitOutcome::class,
            'follow_up_on' => 'immutable_date',
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy_m' => 'integer',
            'captured_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /**
     * @return MorphOne<Attachment, $this>
     */
    public function photo(): MorphOne
    {
        return $this->morphOne(Attachment::class, 'attachable')->oldestOfMany();
    }

    public function mapUrl(): string
    {
        return 'https://www.google.com/maps?q='.$this->latitude.','.$this->longitude;
    }

    public function activitiesLabel(): string
    {
        return $this->activities?->map(fn (VisitActivity $activity): string => $activity->getLabel())->implode(', ') ?? '';
    }
}
