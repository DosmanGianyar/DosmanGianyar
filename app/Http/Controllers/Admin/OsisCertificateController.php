<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Support\AdminAccess;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Extracurricular;
use App\Models\ExtracurricularMember;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class OsisCertificateController extends Controller
{
    public const DEFAULTS = [
        'number'          => 'B.10.800.1.12.8/5642/SMAN 1 GIANYAR/DIKPORA',
        'period'          => '2026/2027',
        'city'            => 'Gianyar',
        'date'            => '28 Oktober 2026',
        'headmaster_name' => 'I Wayan Sudra Astra, S.Pd., M.Pd.',
        'headmaster_nip'  => '19710415 199703 1 007',
        'show_ttd'        => true,
    ];

    public static function getSettings(?Request $request = null): array
    {
        $settings = [
            'number'          => AppSetting::get('osis_cert_number', self::DEFAULTS['number']) ?: self::DEFAULTS['number'],
            'period'          => AppSetting::get('osis_cert_period', self::DEFAULTS['period']) ?: self::DEFAULTS['period'],
            'city'            => AppSetting::get('osis_cert_city', self::DEFAULTS['city']) ?: self::DEFAULTS['city'],
            'date'            => AppSetting::get('osis_cert_date', self::DEFAULTS['date']) ?: self::DEFAULTS['date'],
            'headmaster_name' => AppSetting::get('osis_cert_headmaster_name', self::DEFAULTS['headmaster_name']) ?: self::DEFAULTS['headmaster_name'],
            'headmaster_nip'  => AppSetting::get('osis_cert_headmaster_nip', self::DEFAULTS['headmaster_nip']) ?: self::DEFAULTS['headmaster_nip'],
            'show_ttd'        => filter_var(AppSetting::get('osis_cert_show_ttd', '1'), FILTER_VALIDATE_BOOLEAN),
        ];

        if ($request) {
            foreach (['number', 'period', 'city', 'date', 'headmaster_name', 'headmaster_nip'] as $key) {
                if ($request->filled($key)) {
                    $settings[$key] = trim((string) $request->input($key));
                }
            }
            if ($request->has('show_ttd')) {
                $settings['show_ttd'] = filter_var($request->input('show_ttd'), FILTER_VALIDATE_BOOLEAN);
            }
        }

        return $settings;
    }

    public static function formatRecipientName(?string $name): string
    {
        $clean = trim((string) $name);
        if ($clean === '') {
            return 'Nama Siswa';
        }

        // Jika seluruh huruf kapital dari Dapodik, ubah ke Title Case agar rapi pada piagam
        if ($clean === mb_strtoupper($clean, 'UTF-8')) {
            return Str::title(mb_strtolower($clean, 'UTF-8'));
        }

        return $clean;
    }

    public static function formatCertificatePosition(ExtracurricularMember $member): string
    {
        $rawPos = trim((string) ($member->position ?: $member->roleLabel()));
        $rawDiv = trim((string) ($member->division ?? ''));

        $formattedPos = str_ireplace(
            ['Sekbid ', '(Sub. ', '(Sub ', ')'],
            ['Seksi Bidang ', 'Sub ', 'Sub ', ''],
            $rawPos
        );
        $formattedPos = trim(preg_replace('/\s+/', ' ', $formattedPos) ?? $formattedPos);

        // Jika sudah sangat spesifik (mis. "Ketua Umum OSIS" atau sudah mengandung bidang)
        $lowerPos = mb_strtolower($formattedPos, 'UTF-8');
        if (
            str_contains($lowerPos, 'umum')
            || str_contains($lowerPos, 'sekretaris osis')
            || str_contains($lowerPos, 'bendahara osis')
            || str_contains($lowerPos, 'wakil ketua osis')
            || str_contains($lowerPos, 'sub akademik')
            || str_contains($lowerPos, 'sub seni')
            || str_contains($lowerPos, 'sub olahraga')
        ) {
            return $formattedPos;
        }

        // Jika Sekbid 1..10 tanpa Sub, tambahkan nama Sekbid setelah tanda " — " jika ada di division
        if ($rawDiv !== '' && str_contains($rawDiv, '—')) {
            $parts = explode('—', $rawDiv, 2);
            $bidangDesc = trim($parts[1] ?? '');
            if ($bidangDesc !== '') {
                return "{$formattedPos} ({$bidangDesc})";
            }
        }

        return $formattedPos;
    }

    public static function buildTransparentTtdDataUri(): ?string
    {
        $srcPath = public_path('img/ttd_kepsek.png');
        if (! file_exists($srcPath)) {
            return null;
        }

        $cacheDir  = storage_path('framework/cache');
        $cachePath = $cacheDir . '/ttd_kepsek_transparent_v1.png';

        if (file_exists($cachePath) && filemtime($cachePath) >= filemtime($srcPath)) {
            return 'data:image/png;base64,' . base64_encode((string) file_get_contents($cachePath));
        }

        if (! function_exists('imagecreatefrompng')) {
            return null;
        }

        $src = @imagecreatefrompng($srcPath);
        if (! $src) {
            return null;
        }

        $origW = imagesx($src);
        $origH = imagesy($src);
        $margin = 8;
        $workW = max(1, $origW - ($margin * 2));
        $workH = max(1, $origH - ($margin * 2));

        $dst = imagecreatetruecolor($workW, $workH);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefill($dst, 0, 0, $transparent);

        $minX = $workW;
        $minY = $workH;
        $maxX = 0;
        $maxY = 0;
        $hasInk = false;

        for ($x = 0; $x < $workW; $x++) {
            for ($y = 0; $y < $workH; $y++) {
                $rgba = imagecolorat($src, $x + $margin, $y + $margin);
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;
                $a = ($rgba >> 24) & 0x7F;

                $minChannel = min($r, $g, $b);
                $maxChannel = max($r, $g, $b);
                $sat = $maxChannel - $minChannel;
                $avg = ($r + $g + $b) / 3;

                // Buang latar putih & garis abu-abu tepi secara halus
                if ($a >= 115 || ($minChannel > 205 && $sat < 22)) {
                    continue;
                }

                $newAlpha = $a;
                if ($sat < 18 && $avg > 165) {
                    $ratio = min(1.0, ($avg - 165) / 45.0);
                    $newAlpha = (int) min(127, max($a, round($ratio * 127)));
                }

                if ($newAlpha < 120) {
                    $color = imagecolorallocatealpha($dst, $r, $g, $b, $newAlpha);
                    imagesetpixel($dst, $x, $y, $color);
                    $hasInk = true;
                    if ($x < $minX) $minX = $x;
                    if ($x > $maxX) $maxX = $x;
                    if ($y < $minY) $minY = $y;
                    if ($y > $maxY) $maxY = $y;
                }
            }
        }

        imagedestroy($src);

        if ($hasInk && $maxX > $minX && $maxY > $minY) {
            $cropW = ($maxX - $minX) + 1;
            $cropH = ($maxY - $minY) + 1;
            $cropped = imagecreatetruecolor($cropW, $cropH);
            imagealphablending($cropped, false);
            imagesavealpha($cropped, true);
            $transCrop = imagecolorallocatealpha($cropped, 0, 0, 0, 127);
            imagefill($cropped, 0, 0, $transCrop);
            imagecopy($cropped, $dst, 0, 0, $minX, $minY, $cropW, $cropH);
            imagedestroy($dst);
            $dst = $cropped;
        }

        if (is_dir($cacheDir) && is_writable($cacheDir)) {
            imagepng($dst, $cachePath);
        }

        ob_start();
        imagepng($dst);
        $pngBytes = ob_get_clean();
        imagedestroy($dst);

        return $pngBytes ? 'data:image/png;base64,' . base64_encode($pngBytes) : null;
    }

    public static function getStaticAssets(): array
    {
        $toBase64Png = static function (string $relPath): ?string {
            $full = public_path($relPath);
            return file_exists($full)
                ? 'data:image/png;base64,' . base64_encode(file_get_contents($full))
                : null;
        };

        $logoBaliData = $toBase64Png('img/logo-provinsi.png')
            ?? $toBase64Png('img/logo-provinsi-bali.png')
            ?? $toBase64Png('img/logo-pemprov-bali.png');

        $logoSekolahData = $toBase64Png('img/logo-dosman.png')
            ?? $toBase64Png('img/logo-sman1-gianyar.png')
            ?? $toBase64Png('img/logo_sekolah.png');

        $aksara1Data = $toBase64Png('img/aksara-bali-1.png');
        $aksara2Data = $toBase64Png('img/aksara-bali-2.png');
        $aksara3Data = $toBase64Png('img/aksara-bali-3.png');

        $kopImage = $toBase64Png('img/kop-surat-landscape-transparan.png')
            ?? $toBase64Png('img/kop-surat-landscape.png');

        $watermarkImage = $toBase64Png('img/logo-dosman.png')
            ?? $toBase64Png('img/logo_sekolah.png');

        $ttdImage = self::buildTransparentTtdDataUri() ?? $toBase64Png('img/ttd_kepsek.png');

        // Full-canvas 1122x793 SVG border & wave frame (mengelilingi seluruh piagam + gelombang besar kanan atas & kiri bawah)
        $fullFrameSvg = base64_encode(<<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1122 793" width="1122" height="793">
  <!-- Inner crisp white paper base -->
  <rect x="0" y="0" width="1122" height="793" fill="#FFFFFF"/>

  <!-- Continuous Soft Dusty-Rose Outer Frame Wrapping All 4 Sides -->
  <path d="M 0 0 L 1122 0 L 1122 793 L 0 793 Z
           M 22 22 L 22 771 L 1100 771 L 1100 22 Z"
        fill="#E3BEB4" fill-rule="evenodd"/>

  <!-- Subtle Inner Hairline Frame in Champagne Gold -->
  <rect x="22" y="22" width="1078" height="749" fill="none" stroke="#D4AF37" stroke-width="1.2" opacity="0.65"/>

  <!-- TOP-RIGHT GRAND WAVE GROUP -->
  <g>
    <!-- Soft outer blush wave flowing from top-center to bottom-right -->
    <path d="M 320 0 C 480 42, 725 6, 935 32 C 1042 46, 1088 165, 1122 365 L 1122 0 Z" fill="#E3BEB4"/>
    <!-- Warm cream curve -->
    <path d="M 380 0 C 520 46, 740 4, 955 28 C 1052 40, 1096 142, 1122 300 L 1122 0 Z" fill="#EFE0D2"/>
    <!-- Rose crimson ribbon -->
    <path d="M 445 0 C 575 42, 770 2, 975 24 C 1062 34, 1102 112, 1122 225 L 1122 0 Z" fill="#C44E62"/>
    <!-- Deep burgundy dominant corner wave -->
    <path d="M 515 0 C 640 38, 815 -4, 1000 16 C 1072 24, 1106 86, 1122 175 L 1122 0 Z" fill="#781828"/>
    <!-- Delicate Champagne Gold Accent Curve -->
    <path d="M 395 3 C 530 48, 745 8, 960 30 C 1052 42, 1097 140, 1120 285"
          fill="none" stroke="#D4AF37" stroke-width="1.6" opacity="0.8"/>
  </g>

  <!-- BOTTOM-LEFT GRAND WAVE GROUP (Exact 180° Symmetrical Mirror) -->
  <g transform="rotate(180 561 396.5)">
    <path d="M 320 0 C 480 42, 725 6, 935 32 C 1042 46, 1088 165, 1122 365 L 1122 0 Z" fill="#E3BEB4"/>
    <path d="M 380 0 C 520 46, 740 4, 955 28 C 1052 40, 1096 142, 1122 300 L 1122 0 Z" fill="#EFE0D2"/>
    <path d="M 445 0 C 575 42, 770 2, 975 24 C 1062 34, 1102 112, 1122 225 L 1122 0 Z" fill="#C44E62"/>
    <path d="M 515 0 C 640 38, 815 -4, 1000 16 C 1072 24, 1106 86, 1122 175 L 1122 0 Z" fill="#781828"/>
    <path d="M 395 3 C 530 48, 745 8, 960 30 C 1052 42, 1097 140, 1120 285"
          fill="none" stroke="#D4AF37" stroke-width="1.6" opacity="0.8"/>
  </g>

  <!-- TOP-LEFT CLASSIC SCROLLWORK CORNER ORNAMENT -->
  <g fill="none" stroke-linecap="round" stroke-linejoin="round" transform="translate(34, 34)">
    <path d="M 0 215 L 0 0 L 235 0" stroke="#6E1B24" stroke-width="2.6"/>
    <path d="M 8 215 L 8 8 L 235 8" stroke="#6E1B24" stroke-width="1.4"/>
    <path d="M 13 180 L 13 13 L 195 13" stroke="#D4AF37" stroke-width="0.9" opacity="0.85"/>
    <!-- Spiral flourishes -->
    <path d="M 8 8 C 16 48, 46 70, 70 54 C 84 44, 78 24, 62 26 C 50 28, 48 42, 59 46" stroke="#6E1B24" stroke-width="2.2"/>
    <path d="M 8 8 C 48 16, 70 46, 54 70 C 44 84, 24 78, 26 62 C 28 50, 42 48, 46 59" stroke="#6E1B24" stroke-width="2.2"/>
    <path d="M 70 22 C 92 10, 118 16, 120 32 C 122 44, 108 50, 100 41 C 95 35, 102 28, 109 32" stroke="#6E1B24" stroke-width="1.8"/>
    <path d="M 22 70 C 10 92, 16 118, 32 120 C 44 122, 50 108, 41 100 C 35 95, 28 102, 32 109" stroke="#6E1B24" stroke-width="1.8"/>
    <path d="M 46 46 C 68 68, 92 64, 96 50" stroke="#6E1B24" stroke-width="1.6"/>
    <path d="M 46 46 C 68 68, 64 92, 50 96" stroke="#6E1B24" stroke-width="1.6"/>
    <circle cx="0" cy="0" r="3.5" fill="#D4AF37" stroke="none"/>
  </g>

  <!-- BOTTOM-RIGHT CLASSIC SCROLLWORK CORNER ORNAMENT (Mirrored 180°) -->
  <g fill="none" stroke-linecap="round" stroke-linejoin="round" transform="rotate(180 561 396.5) translate(34, 34)">
    <path d="M 0 215 L 0 0 L 235 0" stroke="#6E1B24" stroke-width="2.6"/>
    <path d="M 8 215 L 8 8 L 235 8" stroke="#6E1B24" stroke-width="1.4"/>
    <path d="M 13 180 L 13 13 L 195 13" stroke="#D4AF37" stroke-width="0.9" opacity="0.85"/>
    <path d="M 8 8 C 16 48, 46 70, 70 54 C 84 44, 78 24, 62 26 C 50 28, 48 42, 59 46" stroke="#6E1B24" stroke-width="2.2"/>
    <path d="M 8 8 C 48 16, 70 46, 54 70 C 44 84, 24 78, 26 62 C 28 50, 42 48, 46 59" stroke="#6E1B24" stroke-width="2.2"/>
    <path d="M 70 22 C 92 10, 118 16, 120 32 C 122 44, 108 50, 100 41 C 95 35, 102 28, 109 32" stroke="#6E1B24" stroke-width="1.8"/>
    <path d="M 22 70 C 10 92, 16 118, 32 120 C 44 122, 50 108, 41 100 C 35 95, 28 102, 32 109" stroke="#6E1B24" stroke-width="1.8"/>
    <path d="M 46 46 C 68 68, 92 64, 96 50" stroke="#6E1B24" stroke-width="1.6"/>
    <path d="M 46 46 C 68 68, 64 92, 50 96" stroke="#6E1B24" stroke-width="1.6"/>
    <circle cx="0" cy="0" r="3.5" fill="#D4AF37" stroke="none"/>
  </g>
</svg>
SVG);

        $dividerOrnamentSvg = base64_encode(<<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 340 16" width="340" height="16">
  <line x1="10" y1="8" x2="148" y2="8" stroke="#D4AF37" stroke-width="1.4"/>
  <line x1="192" y1="8" x2="330" y2="8" stroke="#D4AF37" stroke-width="1.4"/>
  <polygon points="170,2 178,8 170,14 162,8" fill="#781828" stroke="#D4AF37" stroke-width="1.2"/>
  <circle cx="154" cy="8" r="2.2" fill="#D4AF37"/>
  <circle cx="186" cy="8" r="2.2" fill="#D4AF37"/>
</svg>
SVG);

        return [
            'kopImage'           => $kopImage,
            'logoBaliData'       => $logoBaliData,
            'logoSekolahData'    => $logoSekolahData,
            'aksara1Data'        => $aksara1Data,
            'aksara2Data'        => $aksara2Data,
            'aksara3Data'        => $aksara3Data,
            'watermarkImage'     => $watermarkImage,
            'ttdImage'           => $ttdImage,
            'fullFrameUri'       => 'data:image/svg+xml;base64,' . $fullFrameSvg,
            'dividerOrnamentUri' => 'data:image/svg+xml;base64,' . $dividerOrnamentSvg,
        ];
    }

    public function singlePdf(Request $request, ExtracurricularMember $member): Response
    {
        $this->authorizeOsisCertificateAccess();

        $member->load(['user.schoolClass', 'extracurricular']);
        if (strtoupper(trim((string) $member->extracurricular?->name)) !== 'OSIS') {
            abort(404, 'Piagam khusus OSIS hanya tersedia untuk pengurus OSIS.');
        }

        $settings = self::getSettings($request);
        $assets   = self::getStaticAssets();

        $customName     = $request->filled('custom_name') ? trim((string) $request->input('custom_name')) : null;
        $customPosition = $request->filled('custom_position') ? trim((string) $request->input('custom_position')) : null;

        $pdf = Pdf::loadView('exports.osis-piagam-pdf', [
            'members'        => collect([$member]),
            'settings'       => $settings,
            'assets'         => $assets,
            'customName'     => $customName,
            'customPosition' => $customPosition,
        ])->setPaper('a4', 'landscape');

        $slug = Str::slug($customName ?: $member->user?->name ?: 'pengurus-osis');
        return $pdf->stream("Piagam-OSIS-{$slug}.pdf");
    }

    public function batchPdf(Request $request): Response
    {
        $this->authorizeOsisCertificateAccess();

        $query = ExtracurricularMember::query()
            ->where('status', 'active')
            ->whereHas('extracurricular', fn ($q) => $q->whereRaw("LOWER(TRIM(name)) = 'osis'"))
            ->with(['user.schoolClass', 'extracurricular'])
            ->orderBy('id');

        if ($request->filled('ids')) {
            $ids = collect(explode(',', (string) $request->input('ids')))
                ->map(fn ($id) => (int) trim($id))
                ->filter(fn ($id) => $id > 0)
                ->values()
                ->all();

            if (! empty($ids)) {
                $query->whereIn('id', $ids);
            }
        }

        $members = $query->get();
        if ($members->isEmpty()) {
            abort(404, 'Belum ada data pengurus OSIS aktif.');
        }

        $settings = self::getSettings($request);
        $assets   = self::getStaticAssets();

        $pdf = Pdf::loadView('exports.osis-piagam-pdf', [
            'members'  => $members,
            'settings' => $settings,
            'assets'   => $assets,
        ])->setPaper('a4', 'landscape');

        return $pdf->stream('Piagam-Pengurus-OSIS-' . str_replace('/', '-', $settings['period']) . '.pdf');
    }

    private function authorizeOsisCertificateAccess(): void
    {
        if (AdminAccess::can('Prestasi & Ekskul')) {
            return;
        }

        $user = Auth::user();
        if ($user?->isGuru()) {
            $isPembinaOsis = Extracurricular::query()
                ->whereRaw("LOWER(TRIM(name)) = 'osis'")
                ->where(function ($q) use ($user) {
                    $q->where('pembina_id', $user->id)
                        ->orWhereHas('teachers', fn ($t) => $t->where('users.id', $user->id));
                })
                ->exists();

            if ($isPembinaOsis) {
                return;
            }
        }

        abort(403, 'Anda tidak memiliki izin mencetak Piagam OSIS.');
    }
}
