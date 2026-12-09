<?php

return [
    'web_dosman' => [
        'api_key' => env('WEB_DOSMAN_INTEGRATION_API_KEY'),
        'allowed_ips' => array_values(array_filter(array_map('trim', explode(',', env('WEB_DOSMAN_ALLOWED_IPS', ''))))),
    ],
];
