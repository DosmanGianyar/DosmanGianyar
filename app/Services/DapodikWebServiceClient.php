<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

class DapodikWebServiceClient
{
    public const KEY_URL = 'dapodik_url';
    public const KEY_NPSN = 'dapodik_npsn';
    public const KEY_TOKEN_ENCRYPTED = 'dapodik_token_encrypted';
    public const KEY_OVERWRITE_CONTACT = 'dapodik_overwrite_contact';
    public const KEY_SYNC_HOMEROOM = 'dapodik_sync_homeroom';
    public const KEY_SYNC_GTK = 'dapodik_sync_gtk';
    public const KEY_SYNC_SUBJECTS = 'dapodik_sync_subjects';
    public const KEY_SYNC_ROOMS = 'dapodik_sync_rooms';
    public const KEY_LAST_CONNECTION = 'dapodik_last_connection';
    public const KEY_LAST_SYNC = 'dapodik_last_sync';
    public const KEY_SCHOOL_PROFILE = 'school_profile';

    public function getConfig(): array
    {
        $lastConnection = AppSetting::get(self::KEY_LAST_CONNECTION);
        $lastSync = AppSetting::get(self::KEY_LAST_SYNC);
        $schoolProfile = AppSetting::get(self::KEY_SCHOOL_PROFILE);

        return [
            'url'               => (string) AppSetting::get(self::KEY_URL, ''),
            'npsn'              => (string) AppSetting::get(self::KEY_NPSN, ''),
            'has_token'         => filled($this->getDecryptedToken()),
            'overwrite_contact' => (bool) AppSetting::get(self::KEY_OVERWRITE_CONTACT, true),
            'sync_homeroom'     => (bool) AppSetting::get(self::KEY_SYNC_HOMEROOM, true),
            'sync_gtk'          => (bool) AppSetting::get(self::KEY_SYNC_GTK, true),
            'sync_subjects'     => (bool) AppSetting::get(self::KEY_SYNC_SUBJECTS, true),
            'sync_rooms'        => (bool) AppSetting::get(self::KEY_SYNC_ROOMS, false),
            'last_connection'   => is_array($lastConnection) ? $lastConnection : null,
            'last_sync'         => is_array($lastSync) ? $lastSync : null,
            'school_profile'    => is_array($schoolProfile) ? $schoolProfile : null,
        ];
    }

    public function saveConfig(array $input): void
    {
        $rawUrl = trim((string) ($input['url'] ?? $input['dapodik_url'] ?? ''));
        $url = $rawUrl !== '' ? $this->normalizeUrl($rawUrl) : '';

        $rawNpsn = (string) ($input['npsn'] ?? $input['dapodik_npsn'] ?? '');
        $npsn = preg_replace('/\D/', '', $rawNpsn) ?? '';

        $overwriteContact = (bool) ($input['overwrite_contact'] ?? $input['dapodik_overwrite_contact'] ?? true);
        $syncHomeroom = (bool) ($input['sync_homeroom'] ?? $input['dapodik_sync_homeroom'] ?? true);
        $syncGtk = (bool) ($input['sync_gtk'] ?? $input['dapodik_sync_gtk'] ?? true);
        $syncSubjects = (bool) ($input['sync_subjects'] ?? $input['dapodik_sync_subjects'] ?? true);
        $syncRooms = (bool) ($input['sync_rooms'] ?? $input['dapodik_sync_rooms'] ?? false);

        AppSetting::set(self::KEY_URL, $url);
        AppSetting::set(self::KEY_NPSN, $npsn);
        AppSetting::set(self::KEY_OVERWRITE_CONTACT, $overwriteContact);
        AppSetting::set(self::KEY_SYNC_HOMEROOM, $syncHomeroom);
        AppSetting::set(self::KEY_SYNC_GTK, $syncGtk);
        AppSetting::set(self::KEY_SYNC_SUBJECTS, $syncSubjects);
        AppSetting::set(self::KEY_SYNC_ROOMS, $syncRooms);

        $rawToken = trim((string) ($input['token'] ?? $input['dapodik_token'] ?? ''));
        if ($rawToken !== '') {
            AppSetting::set(self::KEY_TOKEN_ENCRYPTED, Crypt::encryptString($rawToken));
        }
    }

    public function getDecryptedToken(): ?string
    {
        $encrypted = AppSetting::get(self::KEY_TOKEN_ENCRYPTED);
        if (! is_string($encrypted) || trim($encrypted) === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return null;
        }
    }

