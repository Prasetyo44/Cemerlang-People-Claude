<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MovementStatus;
use App\Http\Controllers\Controller;
use App\Models\EmployeeDocument;
use App\Models\EmployeeMovement;
use App\Models\HrLetter;
use App\Models\User;
use App\Services\FeatureSwitch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dokumen pribadi (KTP, kontrak, sertifikat, dll.) dan surat HR milik karyawan yang sedang login, untuk dilihat dari HP.
 */
class MyRecordsController extends Controller
{
    public function documents(Request $request): JsonResponse
    {
        $documents = EmployeeDocument::query()
            ->where('employee_id', $request->user()->employee?->id ?? 0)
            ->orderBy('type')
            ->latest('issued_on')
            ->get();

        return response()->json(['data' => $documents->map(fn (EmployeeDocument $document): array => [
            'id' => $document->id,
            'type_label' => $document->type->getLabel(),
            'number' => $document->number,
            'issued_on' => $document->issued_on?->toDateString(),
            'expires_on' => $document->expires_on?->toDateString(),
            'is_expired' => $document->expires_on !== null && $document->expires_on->isBefore(today()),
            'expires_soon' => $document->expires_on !== null && ! $document->expires_on->isBefore(today()) && $document->expires_on->isBefore(today()->addDays(30)),
            'file_name' => $document->original_name,
            'is_image' => preg_match('/\.(jpe?g|png|webp|gif)$/i', (string) $document->original_name) === 1,
            'notes' => $document->notes,
        ])->values()]);
    }

    public function documentFile(Request $request, EmployeeDocument $document): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->employee?->is($document->employee), 403, 'Dokumen ini bukan milik Anda.');

        return Storage::disk($document->disk)->response($document->path, str_replace(['/', '\\'], '-', $document->original_name));
    }

    public function letters(Request $request): JsonResponse
    {
        $letters = HrLetter::query()
            ->with('signer')
            ->where('employee_id', $request->user()->employee?->id ?? 0)
            ->latest('issued_on')
            ->latest('id')
            ->get();

        $movements = FeatureSwitch::isEnabled('movements')
            ? EmployeeMovement::query()
                ->with(['signer', 'fromPosition', 'toPosition', 'fromDepartment', 'toDepartment', 'fromBranch', 'toBranch', 'fromSupervisor', 'toSupervisor'])
                ->where('employee_id', $request->user()->employee?->id ?? 0)
                ->whereIn('status', [MovementStatus::Approved, MovementStatus::Applied])
                ->get()
            : collect();

        $skLetters = $movements->map(fn (EmployeeMovement $movement): array => [
            'id' => $movement->id,
            'number' => $movement->number,
            'type' => 'sk_'.$movement->type->value,
            'type_label' => 'SK '.$movement->type->getLabel(),
            'is_warning' => false,
            'is_active_warning' => false,
            'issued_on' => $movement->decided_at?->toDateString(),
            'valid_until' => null,
            'subject' => implode("\n", $movement->changes()),
            'reference' => null,
            'details' => 'Berlaku mulai '.$movement->effective_date->translatedFormat('j F Y').'.',
            'signer' => $movement->signer?->name,
            'is_voided' => false,
            'void_reason' => null,
        ]);

        return response()->json(['data' => $skLetters->concat($letters->map(fn (HrLetter $letter): array => [
            'id' => $letter->id,
            'number' => $letter->number,
            'type' => $letter->type->value,
            'type_label' => $letter->type->getLabel(),
            'is_warning' => $letter->type->isWarning(),
            'is_active_warning' => $letter->isActiveWarning(),
            'issued_on' => $letter->issued_on->toDateString(),
            'valid_until' => $letter->valid_until?->toDateString(),
            'subject' => $letter->subject,
            'reference' => $letter->reference,
            'details' => $letter->details,
            'signer' => $letter->signer?->name,
            'is_voided' => $letter->voided_at !== null,
            'void_reason' => $letter->void_reason,
        ]))->sortByDesc('issued_on')->values()]);
    }
}
