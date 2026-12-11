<?php

namespace Tests\Feature;

use App\Enums\PositionLevel;
use App\Enums\SuggestionCategory;
use App\Enums\SuggestionStatus;
use App\Enums\SurveyStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Suggestions\Pages\ListSuggestions;
use App\Filament\Resources\Suggestions\Pages\ViewSuggestion;
use App\Filament\Resources\Surveys\Pages\ListSurveys;
use App\Filament\Resources\Surveys\Pages\ViewSurvey;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Setting;
use App\Models\Suggestion;
use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\FeatureSwitch;
use App\Services\MenuAccess;
use App\Services\SuggestionService;
use App\Services\SurveyService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class SuggestionSurveyTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

    private User $director;

    private Department $production;

    private Department $office;

    private Employee $worker;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 10:00:00');
        $this->seed(RoleSeeder::class);
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        $this->director = User::factory()->create();
        $this->director->assignRole(User::ROLE_DIRECTOR);
        $this->production = Department::factory()->create(['name' => 'Produksi']);
        $this->office = Department::factory()->create(['name' => 'Kantor']);
        $this->worker = $this->employee($this->production);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_anonymous_suggestion_keeps_no_trace_of_the_sender(): void
    {
        Notification::fake();
        $this->actingAs($this->worker->user);

        $suggestion = app(SuggestionService::class)->submit($this->worker, SuggestionCategory::Facility, 'Kipas area packing', 'Area packing sangat panas siang hari.', true);

        $this->assertNull($suggestion->employee_id);
        $this->assertMatchesRegularExpression('/^SRN-[A-Z2-9]{6}$/', $suggestion->code);
        $this->assertNull(Activity::query()->where('subject_type', $suggestion->getMorphClass())->where('subject_id', $suggestion->id)->sole()->causer_id);
        Notification::assertSentTo($this->hrd, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains((string) $notice->body, 'anonim') && ! str_contains((string) $notice->body, $this->worker->name));

        // Pengirim tidak melihatnya di daftar (tidak ada jejak), tetapi bisa melacak dengan kode.
        $this->assertSame(0, SuggestionService::scopeVisibleTo(Suggestion::query(), $this->worker->user)->count());
        app(SuggestionService::class)->respond($suggestion, $this->hrd, SuggestionStatus::InProgress, 'Kipas dipesan minggu ini.');
        $this->assertSame('Kipas dipesan minggu ini.', app(SuggestionService::class)->findByCode(strtolower(substr($suggestion->code, 4)))?->response);
    }

    public function test_named_suggestion_daily_limit_and_response_notification(): void
    {
        Notification::fake();
        Setting::put('suggestion.daily_limit', 2);
        $service = app(SuggestionService::class);

        $named = $service->submit($this->worker, SuggestionCategory::Idea, 'Jadwal servis mesin', 'Buat jadwal servis mesin mixer tiap bulan.', false);
        $service->submit($this->worker, SuggestionCategory::Idea, 'Ide kedua saya', 'Ini ide kedua yang cukup panjang.', true);

        try {
            $service->submit($this->worker, SuggestionCategory::Idea, 'Ide ketiga saya', 'Ini ide ketiga yang cukup panjang.', true);
            $this->fail('Batas harian seharusnya menolak.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('Batas 2 saran per hari', $exception->getMessage());
        }

        $this->assertSame([$named->id], SuggestionService::scopeVisibleTo(Suggestion::query(), $this->worker->user)->pluck('id')->all());
        $service->respond($named, $this->director, SuggestionStatus::Done, 'Sudah dijadwalkan oleh Maintenance.');
        Notification::assertSentTo($this->worker->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, 'Selesai'));
    }

    public function test_web_suggestion_flow(): void
    {
        $this->actingAs($this->worker->user);
        Livewire::test(ListSuggestions::class)
            ->callAction('submit', ['category' => SuggestionCategory::Suggestion->value, 'title' => 'Perbaiki lampu gudang', 'body' => 'Lampu gudang bahan baku banyak yang mati.', 'anonymous' => false])
            ->assertHasNoActionErrors();
        $suggestion = Suggestion::query()->sole();
        Livewire::test(ViewSuggestion::class, ['record' => $suggestion->id])->assertActionHidden('respond');

        $other = $this->employee($this->production);
        $this->actingAs($other->user);
        $this->get(route('filament.admin.resources.kotak-saran.view', $suggestion))->assertNotFound();

        $this->actingAs($this->hrd);
        Livewire::test(ViewSuggestion::class, ['record' => $suggestion->id])
            ->callAction('respond', ['status' => SuggestionStatus::Done->value, 'response' => 'Lampu sudah diganti.'])
            ->assertHasNoActionErrors();
        $this->assertSame(SuggestionStatus::Done, $suggestion->fresh()->status);
    }

    public function test_survey_answers_are_anonymous_once_only_and_results_need_a_minimum(): void
    {
        Notification::fake();
        Setting::put('survey.min_responses', 3);
        $service = app(SurveyService::class);
        $survey = $service->save(null, [
            'title' => 'Survei kepuasan kerja',
            'questions' => [
                ['text' => 'Seberapa puas Anda?', 'type' => Survey::TYPE_SCALE],
                ['text' => 'Fasilitas yang perlu diperbaiki', 'type' => Survey::TYPE_CHOICE, 'options' => "Kantin\nToilet\nParkir"],
                ['text' => 'Saran Anda', 'type' => Survey::TYPE_TEXT],
            ],
            'department_ids' => [$this->production->id],
        ], $this->hrd);
        $outsider = $this->employee($this->office);
        $service->open($survey, $this->hrd);
        Notification::assertSentTo($this->worker->user, ActivityNotice::class);
        Notification::assertNotSentTo($outsider->user, ActivityNotice::class);

        $service->answer($survey, $this->worker, [4, 'Kantin', 'Perbanyak menu sayur']);
        $this->assertRefusedWith(fn () => $service->answer($survey, $this->worker, [5, 'Toilet', null]), 'sudah mengisi');
        $this->assertRefusedWith(fn () => $service->answer($survey, $outsider, [5, 'Toilet', null]), 'bukan untuk departemen');
        $second = $this->employee($this->production);
        $this->assertRefusedWith(fn () => $service->answer($survey, $second, [9, 'Toilet', null]), 'nomor 1');
        $this->assertRefusedWith(fn () => $service->answer($survey, $second, [3, 'Lift', null]), 'nomor 2');

        $response = SurveyResponse::query()->sole();
        $this->assertArrayNotHasKey('employee_id', $response->getAttributes());
        $this->assertArrayNotHasKey('created_at', $response->getAttributes());
        $this->assertFalse($service->results($survey)['shown']);
    }

    public function test_results_web_and_phone_flow(): void
    {
        Notification::fake();
        Setting::put('survey.min_responses', 2);
        $survey = Survey::factory()->create();
        $second = $this->employee($this->production);

        $this->actingAs($this->hrd);
        Livewire::test(ViewSurvey::class, ['record' => $survey->id])->callAction('open')->assertHasNoActionErrors();
        $this->assertSame(SurveyStatus::Open, $survey->fresh()->status);

        $this->actingAs($this->worker->user);
        Livewire::test(ListSurveys::class)->assertCanSeeTableRecords([$survey]);
        Livewire::test(ViewSurvey::class, ['record' => $survey->id])
            ->callAction('answer', ['answers' => [0 => 5, 1 => 'Kantin', 2 => 'Mantap']])
            ->assertHasNoActionErrors()
            ->assertActionHidden('answer');

        $second->user->device()->create(['device_id' => 'hp-2']);
        $phone = fn () => $this->actingAs($second->user, 'sanctum')->withHeader('X-Device-Id', 'hp-2');
        $phone()->getJson(route('api.v1.surveys.index'))->assertOk()->assertJsonPath('data.0.title', $survey->title);
        $phone()->postJson(route('api.v1.surveys.answer', $survey), ['answers' => [3, 'Toilet', '']])->assertOk();
        $phone()->getJson(route('api.v1.surveys.index'))->assertJsonCount(0, 'data');

        $results = app(SurveyService::class)->results($survey->fresh());
        $this->assertTrue($results['shown']);
        $this->assertSame(4.0, $results['questions'][0]['average']);
        $this->assertSame(['Kantin' => 1, 'Toilet' => 1, 'Parkir' => 0], $results['questions'][1]['counts']);
        $this->assertSame(['Mantap'], $results['questions'][2]['texts']);

        $this->actingAs($this->director, 'web');
        $this->get(route('filament.admin.resources.survei.view', $survey))->assertOk()->assertSee('Rekap jawaban')->assertSee('Mantap');

        $phone()->postJson(route('api.v1.suggestions.store'), ['category' => 'saran', 'title' => 'Parkir motor', 'body' => 'Tambah atap parkir motor karyawan.', 'anonymous' => true])
            ->assertCreated()->assertJsonPath('data.anonymous', true);
        $code = Suggestion::query()->sole()->code;
        $phone()->getJson(route('api.v1.suggestions.index'))->assertJsonCount(0, 'data');
        $phone()->getJson(route('api.v1.suggestions.check', ['code' => $code]))->assertOk()->assertJsonPath('data.status', 'baru');

        FeatureSwitch::save(array_values(array_diff(array_keys(MenuAccess::FEATURES), ['suggestions', 'surveys'])));
        $phone()->getJson(route('api.v1.surveys.index'))->assertForbidden();
        $phone()->getJson(route('api.v1.suggestions.index'))->assertForbidden();
    }

    public function test_expired_survey_closes_at_night(): void
    {
        $survey = Survey::factory()->create(['status' => SurveyStatus::Open, 'closes_on' => '2026-11-03']);

        $this->artisan('survei:tutup')->assertSuccessful();

        $this->assertSame(SurveyStatus::Closed, $survey->fresh()->status);
    }

    private function employee(Department $department): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level(PositionLevel::Staff),
        ]);
    }

    private function assertRefusedWith(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail('Seharusnya ditolak: '.$message);
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }
}
