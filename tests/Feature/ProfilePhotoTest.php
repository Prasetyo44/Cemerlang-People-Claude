<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Resources\Employees\Pages\ViewEmployee;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Foto profil karyawan: dipasang sendiri dari web/HP atau oleh HRD, tampil sebagai avatar.
 */
class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->employee = Employee::factory()->create(['user_id' => User::factory()]);
        $this->employee->user->assignRole(User::ROLE_EMPLOYEE);
    }

    public function test_employee_sets_a_photo_from_the_phone_and_it_is_cropped_square(): void
    {
        $this->asPhone()->getJson(route('api.v1.me'))->assertOk()->assertJsonPath('data.photo_version', null);

        $this->asPhone()
            ->post(route('api.v1.me.photo.store'), ['photo' => UploadedFile::fake()->image('wajah.jpg', 1200, 800)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('message', 'Foto profil diperbarui.');

        $path = $this->employee->refresh()->photo_path;
        Storage::disk('local')->assertExists($path);
        [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame([480, 480], [$width, $height]);

        $this->asPhone()->getJson(route('api.v1.me'))->assertJsonPath('data.photo_version', fn (?string $version): bool => $version !== null);
        $this->asPhone()->get(route('api.v1.me.photo'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->asPhone()->deleteJson(route('api.v1.me.photo.destroy'))->assertOk();
        $this->assertNull($this->employee->refresh()->photo_path);
        Storage::disk('local')->assertMissing($path);
        $this->asPhone()->get(route('api.v1.me.photo'))->assertNotFound();
    }

    public function test_photo_size_limit_follows_the_setting_and_non_images_are_refused(): void
    {
        Setting::put('profile.photo_max_mb', 1);

        $this->asPhone()
            ->post(route('api.v1.me.photo.store'), ['photo' => UploadedFile::fake()->image('besar.jpg')->size(1500)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('errors.photo.0', 'Foto terlalu besar. Maksimal 1 MB.');

        $this->asPhone()
            ->post(route('api.v1.me.photo.store'), ['photo' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $this->assertNull($this->employee->refresh()->photo_path);
    }

    public function test_web_profile_photo_becomes_the_panel_avatar(): void
    {
        $user = $this->employee->user;
        $this->assertNull($user->getFilamentAvatarUrl());

        Livewire::actingAs($user)->test(EditProfile::class)
            ->fillForm(['photo' => UploadedFile::fake()->image('saya.png', 300, 300)])
            ->call('save')
            ->assertHasNoFormErrors();

        $avatar = $user->refresh()->getFilamentAvatarUrl();
        $this->assertStringContainsString('/foto-profil/'.$this->employee->id, (string) $avatar);
        $this->actingAs($user)->get($avatar)->assertOk();
        $this->get('/')->assertOk()->assertSee('foto-profil/'.$this->employee->id, false);

        auth()->logout();
        $this->get($avatar)->assertRedirect();
    }

    public function test_hrd_sets_and_removes_an_employee_photo(): void
    {
        $hrd = User::factory()->create();
        $hrd->assignRole(User::ROLE_HRD);

        Livewire::actingAs($hrd)->test(ViewEmployee::class, ['record' => $this->employee->getRouteKey()])
            ->callAction('profilePhoto', ['photo' => UploadedFile::fake()->image('foto.jpg')])
            ->assertNotified('Foto profil disimpan');
        $this->assertNotNull($this->employee->refresh()->photo_path);

        Livewire::actingAs($hrd)->test(ViewEmployee::class, ['record' => $this->employee->getRouteKey()])
            ->callAction('profilePhoto', ['remove_photo' => true])
            ->assertNotified('Foto profil dihapus');
        $this->assertNull($this->employee->refresh()->photo_path);

        Livewire::actingAs($this->employee->user)->test(ViewEmployee::class, ['record' => $this->employee->getRouteKey()])
            ->assertForbidden();
    }

    private function asPhone(): static
    {
        $this->employee->user->device()->firstOrCreate([], ['device_id' => 'hp-'.$this->employee->id]);

        return $this->actingAs($this->employee->user, 'sanctum')->withHeader('X-Device-Id', 'hp-'.$this->employee->id);
    }
}
