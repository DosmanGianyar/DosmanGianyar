<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WebDosmanSyncNotifier
{
    public static function trigger(): bool
    {
        $url = trim((string) config('integrations.web_dosman.sync_webhook_url', ''));
        $secret = trim((string) config('integrations.web_dosman.sync_webhook_secret', ''));

        if ($url === '' || $secret === '') {
            return false;
        }

        try {
            $response = Http::connectTimeout(2)
                ->timeout(3)
                ->withHeaders(['X-Sync-Secret' => $secret])
                ->post($url);

            if (! $response->successful()) {
                Log::warning('Webhook sinkronisasi Web DOSMAN mengembalikan status gagal', [
                    'status' => $response->status(),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Webhook sinkronisasi Web DOSMAN gagal dihubungi', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }
}
