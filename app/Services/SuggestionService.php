<?php

namespace App\Services;

use App\Enums\SuggestionCategory;
use App\Enums\SuggestionStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Suggestions\SuggestionResource;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\Suggestion;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Kotak saran. Saran anonim benar-benar tanpa pengirim: tidak ada employee_id, tidak ada pencatat di riwayat perubahan.
 * Pengirim anonim memegang kode lacak untuk melihat tanggapan. Batas harian dihitung di cache (bukan database), jadi tidak meninggalkan jejak.
 */
class SuggestionService
{
    public static function canHandle(?User $user): bool
    {
        return $user !== null && ($user->isHrd() || $user->hasRole(User::ROLE_DIRECTOR));
    }

    /**
     * @param  Builder<Suggestion>  $query
     * @return Builder<Suggestion>
     */
    public static function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (self::canHandle($user)) {
            return $query;
        }

        return $query->where('employee_id', $user?->employee?->id ?? 0);
    }

    public function submit(Employee $employee, SuggestionCategory|string $category, string $title, string $body, bool $anonymous, ?int $departmentId = null): Suggestion
    {
        $category = $category instanceof SuggestionCategory ? $category : SuggestionCategory::from($category);
        $title = trim($title);
        $body = trim($body);

        $this->ensure(mb_strlen($title) >= 5, 'Tulis judul saran minimal 5 huruf.');
        $this->ensure(mb_strlen($body) >= 10, 'Jelaskan saran Anda minimal 10 huruf.');

        $limiterKey = 'saran:'.$employee->id;
        $limit = max(1, (int) Setting::get('suggestion.daily_limit'));
        $this->ensure(! RateLimiter::tooManyAttempts($limiterKey, $limit), "Batas {$limit} saran per hari sudah tercapai. Coba lagi besok.");
        RateLimiter::hit($limiterKey, 86400);

        $suggestion = Suggestion::query()->create([
            'code' => $this->newCode(),
            'category' => $category,
            'title' => mb_substr($title, 0, 150),
            'body' => mb_substr($body, 0, 3000),
            'employee_id' => $anonymous ? null : $employee->id,
            'department_id' => $departmentId,
            'status' => SuggestionStatus::New,
            'submitted_on' => today(),
        ]);

        $log = activity()->performedOn($suggestion);
        ($anonymous ? $log->causedByAnonymous() : $log->causedBy($employee->user))->log('Saran masuk');

        Notification::send(
            User::role([User::ROLE_HRD])->where('is_active', true)->get()->reject(fn (User $user): bool => ! $anonymous && $user->is($employee->user)),
            new ActivityNotice(
                'Saran baru: '.$suggestion->title,
                $category->getLabel().' · '.($anonymous ? 'anonim' : 'dari '.$employee->name),
                SuggestionResource::getUrl('view', ['record' => $suggestion]),
                'heroicon-o-light-bulb',
            ),
        );

        return $suggestion;
    }

    public function respond(Suggestion $suggestion, User $actor, SuggestionStatus|string $status, ?string $response): Suggestion
    {
        $status = $status instanceof SuggestionStatus ? $status : SuggestionStatus::from($status);

        $this->ensure(self::canHandle($actor), 'Saran ditanggapi oleh HRD atau Direksi.');
        $this->ensure($status !== SuggestionStatus::New, 'Pilih status tanggapan.');
        $this->ensure(mb_strlen(trim((string) $response)) >= 5 || $status === SuggestionStatus::Reviewing, 'Tulis tanggapan untuk karyawan minimal 5 huruf.');

        $suggestion->update([
            'status' => $status,
            'response' => filled($response) ? trim($response) : $suggestion->response,
            'responded_by_user_id' => $actor->id,
            'responded_at' => now(),
        ]);
        activity()->performedOn($suggestion)->causedBy($actor)->log('Saran ditanggapi: '.$status->getLabel());

        $suggestion->employee?->user?->notify(new ActivityNotice(
            'Saran Anda ditanggapi: '.$status->getLabel(),
            $suggestion->title.(filled($suggestion->response) ? ' · '.Str::limit($suggestion->response, 120) : ''),
            null,
            'heroicon-o-light-bulb',
            $status === SuggestionStatus::Done ? 'success' : 'info',
        ));

        return $suggestion->fresh();
    }

    public function findByCode(string $code): ?Suggestion
    {
        $code = Str::upper(trim($code));

        if (! str_starts_with($code, 'SRN-')) {
            $code = 'SRN-'.$code;
        }

        return Suggestion::query()->where('code', $code)->first();
    }

    private function newCode(): string
    {
        do {
            $code = 'SRN-'.Str::upper(Str::random(6));
        } while (Suggestion::query()->where('code', $code)->exists() || preg_match('/[0O1IL]/', substr($code, 4)) === 1);

        return $code;
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