    public function normalizeUrl(string $rawUrl): string
    {
        $url = trim($rawUrl);
        if ($url === '') {
            throw new \InvalidArgumentException('Alamat URL / IP Web Service Dapodik wajib diisi.');
        }

        if (! preg_match('#^[a-zA-Z][a-zA-Z0-9+\-.]*://#', $url)) {
            $url = 'http://' . $url;
        }

        $parsed = parse_url($url);
        if ($parsed === false || empty($parsed['scheme']) || empty($parsed['host'])) {
            throw new \InvalidArgumentException('Format URL Web Service Dapodik tidak valid.');
        }

        $scheme = strtolower($parsed['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new \InvalidArgumentException('URL Web Service Dapodik hanya mendukung protokol http atau https.');
        }

        $host = strtolower($parsed['host']);
        if ($host === '169.254.169.254') {
            throw new \InvalidArgumentException('Host URL Web Service Dapodik tidak diizinkan.');
        }

        $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
        $path = trim((string) ($parsed['path'] ?? ''), '/');
        if ($path !== '') {
            $path = preg_replace('#(?:^|/)WebService(?:/[A-Za-z0-9_]+)?$#i', '', $path) ?? $path;
            $path = trim($path, '/');
        }

        return "{$scheme}://{$host}{$port}" . ($path !== '' ? "/{$path}" : '');
    }

    public function request(string $endpoint, ?string $url = null, ?string $npsn = null, ?string $token = null): array
    {
        $resolvedUrl = $url !== null && trim($url) !== ''
            ? $this->normalizeUrl($url)
            : $this->normalizeUrl((string) AppSetting::get(self::KEY_URL, ''));

        $resolvedNpsn = preg_replace('/\D/', '', (string) ($npsn ?? AppSetting::get(self::KEY_NPSN, ''))) ?? '';
        if ($resolvedNpsn === '') {
            throw new \RuntimeException('NPSN sekolah belum diisi. Silakan lengkapi NPSN terlebih dahulu.');
        }

        $resolvedToken = trim((string) ($token ?? ''));
        if ($resolvedToken === '') {
            $resolvedToken = (string) ($this->getDecryptedToken() ?? '');
        }
        if ($resolvedToken === '') {
            throw new \RuntimeException('Token Web Service Dapodik belum diatur. Salin token dari aplikasi Dapodik terlebih dahulu.');
        }

        $endpoint = ltrim($endpoint, '/');
        $target = "{$resolvedUrl}/WebService/{$endpoint}";

        try {
            $response = Http::withToken($resolvedToken)
                ->acceptJson()
                ->connectTimeout(8)
                ->timeout(60)
                ->get($target, ['npsn' => $resolvedNpsn]);
        } catch (ConnectionException $e) {
            throw new \RuntimeException(
                "Tidak dapat terhubung ke Web Service Dapodik ({$resolvedUrl}). Pastikan aplikasi Dapodik aktif, port 5774 terbuka pada firewall, dan jaringan antara server SIMAK & komputer Dapodik terhubung. ({$e->getMessage()})"
            );
        }

        $status = $response->status();
        if (in_array($status, [401, 403], true)) {
            throw new \RuntimeException(
                "Akses ditolak oleh Dapodik (HTTP {$status}). Periksa kembali Token Web Service, NPSN, dan pastikan IP server SIMAK sudah terdaftar pada menu Pengaturan → Web Service di aplikasi Dapodik."
            );
        }

        $json = $response->json();
        if (! is_array($json)) {
            $snippet = mb_substr(trim((string) $response->body()), 0, 160);
            throw new \RuntimeException(
                "Respons Web Service Dapodik tidak valid (HTTP {$status}, bukan JSON). {$snippet}"
            );
        }

        if (isset($json['success']) && $json['success'] === false) {
            $msg = (string) ($json['message'] ?? $json['error'] ?? 'Permintaan ditolak oleh Web Service Dapodik.');
            throw new \RuntimeException("Dapodik mengembalikan error: {$msg}. Periksa Token & NPSN Anda.");
        }

        if (isset($json['error']) && is_string($json['error']) && trim($json['error']) !== '') {
            throw new \RuntimeException("Dapodik mengembalikan error: {$json['error']}. Periksa Token & NPSN Anda.");
        }

        if ($response->failed()) {
            $msg = (string) ($json['message'] ?? "HTTP {$status}");
            throw new \RuntimeException("Gagal mengambil data {$endpoint} dari Dapodik ({$msg}).");
        }

        return $json;
    }

    public function testConnection(?string $url = null, ?string $npsn = null, ?string $token = null): array
    {
        $json = $this->request('getSekolah', $url, $npsn, $token);

        $school = null;
        if (isset($json['rows']) && is_array($json['rows'])) {
            $school = array_is_list($json['rows']) ? ($json['rows'][0] ?? null) : $json['rows'];
        } elseif (array_is_list($json)) {
            $school = $json[0] ?? null;
        } else {
            $school = $json;
        }

        if (! is_array($school) || (empty($school['nama']) && empty($school['npsn']) && empty($school['sekolah_id']))) {
            throw new \RuntimeException('Koneksi ke Dapodik terhubung, namun data sekolah tidak ditemukan pada respons getSekolah. Pastikan NPSN sesuai dengan database Dapodik.');
        }

        $resolvedNpsn = (string) ($school['npsn'] ?? ($npsn ?: AppSetting::get(self::KEY_NPSN, '')));
        $resolvedSemester = (string) ($school['semester_id'] ?? ($json['semester_id'] ?? ''));

        $info = [
            'tested_at'   => now()->toIso8601String(),
            'school_name' => (string) ($school['nama'] ?? '-'),
            'npsn'        => $resolvedNpsn,
            'address'     => (string) ($school['alamat_jalan'] ?? ''),
            'semester_id' => $resolvedSemester,
        ];

        $profile = [
            'sekolah_id'        => (string) ($school['sekolah_id'] ?? ''),
            'nama'              => (string) ($school['nama'] ?? '-'),
            'npsn'              => $resolvedNpsn,
            'nss'               => (string) ($school['nss'] ?? ''),
            'bentuk_pendidikan' => (string) ($school['bentuk_pendidikan_id_str'] ?? $school['bentuk_pendidikan'] ?? ''),
            'status_sekolah'    => (string) ($school['status_sekolah_str'] ?? $school['status_sekolah'] ?? ''),
            'alamat_jalan'      => (string) ($school['alamat_jalan'] ?? ''),
            'rt'                => (string) ($school['rt'] ?? ''),
            'rw'                => (string) ($school['rw'] ?? ''),
            'desa_kelurahan'    => (string) ($school['desa_kelurahan'] ?? $school['nama_wilayah'] ?? ''),
            'kecamatan'         => (string) ($school['kecamatan'] ?? ''),
            'kabupaten_kota'    => (string) ($school['kabupaten_kota'] ?? ''),
            'provinsi'          => (string) ($school['provinsi'] ?? ''),
            'kode_pos'          => (string) ($school['kode_pos'] ?? ''),
            'lintang'           => $school['lintang'] ?? null,
            'bujur'             => $school['bujur'] ?? null,
            'nomor_telepon'     => (string) ($school['nomor_telepon'] ?? ''),
            'email'             => (string) ($school['email'] ?? ''),
            'website'           => (string) ($school['website'] ?? ''),
            'semester_id'       => $resolvedSemester,
            'synced_at'         => now()->toIso8601String(),
        ];

        AppSetting::set(self::KEY_LAST_CONNECTION, $info);
        AppSetting::set(self::KEY_SCHOOL_PROFILE, $profile);

        return $info;
    }

    public function fetchRombonganBelajar(?string $url = null, ?string $npsn = null, ?string $token = null): array
    {
        $json = $this->request('getRombonganBelajar', $url, $npsn, $token);

        return $this->extractRows($json);
    }

    public function fetchPesertaDidik(?string $url = null, ?string $npsn = null, ?string $token = null): array
    {
        $json = $this->request('getPesertaDidik', $url, $npsn, $token);

        return $this->extractRows($json);
    }

    public function fetchGtk(?string $url = null, ?string $npsn = null, ?string $token = null): array
    {
        $json = $this->request('getGtk', $url, $npsn, $token);

        return $this->extractRows($json);
    }

    private function extractRows(array $json): array
    {
        if (isset($json['rows']) && is_array($json['rows'])) {
            return array_is_list($json['rows']) ? $json['rows'] : [$json['rows']];
        }

        return array_is_list($json) ? $json : [];
    }
}
