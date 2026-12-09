<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class IntegrationApiKey
{
    public function handle(Request $request, Closure $next)
    {
        $configuredKey = (string) config('integrations.web_dosman.api_key', '');
        $providedKey = (string) $request->header('X-Integration-Key', '');

        if ($configuredKey === '' || ! hash_equals($configuredKey, $providedKey)) {
            return response()->json(['message' => 'Integrasi tidak memiliki API key yang valid.'], 401);
        }

        $allowedIps = config('integrations.web_dosman.allowed_ips', []);
        if (! empty($allowedIps) && ! in_array($request->ip(), $allowedIps, true)) {
            return response()->json(['message' => 'Alamat IP tidak diizinkan.'], 403);
        }

        return $next($request);
    }
}
