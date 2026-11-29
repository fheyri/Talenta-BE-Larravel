<?php

namespace App\Services;

use App\Models\JobListing;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FirebaseNotificationService
{
    /**
     * Kirim notifikasi lowongan baru via FCM HTTP v1 ke topic `lowongan_baru`.
     */
    public function sendJobNotification(JobListing $job, string $pesanNotifikasi): bool
    {
        try {
            $credentials = $this->getServiceAccountCredentials();
            if (!$credentials) {
                Log::warning('[FCM] Firebase Service Account belum dikonfigurasi. Notifikasi push dilewati.');
                return false;
            }

            $projectId = $credentials['project_id'] ?? null;
            if (!$projectId) {
                Log::warning('[FCM] project_id tidak ditemukan pada Service Account.');
                return false;
            }

            $accessToken = $this->getOAuth2AccessToken($credentials);
            if (!$accessToken) {
                Log::error('[FCM] Gagal mendapatkan OAuth2 Access Token dari Google.');
                return false;
            }

            $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

            $payload = [
                'message' => [
                    'topic' => 'lowongan_baru',
                    'notification' => [
                        'title' => 'Lowongan Baru',
                        'body' => $pesanNotifikasi,
                    ],
                    'data' => [
                        'type' => 'lowongan',
                        'lowongan_id' => (string) $job->id,
                        'company' => (string) ($job->company?->nama ?? 'Perusahaan Mitra'),
                        'title' => (string) $job->judul,
                    ],
                    'android' => [
                        'notification' => [
                            'channel_id' => 'lowongan_v2',
                            'sound' => 'notif_sound',
                            'default_sound' => false,
                        ],
                    ],
                    'apns' => [
                        'payload' => [
                            'aps' => [
                                'sound' => 'notif_sound.wav',
                            ],
                        ],
                    ],
                ],
            ];

            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->post($url, $payload);

            if ($response->successful()) {
                Log::info("[FCM] Berhasil mengirim push notification lowongan ID: {$job->id} ke topic lowongan_baru.", $response->json());
                return true;
            }

            Log::error("[FCM] Gagal mengirim FCM. Status: {$response->status()} - {$response->body()}");
            return false;
        } catch (\Throwable $e) {
            Log::error('[FCM] Exception saat mengirim push notification: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);
            return false;
        }
    }

    /**
     * Membaca kredensial service account dari file atau env.
     */
    private function getServiceAccountCredentials(): ?array
    {
        $rawJson = env('FIREBASE_SERVICE_ACCOUNT_JSON');
        if ($rawJson) {
            $decoded = json_decode($rawJson, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $filePath = env('FIREBASE_CREDENTIALS');
        if (!$filePath) {
            $defaultPath = storage_path('app/firebase-service-account.json');
            if (file_exists($defaultPath)) {
                $filePath = $defaultPath;
            }
        }

        if ($filePath && file_exists($filePath)) {
            $content = file_get_contents($filePath);
            $decoded = json_decode($content, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * Membuat Google OAuth2 Access Token menggunakan JWT signing (OpenSSL).
     */
    private function getOAuth2AccessToken(array $credentials): ?string
    {
        $now = time();
        $clientEmail = $credentials['client_email'] ?? '';
        $privateKey = $credentials['private_key'] ?? '';

        if (empty($clientEmail) || empty($privateKey)) {
            return null;
        }

        $header = [
            'alg' => 'RS256',
            'typ' => 'JWT',
        ];

        $claim = [
            'iss' => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'exp' => $now + 3600,
            'iat' => $now,
        ];

        $encodedHeader = $this->base64UrlEncode(json_encode($header));
        $encodedClaim = $this->base64UrlEncode(json_encode($claim));
        $signingInput = "{$encodedHeader}.{$encodedClaim}";

        $signature = '';
        $success = openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (!$success) {
            Log::error('[FCM] Gagal menandatangani JWT dengan OpenSSL.');
            return null;
        }

        $jwt = $signingInput . '.' . $this->base64UrlEncode($signature);

        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]);

        if ($response->successful()) {
            return $response->json('access_token');
        }

        Log::error('[FCM] Gagal menukar JWT dengan Access Token: ' . $response->body());
        return null;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}

