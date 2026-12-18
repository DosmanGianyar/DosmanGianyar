<?php

return [
    'web_dosman' => [
        'api_key' => env('WEB_DOSMAN_INTEGRATION_API_KEY'),
        'allowed_ips' => array_values(array_filter(array_map('trim', explode(',', env('WEB_DOSMAN_ALLOWED_IPS', ''))))),
        'sync_webhook_url' => env('WEB_DOSMAN_SYNC_WEBHOOK_URL'),
        'sync_webhook_secret' => env('WEB_DOSMAN_SYNC_WEBHOOK_SECRET', env('WEB_DOSMAN_INTEGRATION_API_KEY')),
    ],

    'erapor' => [
        'bridge_url'    => env('ERAPOR_BRIDGE_URL', 'http://192.168.50.248/simak-leger-bridge.php'),
        'bridge_secret' => env('ERAPOR_BRIDGE_SECRET', ''),
    ],
];
