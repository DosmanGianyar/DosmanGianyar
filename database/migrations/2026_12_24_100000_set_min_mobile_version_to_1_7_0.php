<?php

use App\Models\AppSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_settings')) {
            return;
        }

        // Android + legacy fallback
        AppSetting::set('force_android_update', true);
        AppSetting::set('min_android_version', '1.7.0');
        AppSetting::set('latest_android_version', '1.7.0');

        AppSetting::set('force_mobile_update', true);
        AppSetting::set('min_mobile_version', '1.7.0');
        AppSetting::set('latest_mobile_version', '1.7.0');

        // iOS
        AppSetting::set('force_ios_update', true);
        AppSetting::set('min_ios_version', '1.7.0');
        AppSetting::set('latest_ios_version', '1.7.0');

        // Tambahkan v1.7.0 ke riwayat dropdown tanpa menghapus versi sebelumnya
        $raw = (string) AppSetting::get('mobile_release_history', '{}');
        $history = json_decode($raw, true);
        if (! is_array($history)) {
            $history = [];
        }
        $history['1.7.0'] = 'v1.7.0 (Build 2048 • Rombakan Prestasi & 1S1K)';
        AppSetting::set('mobile_release_history', json_encode($history, JSON_UNESCAPED_UNICODE));
    }

    public function down(): void
    {
        // Tidak mengembalikan versi minimal secara otomatis untuk keamanan produksi.
    }
};
