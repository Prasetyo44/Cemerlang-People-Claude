<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\OrganizationChart;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Bagan struktur organisasi untuk HP: pohon atasan-bawahan (bisa disaring per departemen) dan susunan departemen.
 */
class OrganizationChartController extends Controller
{
    public function __invoke(Request $request, OrganizationChart $chart): JsonResponse
    {
        $data = $request->validate(['department_id' => ['nullable', 'integer', 'exists:departments,id']]);
        $people = $chart->people(isset($data['department_id']) ? (int) $data['department_id'] : null);

        return response()->json([
            'data' => $people['roots'],
            'total' => $people['total'],
            'departments' => $chart->departments(),
        ]);
    }
}
