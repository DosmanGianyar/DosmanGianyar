<?php

return [
    /*
    |--------------------------------------------------------------------------
    | SIMS Mobile Version & Force Update Config (Android & iOS Terpisah)
    |--------------------------------------------------------------------------
    */

    // Legacy fallback (tetap dipertahankan untuk kompatibilitas mundur)
    'min_mobile_version'    => env('MIN_MOBILE_VERSION', '1.7.0'),
    'latest_mobile_version' => env('LATEST_MOBILE_VERSION', '1.7.0'),
    'force_mobile_update'   => (bool) env('FORCE_MOBILE_UPDATE', true),

    // Android (Google Play Store)
    'force_android_update'   => (bool) env('FORCE_ANDROID_UPDATE', env('FORCE_MOBILE_UPDATE', true)),
    'min_android_version'    => env('MIN_ANDROID_VERSION', env('MIN_MOBILE_VERSION', '1.7.0')),
    'latest_android_version' => env('LATEST_ANDROID_VERSION', env('LATEST_MOBILE_VERSION', '1.7.0')),
    'play_store_url'         => env('PLAY_STORE_URL', 'https://play.google.com/store/apps/details?id=com.sman1gianyar.sims_mobile'),

    // iOS (Apple App Store)
    'force_ios_update'   => (bool) env('FORCE_IOS_UPDATE', true),
    'min_ios_version'    => env('MIN_IOS_VERSION', '1.7.0'),
    'latest_ios_version' => env('LATEST_IOS_VERSION', '1.7.0'),
    'app_store_url'      => env('APP_STORE_URL', 'https://apps.apple.com/'),

    // Daftar riwayat rilis awal (akan digabung otomatis dengan pubspec.yaml & riwayat build di DB)
    'known_versions' => [
        '1.7.0' => 'v1.7.0 (Build 2048 • Rombakan Prestasi & 1S1K)',
        '1.6.5' => 'v1.6.5 (Build 2047 • AAB)',
        '1.6.4' => 'v1.6.4 (Build 2046)',
        '1.6.3' => 'v1.6.3',
        '1.6.2' => 'v1.6.2',
        '1.6.1' => 'v1.6.1',
        '1.6.0' => 'v1.6.0',
        '1.5.9' => 'v1.5.9',
        '1.5.8' => 'v1.5.8',
    ],
];
