<?php

namespace Tests\Feature;

use App\Filament\Pages\Backups;
use App\Models\User;
use App\Services\BackupService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    /** Tanpa transaksi pembungkus: VACUUM INTO tidak bisa berjalan di dalam transaksi. */
    use DatabaseMigrations;

    private BackupService $backups;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->backups = new class extends BackupService
        {
            public function directory(): string
            {
                return storage_path('framework/testing/cadangan');
            }
        };
        $this->app->instance(BackupService::class, $this->backups);
        File::deleteDirectory($this->backups->directory());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->backups->directory());
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_backup_contains_the_database_and_a_readme(): void
    {
        $this->artisan('cadangan:buat')->assertSuccessful();

        $backup = $this->backups->all()->sole();
        $zip = new ZipArchive;
        $zip->open($this->backups->directory().'/'.$backup['name']);

        $this->assertNotFalse($zip->locateName('database.sqlite'));
        $this->assertStringContainsString('data pribadi dan gaji', (string) $zip->getFromName('BACA-SAYA.txt'));
        $zip->close();
    }

    public function test_backups_older_than_two_weeks_are_removed(): void
    {
        CarbonImmutable::setTestNow('2026-10-01 01:30:00');
        $this->backups->create();
        touch($this->backups->directory().'/'.$this->backups->all()->sole()['name'], CarbonImmutable::now()->getTimestamp());

        CarbonImmutable::setTestNow('2026-10-20 01:30:00');
        $this->backups->create();

        $this->assertCount(1, $this->backups->all());
        $this->assertStringContainsString('2026-10-20', $this->backups->all()->sole()['name']);
    }

    public function test_only_the_it_team_can_open_the_page_and_download(): void
    {
        $name = $this->backups->create();
        $itTeam = User::factory()->create();
        $itTeam->assignRole(User::ROLE_SUPER_ADMIN);
        $hrd = User::factory()->create();
        $hrd->assignRole(User::ROLE_HRD);

        $this->actingAs($hrd)->get(route('backups.download', $name))->assertForbidden();
        $this->actingAs($hrd)->get(Backups::getUrl())->assertForbidden();

        $this->actingAs($itTeam)->get(Backups::getUrl())->assertOk()->assertSee('Unduh');
        $this->actingAs($itTeam)->get(route('backups.download', $name))->assertOk()->assertDownload($name);
        $this->actingAs($itTeam)->get(route('backups.download', 'cadangan-..-.env'))->assertNotFound();
    }

    public function test_it_team_can_create_a_backup_from_the_page(): void
    {
        $itTeam = User::factory()->create();
        $itTeam->assignRole(User::ROLE_SUPER_ADMIN);

        Livewire::actingAs($itTeam)->test(Backups::class)->callAction('create')->assertNotified('Cadangan dibuat');

        $this->assertCount(1, $this->backups->all());
    }
}
