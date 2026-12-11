<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TrainingStatus;
use App\Http\Controllers\Controller;
use App\Models\TrainingParticipant;
use App\Services\TrainingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrainingController extends Controller
{
    /**
     * Pelatihan yang diikuti karyawan ini (akan datang dan riwayat), beserta total jam tahun ini.
     */
    public function mine(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;
        $year = (int) today()->format('Y');

        $participations = TrainingParticipant::query()
            ->where('employee_id', $employee?->id ?? 0)
            ->with(['training', 'certificate'])
            ->get()
            ->sortByDesc(fn (TrainingParticipant $participant): string => $participant->training->starts_on->toDateString());

        return response()->json([
            'hours_this_year' => $employee === null ? 0 : TrainingService::hoursInYear($employee, $year),
            'year' => $year,
            'data' => $participations->map(fn (TrainingParticipant $participant): array => [
                'id' => $participant->training->id,
                'title' => $participant->training->title,
                'type_label' => $participant->training->type->getLabel(),
                'provider' => $participant->training->provider,
                'location' => $participant->training->location,
                'date_label' => $participant->training->dateLabel(),
                'starts_on' => $participant->training->starts_on->toDateString(),
                'start_time' => $participant->training->start_time,
                'hours' => $participant->training->hours,
                'status' => $participant->training->status->value,
                'status_label' => $participant->training->status->getLabel(),
                'is_upcoming' => $participant->training->status === TrainingStatus::Planned && ! $participant->training->ends_on->isBefore(today()),
                'result_label' => $participant->training->status === TrainingStatus::Completed ? $participant->resultLabel() : null,
                'score' => $participant->score,
                'certificate_expires_on' => $participant->certificate?->expires_on?->toDateString(),
                'has_certificate' => $participant->certificate !== null,
            ])->values(),
        ]);
    }
}
