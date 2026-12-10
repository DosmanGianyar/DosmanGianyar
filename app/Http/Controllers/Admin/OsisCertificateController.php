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
        'show_ttd'        => false,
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
            'show_ttd'        => filter_var(AppSetting::get('osis_cert_show_ttd', '0'), FILTER_VALIDATE_BOOLEAN),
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

    public static function getStaticAssets(): array
    {
        $toBase64Png = static function (string $relPath): ?string {
            $full = public_path($relPath);
            return file_exists($full)
                ? 'data:image/png;base64,' . base64_encode(file_get_contents($full))
                : null;
        };

        $kopImage = $toBase64Png('img/kop-surat-landscape-transparan.png')
            ?? $toBase64Png('img/kop-surat-landscape.png');

        $watermarkImage = $toBase64Png('img/logo-dosman.png')
            ?? $toBase64Png('img/logo_sekolah.png');

        $ttdImage = $toBase64Png('img/ttd_kepsek.png');

        // SVG Wave Kanan Atas
        $topRightWaveSvg = base64_encode(<<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 560 290" width="560" height="290">
  <path d="M 110 0 C 210 55, 390 12, 560 225 L 560 0 Z" fill="#EFE2D3"/>
  <path d="M 155 0 C 245 45, 420 5, 560 155 L 560 0 Z" fill="#C95866"/>
  <path d="M 205 0 C 295 45, 445 0, 560 112 L 560 0 Z" fill="#781928"/>
  <path d="M 544 105 C 552 155, 550 220, 560 290 L 560 95 Z" fill="#EBDACA"/>
</svg>
SVG);

        // SVG Wave Kiri Bawah
        $bottomLeftWaveSvg = base64_encode(<<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 560 290" width="560" height="290">
  <path d="M 0 65 C 170 278, 350 235, 450 290 L 0 290 Z" fill="#EFE2D3"/>
  <path d="M 0 135 C 140 285, 315 245, 405 290 L 0 290 Z" fill="#C95866"/>
  <path d="M 0 178 C 115 290, 265 245, 355 290 L 0 290 Z" fill="#781928"/>
  <path d="M 0 0 C 10 70, 8 135, 16 185 L 0 195 Z" fill="#EBDACA"/>
</svg>
SVG);

        // SVG Ornamen Pojok Kiri Atas (Garis ganda & sulur klasik)
        $topLeftCornerSvg = base64_encode(<<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 200" width="240" height="200">
  <g fill="none" stroke="#6E1B24" stroke-linecap="round" stroke-linejoin="round">
    <path d="M 16 180 L 16 18 L 220 18" stroke-width="2.4"/>
    <path d="M 23 180 L 23 25 L 220 25" stroke-width="1.4"/>
    <path d="M 23 25 C 28 52, 52 72, 72 60 C 86 52, 82 34, 68 35 C 58 36, 56 48, 65 51" stroke-width="2.2"/>
    <path d="M 23 25 C 52 28, 72 52, 60 72 C 52 86, 34 82, 35 68 C 36 58, 48 56, 51 65" stroke-width="2.2"/>
    <path d="M 72 34 C 90 22, 112 26, 114 40 C 115 50, 102 55, 96 47 C 92 42, 98 36, 104 39" stroke-width="1.8"/>
    <path d="M 34 72 C 22 90, 26 112, 40 114 C 50 115, 55 102, 47 96 C 42 92, 36 98, 39 104" stroke-width="1.8"/>
    <path d="M 55 55 C 76 76, 95 72, 100 60" stroke-width="1.6"/>
    <path d="M 55 55 C 76 76, 72 95, 60 100" stroke-width="1.6"/>
  </g>
</svg>
SVG);

        // SVG Ornamen Pojok Kanan Bawah (Garis ganda & sulur klasik)
        $bottomRightCornerSvg = base64_encode(<<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 200" width="240" height="200">
  <g fill="none" stroke="#6E1B24" stroke-linecap="round" stroke-linejoin="round" transform="rotate(180 120 100)">
    <path d="M 16 180 L 16 18 L 220 18" stroke-width="2.4"/>
    <path d="M 23 180 L 23 25 L 220 25" stroke-width="1.4"/>
    <path d="M 23 25 C 28 52, 52 72, 72 60 C 86 52, 82 34, 68 35 C 58 36, 56 48, 65 51" stroke-width="2.2"/>
    <path d="M 23 25 C 52 28, 72 52, 60 72 C 52 86, 34 82, 35 68 C 36 58, 48 56, 51 65" stroke-width="2.2"/>
    <path d="M 72 34 C 90 22, 112 26, 114 40 C 115 50, 102 55, 96 47 C 92 42, 98 36, 104 39" stroke-width="1.8"/>
    <path d="M 34 72 C 22 90, 26 112, 40 114 C 50 115, 55 102, 47 96 C 42 92, 36 98, 39 104" stroke-width="1.8"/>
    <path d="M 55 55 C 76 76, 95 72, 100 60" stroke-width="1.6"/>
    <path d="M 55 55 C 76 76, 72 95, 60 100" stroke-width="1.6"/>
  </g>
</svg>
SVG);

        return [
            'kopImage'           => $kopImage,
            'watermarkImage'     => $watermarkImage,
            'ttdImage'           => $ttdImage,
            'topRightWaveUri'    => 'data:image/svg+xml;base64,' . $topRightWaveSvg,
            'bottomLeftWaveUri'  => 'data:image/svg+xml;base64,' . $bottomLeftWaveSvg,
            'topLeftCornerUri'   => 'data:image/svg+xml;base64,' . $topLeftCornerSvg,
            'bottomRightCornerUri' => 'data:image/svg+xml;base64,' . $bottomRightCornerSvg,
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
