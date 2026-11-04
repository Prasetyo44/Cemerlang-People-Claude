<?php

namespace App\Models;

use App\Enums\TechnicianReportForm;
use App\Enums\TechnicianVisitPurpose;
use Database\Factories\TechnicianReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Laporan kunjungan teknisi cat/tinta. Teknisi mengisinya dari mana saja (HP atau website), tidak harus di pabrik.
 * Bentuk cetaknya sama persis dengan formulir kertas dan bisa disimpan sebagai PDF.
 */
#[Fillable([
    'employee_id', 'form', 'visit_date', 'customer_name', 'contact_person', 'address', 'phone', 'sales_name', 'topic',
    'purposes', 'details', 'report', 'conclusion', 'customer_signer_name', 'customer_signature_path', 'customer_signed_at',
    'created_by_user_id',
])]
class TechnicianReport extends Model
{
    /** @use HasFactory<TechnicianReportFactory> */
    use HasFactory;

    /** Link cetak untuk HP dan customer berlaku sekian jam, tanpa perlu login. */
    public const SHARE_LINK_HOURS = 72;

    public const MAX_PHOTOS = 4;

    protected function casts(): array
    {
        return [
            'form' => TechnicianReportForm::class,
            'visit_date' => 'immutable_date',
            'purposes' => AsEnumCollection::of(TechnicianVisitPurpose::class),
            'details' => 'array',
            'customer_signed_at' => 'immutable_datetime',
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
     * Foto pendukung (hasil trial, kondisi lapangan).
     *
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function hasPurpose(TechnicianVisitPurpose $purpose): bool
    {
        return $this->purposes?->contains($purpose) ?? false;
    }

    public function purposesLabel(): string
    {
        return $this->purposes?->map(fn (TechnicianVisitPurpose $purpose): string => $this->form->purposeLabel($purpose))->implode(', ') ?? '';
    }

    public function detail(string $key): ?string
    {
        $value = $this->details[$key] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * Baris tabel unit printing (formulir tinta), selalu 9 baris seperti di kertas.
     *
     * @return list<array<string, ?string>>
     */
    public function inkUnitRows(): array
    {
        $rows = is_array($this->details['units'] ?? null) ? array_values($this->details['units']) : [];
        $empty = array_fill_keys(array_keys(TechnicianReportForm::INK_UNIT_COLUMNS), null);

        return array_map(fn (int $index): array => array_merge($empty, $rows[$index] ?? []), range(0, TechnicianReportForm::INK_UNIT_ROWS - 1));
    }

    /**
     * Tanda tangan customer sebagai data URI agar ikut tercetak tanpa perlu login.
     */
    public function customerSignatureDataUri(): ?string
    {
        if ($this->customer_signature_path === null || ! Storage::disk('local')->exists($this->customer_signature_path)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode((string) Storage::disk('local')->get($this->customer_signature_path));
    }

    /**
     * Link cetak/PDF bertanda tangan digital, bisa dibuka di browser HP atau dikirim ke customer lewat WhatsApp.
     */
    public function shareUrl(): string
    {
        return URL::temporarySignedRoute('technician-reports.shared', now()->addHours(self::SHARE_LINK_HOURS), ['report' => $this->id]);
    }

    public function fileName(): string
    {
        return 'laporan-teknisi-'.$this->form->value.'-'.$this->visit_date->format('Ymd').'-'.$this->id;
    }
}
