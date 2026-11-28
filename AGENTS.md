# Aturan Agen AI (Antigravity / Gemini / Claude / Cursor)

> File ini berlaku untuk SEMUA PC tempat project ini dikerjakan.
> Ikut ter-commit ke Git agar konsisten di mana pun.

## 1. WAJIB: `git pull` di awal setiap sesi

Pemilik project bekerja dari **banyak PC**. Sebelum melakukan apa pun
(membaca, mengedit, build, atau commit) pada sesi baru:

1. Jalankan `git pull --rebase --autostash` di root repository ini.
2. Jika ada konflik, **berhenti** dan laporkan ke pengguna — jangan
   menimpa perubahan dari PC lain.
3. Setelah selesai bekerja, commit & `git push` agar PC lain mendapat
   versi terbaru.

## 2. WAJIB: Aturan Versi Rilis Mobile (Android AAB, iOS & Force Update)

Setiap kali diminta membuat build **AAB (Android)** atau update untuk **Android & iOS**:

1. **Samakan versi Android & iOS (`X.Y.Z+BUILD`)**:
   - Gunakan `mobile/pubspec.yaml` (`version: X.Y.Z+BUILD`) sebagai **satu-satunya sumber kebenaran versi**.
   - Setiap membuat build AAB Android atau update iOS, naikkan versi (`X.Y.Z`) dan build number (`+BUILD`) di `mobile/pubspec.yaml`.
   - Pastikan Android (`mobile/android/app/build.gradle.kts` memakai `flutter.versionName` & `flutter.versionCode`) dan iOS (`mobile/ios/Runner/Info.plist` serta target `Runner` di `mobile/ios/Runner.xcodeproj/project.pbxproj` memakai `$(FLUTTER_BUILD_NAME)` & `$(FLUTTER_BUILD_NUMBER)`) selalu sinkron dan **tidak** di-override dengan `--build-name`/`--build-number` yang berbeda antara Android dan iOS.
   - Selalu `git commit` dan `git push origin main` perubahan `mobile/pubspec.yaml` agar build iOS (Codemagic) dan Android AAB memakai versi yang sama persis.

2. **Wajib perbarui "Versi Terbaru Saat Ini" pada halaman Force Update**:
   - Setiap kali menaikkan versi rilis mobile ke `X.Y.Z` (tanpa `+BUILD`), **selalu perbarui secara otomatis tanpa perlu diingatkan**:
     - Nilai fallback `'latest_mobile_version'` di `config/sims.php` (dan fallback di `app/Filament/Pages/MobileVersionSettingPage.php` serta `app/Http/Controllers/Api/AuthController.php` bila masih hardcoded).
     - Nilai `latest_mobile_version` di database `app_settings` pada server produksi (misalnya via `\App\Models\AppSetting::set('latest_mobile_version', 'X.Y.Z')` diikuti `php artisan optimize:clear`), agar kolom **Versi Terbaru Saat Ini** di halaman admin **Force Update Aplikasi** (`/admin/mobile-version-setting-page`) dan respons `/api/v1/app/version` selalu sinkron dengan versi terbaru.
   - **Jangan** mengubah `min_mobile_version` (**Versi Minimal Wajib**) atau mengaktifkan `force_mobile_update` secara otomatis kecuali diminta pengguna, supaya siswa/guru tidak terkunci sebelum versi baru lolos review Play Store & App Store.

## 3. Skill yang tersedia di project ini

- `.agents/skills/prompt-master/` — membuat/memperbaiki prompt untuk
  tool AI lain (LLM, Cursor, Midjourney, coding agent, dll.).
  Sumber: https://github.com/nidhinjs/prompt-master

## 4. Gaya komunikasi

- Jawab dalam Bahasa Indonesia, ringkas.
