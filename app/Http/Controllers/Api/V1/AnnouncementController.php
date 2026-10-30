<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AnnouncementResource;
use App\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AnnouncementController extends Controller
{
    /**
     * Pengumuman yang sedang tayang untuk karyawan ini, yang disematkan lebih dulu.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $announcements = Announcement::query()
            ->with(['branch', 'department'])
            ->visibleTo($request->user()->employee)
            ->limit(30)
            ->get();

        return AnnouncementResource::collection($announcements);
    }
}
