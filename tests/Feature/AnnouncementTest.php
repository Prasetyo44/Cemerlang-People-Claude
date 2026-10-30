<?php

namespace Tests\Feature;

use App\Filament\Resources\Announcements\AnnouncementResource;
use App\Filament\Resources\Announcements\Pages\ManageAnnouncements;
use App\Filament\Widgets\LatestAnnouncementsWidget;
use App\Models\Announcement;
use App\Models\Employee;
use App\Models\User;
use App\Notifications\AnnouncementPublished;
use App\Services\AnnouncementService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

    private Employee $staff;

    private Employee $otherBranchStaff;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seed(RoleSeeder::class);

        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        Employee::factory()->create(['user_id' => $this->hrd->id]);

        $this->staff = Employee::factory()->create(['user_id' => User::factory()]);
        $this->otherBranchStaff = Employee::factory()->create(['user_id' => User::factory()]);
    }

    public function test_staff_only_see_published_unexpired_announcements_meant_for_them(): void
    {
        $forEveryone = Announcement::factory()->create(['title' => 'Untuk semua']);
        $forMyBranch = Announcement::factory()->create(['title' => 'Untuk cabang saya', 'branch_id' => $this->staff->branch_id]);
        Announcement::factory()->create(['title' => 'Untuk cabang lain', 'branch_id' => $this->otherBranchStaff->branch_id]);
        Announcement::factory()->draft()->create(['title' => 'Masih draf']);
        Announcement::factory()->create(['title' => 'Sudah lewat', 'expires_on' => today()->subDay()]);
        $pinned = Announcement::factory()->create(['title' => 'Disematkan', 'is_pinned' => true, 'published_at' => now()->subWeek()]);

        $visible = Announcement::query()->visibleTo($this->staff)->pluck('id')->all();

        $this->assertSame($pinned->id, $visible[0], 'Yang disematkan selalu paling atas.');
        $this->assertEqualsCanonicalizing([$pinned->id, $forEveryone->id, $forMyBranch->id], $visible);
        $this->assertSame(6, Announcement::query()->count());

        $this->actingAs($this->staff->user);
        Livewire::test(ManageAnnouncements::class)
            ->assertCanSeeTableRecords([$forEveryone, $forMyBranch, $pinned])
            ->assertSee('Untuk semua')
            ->assertDontSee('Untuk cabang lain')
            ->assertDontSee('Masih draf')
            ->assertDontSee('Sudah lewat');
        $this->get(AnnouncementResource::getUrl('view', ['record' => $forEveryone]))->assertOk()->assertSee('Untuk semua');
    }

    public function test_staff_cannot_create_or_open_drafts(): void
    {
        $draft = Announcement::factory()->draft()->create();

        $this->actingAs($this->staff->user);

        Livewire::test(ManageAnnouncements::class)->assertActionHidden('create');
        $this->get(AnnouncementResource::getUrl('view', ['record' => $draft]))->assertNotFound();
    }

    public function test_hrd_publishes_and_only_the_target_audience_is_notified_once(): void
    {
        $this->actingAs($this->hrd);

        Livewire::test(ManageAnnouncements::class)
            ->callAction('create', data: [
                'title' => 'Rapat cabang',
                'body' => 'Rapat jam 9.',
                'branch_id' => $this->staff->branch_id,
                'publish_now' => true,
            ])
            ->assertHasNoActionErrors();

        $announcement = Announcement::query()->sole();
        $this->assertTrue($announcement->isPublished());
        $this->assertSame($this->hrd->id, $announcement->created_by_user_id);

        Notification::assertSentTo($this->staff->user, AnnouncementPublished::class);
        Notification::assertNotSentTo([$this->otherBranchStaff->user, $this->hrd], AnnouncementPublished::class);

        app(AnnouncementService::class)->publish($announcement->refresh());
        Notification::assertSentToTimes($this->staff->user, AnnouncementPublished::class, 1);
    }

    public function test_hrd_can_save_a_draft_and_publish_it_later(): void
    {
        $this->actingAs($this->hrd);

        Livewire::test(ManageAnnouncements::class)
            ->callAction('create', data: ['title' => 'Draf dulu', 'body' => 'Isi.', 'publish_now' => false])
            ->assertHasNoActionErrors();

        $announcement = Announcement::query()->sole();
        $this->assertNull($announcement->published_at);
        Notification::assertNothingSent();

        Livewire::test(ManageAnnouncements::class)->callTableAction('publish', $announcement);

        $this->assertTrue($announcement->refresh()->isPublished());
        Notification::assertSentTo([$this->staff->user, $this->otherBranchStaff->user], AnnouncementPublished::class);
    }

    public function test_dashboard_widget_shows_only_when_there_is_something_to_read(): void
    {
        $this->actingAs($this->staff->user);
        $this->assertFalse(LatestAnnouncementsWidget::canView());

        Announcement::factory()->create(['title' => 'Info gaji', 'body' => 'Gaji cair tanggal 25.']);

        $this->assertTrue(LatestAnnouncementsWidget::canView());
        Livewire::test(LatestAnnouncementsWidget::class)->assertSee('Pengumuman terbaru')->assertSee('Info gaji');
    }
}
