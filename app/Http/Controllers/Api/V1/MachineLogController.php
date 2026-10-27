<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreMachineLogsRequest;
use App\Services\MachineLogIngestor;
use Illuminate\Http\JsonResponse;

class MachineLogController extends Controller
{
    /**
     * Menerima kiriman log dari program penghubung mesin. Kiriman kosong dipakai sebagai tanda program masih hidup.
     */
    public function store(StoreMachineLogsRequest $request, MachineLogIngestor $ingestor): JsonResponse
    {
        return response()->json($ingestor->ingest($request->attributes->get('attendance_machine'), $request->validated('events')));
    }
}
