<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\User;
use App\Notifications\AnnouncementPublished;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;

/**
 * Menerbitkan pengumuman dan memberi tahu karyawan yang dituju (sekali saja, saat pertama terbit).
 */
class AnnouncementService
{
    /**
     * @param  array{title: string, body: string, branch_id?: int|null, department_id?: int|null, is_pinned?: bool, expires_on?: string|null}  $data
     */
    public function create(array $data, User $author, bool $publishNow): Announcement
    {
        $announcement = Announcement::create([...$data, 'created_by_user_id' => $author->id, 'published_at' => null]);

        if ($publishNow) {
            $this->publish($announcement);
        }

        return $announcement;
    }

    public function publish(Announcement $announcement): void
    {
        if ($announcement->published_at !== null) {
            return;
        }

        $announcement->update(['published_at' => now()]);

        Notification::send($this->recipients($announcement)->get(), new AnnouncementPublished($announcement));
    }

    /**
     * Akun aktif yang terhubung ke karyawan aktif di cabang/departemen tujuan.
     *
     * @return Builder<User>
     */
    public function recipients(Announcement $announcement): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->whereNot('id', $announcement->created_by_user_id)
            ->whereHas('employee', fn (Builder $query) => $query
                ->where('is_active', true)
                ->when($announcement->branch_id !== null, fn (Builder $query) => $query->where('branch_id', $announcement->branch_id))
                ->when($announcement->department_id !== null, fn (Builder $query) => $query->where('department_id', $announcement->department_id)));
    }
}
