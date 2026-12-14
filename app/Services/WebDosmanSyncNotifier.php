<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WebDosmanSyncNotifier
{
    private static bool $terminatingRegistered = false;
    private static array $pendingRevokeIds = [];
    private static ?string $pendingReason = null;

    public static function trigger(array $payload = []): bool
    {
        $url = trim((string) config('integrations.web_dosman.sync_webhook_url', ''));
        $secret = trim((string) config('integrations.web_dosman.sync_webhook_secret', ''));

        if ($url === '' || $secret === '') {
            return false;
        }

        try {
            $request = Http::connectTimeout(3)
                ->timeout(12)
                ->withHeaders(['X-Sync-Secret' => $secret]);

            $response = empty($payload)
                ? $request->post($url)
                : $request->asJson()->post($url, $payload);

            if (! $response->successful()) {
                Log::warning('Webhook sinkronisasi Web DOSMAN mengembalikan status gagal', [
                    'status' => $response->status(),
                    'reason' => $payload['reason'] ?? 'manual',
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Webhook sinkronisasi Web DOSMAN gagal dihubungi', [
                'error' => $e->getMessage(),
                'reason' => $payload['reason'] ?? 'manual',
            ]);
            return false;
        }
    }

    /**
     * Jadwalkan sinkronisasi otomatis setelah response HTTP terkirim
     * agar tidak memperlambat aksi simpan di SIMAK dan menggabungkan
     * beberapa perubahan dalam satu request menjadi 1 panggilan webhook.
     */
    public static function triggerAfterResponse(array $payload = []): void
    {
        if (isset($payload['revoke_external_id']) && $payload['revoke_external_id'] !== '') {
            self::$pendingRevokeIds[] = (string) $payload['revoke_external_id'];
        }
        if (isset($payload['revoke_external_ids']) && is_array($payload['revoke_external_ids'])) {
            foreach ($payload['revoke_external_ids'] as $id) {
                if ($id !== null && $id !== '') {
                    self::$pendingRevokeIds[] = (string) $id;
                }
            }
        }
        if (! empty($payload['reason'])) {
            self::$pendingReason = (string) $payload['reason'];
        }

        if (app()->runningInConsole()) {
            self::flushPending();
            return;
        }

        if (self::$terminatingRegistered) {
            return;
        }

        self::$terminatingRegistered = true;
        app()->terminating(function (): void {
            self::flushPending();
        });
    }

    private static function flushPending(): void
    {
        $revokeIds = array_values(array_unique(self::$pendingRevokeIds));
        $reason = self::$pendingReason;

        self::$terminatingRegistered = false;
        self::$pendingRevokeIds = [];
        self::$pendingReason = null;

        $payload = [];
        if (! empty($revokeIds)) {
            $payload['revoke_external_ids'] = $revokeIds;
        }
        if ($reason !== null) {
            $payload['reason'] = $reason;
        }

        self::trigger($payload);
    }
}
