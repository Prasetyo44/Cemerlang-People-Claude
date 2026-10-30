<?php

namespace Tests\Feature\Api;

use App\Jobs\SendPushNotification;
use App\Models\Employee;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\PushSender;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->user = Employee::factory()->create(['user_id' => User::factory()])->user;
        $this->user->device()->create(['device_id' => 'hp-satu']);
        $this->actingAs($this->user, 'sanctum')->withHeader('X-Device-Id', 'hp-satu');
    }

    public function test_phone_registers_its_token_and_logout_forgets_it(): void
    {
        $this->postJson(route('api.v1.notifications.push-token'), ['token' => ''])->assertUnprocessable();
        $this->postJson(route('api.v1.notifications.push-token'), ['token' => 'fcm-token-1'])->assertOk();
        $this->assertSame('fcm-token-1', $this->user->device->refresh()->fcm_token);

        $this->app['auth']->forgetGuards();
        $this->withToken($this->user->createToken('hp')->plainTextToken)->postJson(route('api.v1.auth.logout'))->assertOk();
        $this->assertNull($this->user->device->refresh()->fcm_token, 'HP yang sudah logout tidak dikirimi notifikasi.');
    }

    public function test_every_bell_notification_is_pushed_to_the_phone_when_firebase_is_set_up(): void
    {
        Bus::fake();
        $this->user->device->update(['fcm_token' => 'fcm-token-1']);

        $this->user->notify(new ActivityNotice('Slip gaji Oktober 2026 sudah tersedia', 'Gaji dibayar 28 Oktober 2026.', '/slip-gaji'));
        Bus::assertNotDispatchedAfterResponse(SendPushNotification::class);

        config(['services.firebase.service_account' => $this->serviceAccount()]);
        $this->user->notify(new ActivityNotice('Slip gaji Oktober 2026 sudah tersedia', 'Gaji dibayar 28 Oktober 2026.', url('/slip-gaji')));

        Bus::assertDispatchedAfterResponse(SendPushNotification::class, fn (SendPushNotification $job): bool => $job->title === 'Slip gaji Oktober 2026 sudah tersedia'
            && $job->data['screen'] === 'payslips'
            && $this->user->notifications()->whereKey($job->data['notification_id'])->exists());
    }

    public function test_sender_signs_in_to_google_and_drops_a_token_that_no_longer_exists(): void
    {
        config(['services.firebase.service_account' => $this->serviceAccount()]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'akses-google', 'expires_in' => 3599]),
            'fcm.googleapis.com/*' => Http::sequence()
                ->push(['name' => 'projects/cemerlang-people/messages/1'])
                ->push(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404),
        ]);
        $device = $this->user->device;
        $device->update(['fcm_token' => 'fcm-token-1']);

        (new SendPushNotification($device->id, 'Cuti disetujui', null, ['screen' => 'requests']))->handle(app(PushSender::class));

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://oauth2.googleapis.com/token'
            && count(explode('.', $request['assertion'])) === 3);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://fcm.googleapis.com/v1/projects/cemerlang-people/messages:send'
            && $request->hasHeader('Authorization', 'Bearer akses-google')
            && $request['message']['token'] === 'fcm-token-1'
            && $request['message']['notification'] === ['title' => 'Cuti disetujui']
            && $request['message']['data'] === ['screen' => 'requests']);
        $this->assertSame('fcm-token-1', $device->refresh()->fcm_token);

        (new SendPushNotification($device->id, 'Cuti disetujui', null, []))->handle(app(PushSender::class));
        $this->assertNull($device->refresh()->fcm_token);
        Http::assertSentCount(3);
    }

    private function serviceAccount(): string
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $privateKey);

        return json_encode([
            'type' => 'service_account',
            'project_id' => 'cemerlang-people',
            'client_email' => 'push@cemerlang-people.iam.gserviceaccount.com',
            'private_key' => $privateKey,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]);
    }
}
