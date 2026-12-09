<?php

namespace Tests\Feature;

use App\Enums\PositionLevel;
use App\Enums\Review360Status;
use App\Exceptions\BusinessRuleException;
use App\Filament\Pages\MyReview360;
use App\Filament\Pages\Review360Settings;
use App\Filament\Resources\Review360Cycles\Pages\ListReview360Cycles;
use App\Filament\Resources\Review360Cycles\Pages\ViewReview360Cycle;
use App\Filament\Resources\Review360Cycles\RelationManagers\ParticipantsRelationManager;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Review360Cycle;
use App\Models\Review360Participant;
use App\Models\Review360Rater;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\Review360Assigned;
use App\Notifications\Review360ResultPublished;
use App\Services\FeatureSwitch;
use App\Services\MenuAccess;
use App\Services\Review360Service;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class Review360Test extends TestCase
{
    use RefreshDatabase;

    private Review360Service $service;

    private Department $qc;

    private Employee $manager;

    private Employee $head;

    /** @var list<Employee> */
    private array $peers;

    /** @var list<Employee> */
    private array $staff;

    private Employee $related;

    private User $hrd;

    private User $itTeam;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seed(RoleSeeder::class);
        $this->service = app(Review360Service::class);

        $this->qc = Department::factory()->create(['name' => 'QC Tinta']);
        $this->manager = $this->employee(PositionLevel::Manager, null, 'Andi Manager');
        $this->head = $this->employee(PositionLevel::Kepala, $this->manager, 'Rina Kepala');
        $this->peers = [
            $this->employee(PositionLevel::Kepala, $this->manager, 'Bayu Rekan'),
            $this->employee(PositionLevel::Kepala, $this->manager, 'Citra Rekan'),
            $this->employee(PositionLevel::Kepala, $this->manager, 'Dodi Rekan'),
        ];
        $this->staff = [
            $this->employee(PositionLevel::Staff, $this->head, 'Eka Bawahan'),
            $this->employee(PositionLevel::Staff, $this->head, 'Fani Bawahan'),
        ];
        $this->related = $this->employee(PositionLevel::Staff, null, 'Gita Gudang', Department::factory()->create(['name' => 'Gudang']));

        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        $this->itTeam = User::factory()->create();
        $this->itTeam->assignRole(User::ROLE_SUPER_ADMIN);
    }

    public function test_raters_are_suggested_from_the_supervisor_structure(): void
    {
        $suggested = $this->service->suggestRaters($this->head);

        $this->assertSame([$this->manager->id], $suggested['atasan']);
        $this->assertEqualsCanonicalizing(array_map(fn (Employee $peer): int => $peer->id, $this->peers), $suggested['rekan']);
        $this->assertEqualsCanonicalizing(array_map(fn (Employee $staff): int => $staff->id, $this->staff), $suggested['bawahan']);
        $this->assertSame([], $suggested['terkait'], 'Departemen terkait dipilih sendiri oleh HRD.');
        $this->assertNotContains($this->head->id, array_merge(...array_values($suggested)), 'Tidak pernah menilai diri sendiri.');
    }

    public function test_hrd_cannot_pick_the_employee_or_the_same_person_twice_as_rater(): void
    {
        $participant = $this->participant();

        $this->assertThrows(fn () => $this->service->setRaters($participant, ['rekan' => [$this->head->id]], $this->hrd), BusinessRuleException::class, 'Karyawan tidak boleh menilai dirinya sendiri.');
        $this->assertThrows(fn () => $this->service->setRaters($participant, ['rekan' => [$this->related->id], 'terkait' => [$this->related->id]], $this->hrd), BusinessRuleException::class, 'Satu orang hanya boleh masuk satu kelompok penilai');
        $this->assertThrows(fn () => $this->service->setRaters($participant, ['terkait' => [$this->related->id]], $this->head->user), BusinessRuleException::class);
    }

    public function test_full_cycle_shows_only_group_averages_and_hides_small_groups(): void
    {
        $participant = $this->participant();
        $this->service->setRaters($participant, [
            'atasan' => [$this->manager->id],
            'rekan' => array_map(fn (Employee $peer): int => $peer->id, $this->peers),
            'bawahan' => array_map(fn (Employee $staff): int => $staff->id, $this->staff),
            'terkait' => [$this->related->id],
        ], $this->hrd);
        $cycle = $participant->cycle;

        $this->service->open($cycle, $this->hrd);
        Notification::assertSentTo($this->peers[0]->user, Review360Assigned::class);
        Notification::assertNotSentTo($this->head->user, Review360Assigned::class);

        $this->rate($participant, $this->manager, 4);
        foreach ($this->peers as $index => $peer) {
            $this->rate($participant, $peer, [3, 4, 5][$index], 'Catatan rekan '.$index);
        }
        $this->rate($participant, $this->staff[0], 1, 'Rahasia bawahan');
        $this->rate($participant, $this->related, 2);

        $this->assertThrows(fn () => $this->service->submit($this->rater($participant, $this->peers[0]), $this->peers[1]->user, array_fill(0, 6, 5), null, null), BusinessRuleException::class, 'Penilaian ini bukan tugas Anda.');

        $this->service->close($cycle->refresh(), $this->hrd);
        $this->assertThrows(fn () => $this->service->submit($this->rater($participant, $this->staff[1]), $this->staff[1]->user, array_fill(0, 6, 5), null, null), BusinessRuleException::class, 'Putaran penilaian ini sudah tidak menerima jawaban.');

        $result = $this->service->result($participant->refresh());
        $groups = collect($result['groups'])->keyBy('relation');

        $this->assertSame(4.0, $groups['atasan']['average'], 'Atasan tampil walau satu orang.');
        $this->assertSame(4.0, $groups['rekan']['average']);
        $this->assertFalse($groups['bawahan']['shown'], 'Bawahan baru 1 yang mengisi, belum tampil.');
        $this->assertNull($groups['bawahan']['average']);
        $this->assertFalse($groups['terkait']['shown']);
        // Bobot bawahan & terkait dibagi ke atasan (40) dan rekan (30): (4×40 + 4×30) / 70 = 4.
        $this->assertSame(4.0, $result['score']);
        $this->assertSame(4.0, $participant->score);
        $this->assertSame('Baik', $result['label']);
        $this->assertNotContains('Rahasia bawahan', $result['strengths'], 'Catatan dari kelompok yang belum tampil ikut disembunyikan.');
        $this->assertContains('Catatan rekan 0', $result['strengths']);

        Notification::assertNothingSentTo($this->head->user, Review360ResultPublished::class);
        $this->service->publish($cycle->refresh(), $this->hrd);
        Notification::assertSentTo($this->head->user, Review360ResultPublished::class);

        $this->onPhone($this->head)->getJson(route('api.v1.review360.results'))
            ->assertOk()
            ->assertJsonPath('data.0.score', 4)
            ->assertJsonPath('data.0.groups.2.shown', false)
            ->assertDontSee('Bayu Rekan')
            ->assertDontSee('Rahasia bawahan');
    }

    public function test_rater_fills_the_review_from_the_phone(): void
    {
        $participant = $this->participant();
        $this->service->setRaters($participant, ['rekan' => [$this->peers[0]->id]], $this->hrd);
        $this->service->open($participant->cycle, $this->hrd);
        $rater = $this->rater($participant, $this->peers[0]);

        $this->onPhone($this->peers[0])->getJson(route('api.v1.me'))->assertJsonPath('data.review360_to_fill', 1);
        $this->onPhone($this->peers[0])->getJson(route('api.v1.review360.tasks'))
            ->assertOk()
            ->assertJsonPath('data.0.employee', 'Rina Kepala')
            ->assertJsonPath('data.0.relation', 'rekan')
            ->assertJsonCount(6, 'data.0.questions');

        $this->onPhone($this->peers[0])->postJson(route('api.v1.review360.submit', $rater), ['answers' => [5, 5, 4]])->assertStatus(422);
        $this->onPhone($this->peers[1])->postJson(route('api.v1.review360.submit', $rater), ['answers' => array_fill(0, 6, 4)])->assertStatus(422);
        $this->onPhone($this->peers[0])->postJson(route('api.v1.review360.submit', $rater), ['answers' => [5, 5, 4, 4, 5, 3], 'strengths' => 'Sabar membimbing'])
            ->assertOk()
            ->assertJsonPath('data.answers', [5, 5, 4, 4, 5, 3]);

        $this->assertNotNull($rater->refresh()->submitted_at);
        $this->onPhone($this->head)->getJson(route('api.v1.review360.results'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_feature_switch_hides_the_module_everywhere(): void
    {
        FeatureSwitch::save(array_values(array_diff(array_keys(MenuAccess::FEATURES), ['review_360'])));

        $this->actingAs($this->hrd)->get(ListReview360Cycles::getUrl())->assertForbidden();
        $this->actingAs($this->peers[0]->user)->get(MyReview360::getUrl())->assertForbidden();
        $this->onPhone($this->peers[0])->getJson(route('api.v1.review360.tasks'))->assertForbidden();
    }

    public function test_web_pages_for_hrd_and_employee(): void
    {
        Livewire::actingAs($this->hrd)->test(ListReview360Cycles::class)
            ->callAction('create', ['name' => 'Penilaian 360 Semester 2', 'deadline' => today()->addWeek()->toDateString()])
            ->assertHasNoActionErrors();
        $cycle = Review360Cycle::query()->sole();
        $this->assertEquals(['atasan' => 40, 'rekan' => 30, 'bawahan' => 20, 'terkait' => 10], $cycle->weights);

        Livewire::actingAs($this->hrd)->test(ParticipantsRelationManager::class, ['ownerRecord' => $cycle, 'pageClass' => ViewReview360Cycle::class])
            ->callTableAction('add', data: ['employee_ids' => [$this->head->id]])
            ->assertHasNoTableActionErrors()
            ->assertSee('Rina Kepala');
        $this->assertSame(6, Review360Rater::query()->count(), '1 atasan + 3 rekan + 2 bawahan diusulkan otomatis.');

        Livewire::actingAs($this->hrd)->test(ViewReview360Cycle::class, ['record' => $cycle->getRouteKey()])->callAction('open');
        $this->assertSame(Review360Status::Open, $cycle->refresh()->status);

        $rater = Review360Rater::query()->where('rater_employee_id', $this->manager->id)->sole();
        Livewire::actingAs($this->manager->user)->test(MyReview360::class)
            ->assertSee('Rina Kepala')
            ->callTableAction('fill', $rater, ['answers' => [5, 4, 4, 4, 5, 4], 'strengths' => 'Teliti', 'improvements' => 'Delegasi'])
            ->assertHasNoTableActionErrors();
        $this->assertSame([5, 4, 4, 4, 5, 4], $rater->refresh()->answers);

        $this->actingAs($this->head->user)->get(ListReview360Cycles::getUrl())->assertForbidden();
        $this->actingAs($this->head->user)->get(MyReview360::getUrl())->assertOk()->assertSee('Belum ada hasil yang diterbitkan HRD.');
    }

    public function test_only_it_team_changes_the_rules(): void
    {
        Livewire::actingAs($this->hrd)->test(Review360Settings::class)->assertOk()->call('save')->assertForbidden();

        Livewire::actingAs($this->itTeam)->test(Review360Settings::class)
            ->set('data.weights.atasan', 50)
            ->call('save')
            ->assertHasErrors(['data.weights.atasan']);

        Livewire::actingAs($this->itTeam)->test(Review360Settings::class)
            ->set('data.weights', ['atasan' => 25, 'rekan' => 25, 'bawahan' => 25, 'terkait' => 25])
            ->set('data.min_raters', 2)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(['atasan' => 25, 'rekan' => 25, 'bawahan' => 25, 'terkait' => 25], Setting::get('review360.weights'));
        $this->assertSame(2, Review360Service::currentRules()['min_raters']);
    }

    private function participant(): Review360Participant
    {
        $cycle = $this->service->createCycle('Penilaian 360 Semester 2', today()->addWeek()->toDateString(), $this->hrd);

        return $cycle->participants()->create(['employee_id' => $this->head->id]);
    }

    private function rater(Review360Participant $participant, Employee $employee): Review360Rater
    {
        return $participant->raters()->where('rater_employee_id', $employee->id)->sole();
    }

    private function rate(Review360Participant $participant, Employee $rater, int $value, ?string $strengths = null): void
    {
        $this->service->submit($this->rater($participant, $rater), $rater->user, array_fill(0, 6, $value), $strengths, null);
    }

    private function onPhone(Employee $employee): static
    {
        $employee->user->device()->firstOrCreate([], ['device_id' => 'hp-'.$employee->id]);

        return $this->actingAs($employee->user, 'sanctum')->withHeader('X-Device-Id', 'hp-'.$employee->id);
    }

    private function employee(PositionLevel $level, ?Employee $supervisor, string $name, ?Department $department = null): Employee
    {
        return Employee::factory()->create([
            'name' => $name,
            'user_id' => User::factory(),
            'department_id' => ($department ?? $this->qc)->id,
            'position_id' => Position::factory()->level($level),
            'supervisor_id' => $supervisor?->id,
        ]);
    }
}
