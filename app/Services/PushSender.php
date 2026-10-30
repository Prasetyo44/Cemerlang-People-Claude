<?php

namespace App\Services;

use App\Models\UserDevice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Mengirim notifikasi ke HP lewat Firebase Cloud Messaging (FCM HTTP v1).
 * Aktif hanya bila kunci service account Firebase diisi di FIREBASE_SERVICE_ACCOUNT; bila kosong, tidak melakukan apa-apa.
 */
class PushSender
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function isConfigured(): bool
    {
        return $this->credentials() !== null;
    }

    /**
     * @param  array<string, string>  $data  dibaca aplikasi saat notifikasi diketuk, misalnya layar tujuan
     */
    public function send(UserDevice $device, string $title, ?string $body, array $data = []): bool
    {
        $credentials = $this->credentials();

        if ($credentials === null || blank($device->fcm_token)) {
            return false;
        }

        $response = Http::withToken($this->accessToken($credentials))
            ->timeout(10)
            ->post("https://fcm.googleapis.com/v1/projects/{$credentials['project_id']}/messages:send", [
                'message' => [
                    'token' => $device->fcm_token,
                    'notification' => array_filter(['title' => $title, 'body' => $body]),
                    'data' => $data,
                    'android' => ['priority' => 'high'],
                ],
            ]);

        if ($response->successful()) {
            return true;
        }

        // Token tidak berlaku lagi (aplikasi dihapus atau data aplikasi dibersihkan): jangan dikirimi lagi.
        if ($response->status() === 404 || $response->json('error.details.0.errorCode') === 'UNREGISTERED') {
            $device->forceFill(['fcm_token' => null])->save();
        } else {
            Log::warning('Push FCM gagal', ['status' => $response->status(), 'error' => $response->json('error.message')]);
        }

        return false;
    }

    /**
     * Token akses Google berlaku 1 jam; disimpan 50 menit supaya tidak dibuat ulang di setiap kiriman.
     *
     * @param  array{project_id: string, client_email: string, private_key: string, token_uri: string}  $credentials
     */
    private function accessToken(array $credentials): string
    {
        return Cache::remember('firebase.access_token.'.md5($credentials['client_email']), now()->addMinutes(50), function () use ($credentials): string {
            $now = time();
            $segments = [
                $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
                $this->base64Url(json_encode([
                    'iss' => $credentials['client_email'],
                    'scope' => self::SCOPE,
                    'aud' => $credentials['token_uri'],
                    'iat' => $now,
                    'exp' => $now + 3600,
                ])),
            ];
            openssl_sign(implode('.', $segments), $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256);
            $segments[] = $this->base64Url($signature);

            return Http::asForm()->timeout(10)->post($credentials['token_uri'], [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => implode('.', $segments),
            ])->throw()->json('access_token');
        });
    }

    /**
     * Isi file JSON service account, atau path ke file tersebut.
     *
     * @return array{project_id: string, client_email: string, private_key: string, token_uri: string}|null
     */
    private function credentials(): ?array
    {
        $raw = trim((string) config('services.firebase.service_account'));

        if ($raw === '') {
            return null;
        }

        if (! str_starts_with($raw, '{') && is_file($raw)) {
            $raw = (string) file_get_contents($raw);
        }

        $credentials = json_decode($raw, true);

        if (! is_array($credentials) || array_diff(['project_id', 'client_email', 'private_key'], array_keys($credentials)) !== []) {
            return null;
        }

        return [...$credentials, 'token_uri' => $credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token'];
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
