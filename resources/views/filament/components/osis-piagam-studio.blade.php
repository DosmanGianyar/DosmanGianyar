@php
    $studio        = $this->getOsisPreviewData();
    $osisMembers   = $studio['osisMembers'];
    $previewMember = $studio['previewMember'];
    $settings      = $studio['settings'];
    $assets        = $studio['assets'];
@endphp

<div class="piagam-studio-root">
    <style>
        .piagam-studio-root {
            display: flex;
            flex-direction: column;
            gap: 18px;
            width: 100%;
        }
        .piagam-studio-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
        }
        .dark .piagam-studio-card {
            background: #18181b;
            border-color: #27272a;
        }
        .piagam-studio-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 14px;
            margin-bottom: 16px;
            border-bottom: 1px solid #f1f5f9;
        }
        .dark .piagam-studio-header {
            border-bottom-color: #27272a;
        }
        .piagam-studio-title {
            font-size: 16px;
            font-weight: 700;
            color: #111827;
            margin: 0;
        }
        .dark .piagam-studio-title {
            color: #f9fafb;
        }
        .piagam-studio-sub {
            font-size: 12.5px;
            color: #6b7280;
            margin: 2px 0 0 0;
        }
        .dark .piagam-studio-sub {
            color: #a1a1aa;
        }
        .piagam-btn-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .piagam-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 600;
            text-decoration: none;
            border: none;
            cursor: pointer;
            transition: opacity 0.15s ease;
            line-height: 1.25;
        }
        .piagam-btn:hover { opacity: 0.9; }
        .piagam-btn svg { width: 16px; height: 16px; flex-shrink: 0; }
        .piagam-btn-primary { background: #2563eb; color: #ffffff; }
        .piagam-btn-amber   { background: #d97706; color: #ffffff; }
        .piagam-btn-maroon  { background: #881337; color: #ffffff; }

        .piagam-form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 14px;
        }
        .piagam-field label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: #374151;
            margin-bottom: 5px;
        }
        .dark .piagam-field label {
            color: #d4d4d8;
        }
        .piagam-input {
            width: 100%;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 7px 10px;
            font-size: 12.5px;
            color: #111827;
            background: #ffffff;
            outline: none;
        }
        .piagam-input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.15);
        }
        .dark .piagam-input {
            background: #27272a;
            border-color: #3f3f46;
            color: #f4f4f5;
        }
        .piagam-check-row {
            display: flex;
            align-items: center;
            gap: 8px;
            padding-top: 22px;
            font-size: 12.5px;
            font-weight: 500;
            color: #374151;
            cursor: pointer;
        }
        .dark .piagam-check-row { color: #d4d4d8; }

        .piagam-preview-box {
            background: #f3f4f6;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            padding: 20px;
        }
        .dark .piagam-preview-box {
            background: #09090b;
            border-color: #27272a;
        }
        .piagam-preview-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
            font-size: 12px;
            color: #6b7280;
        }
        .piagam-preview-center {
            display: flex;
            justify-content: center;
            align-items: flex-start;
            width: 100%;
            overflow: hidden;
        }
        .piagam-preview-stage {
            width: 100%;
            max-width: 920px;
            margin: 0 auto;
            position: relative;
        }
        .piagam-preview-stage .piagam-sheet {
            position: relative;
            width: 1122px;
            height: 793px;
            background-color: #FFFFFF;
            overflow: hidden;
            font-family: 'DejaVu Serif', Georgia, 'Times New Roman', serif;
            color: #111827;
            box-shadow: 0 14px 36px rgba(15, 23, 42, 0.16);
        }
        .piagam-preview-stage .piagam-frame-bg {
            position: absolute; top: 0; left: 0; width: 1122px; height: 793px; z-index: 1; pointer-events: none;
        }
        .piagam-preview-stage .piagam-watermark {
            position: absolute; top: 255px; left: 406px; width: 310px; height: auto; opacity: 0.08; z-index: 2; pointer-events: none;
        }
        .piagam-preview-stage table.piagam-center-table {
            position: relative; z-index: 5; width: 100%; height: 748px; margin-top: 22px; border-collapse: collapse; border: none;
        }
        .piagam-preview-stage td.piagam-content {
            vertical-align: middle; text-align: center; padding: 0 60px; border: none; background: transparent;
        }
        .piagam-preview-stage .piagam-kop-wrap { width: 780px; margin: 0 auto; text-align: center; }
        .piagam-preview-stage table.piagam-kop-table { width: 100%; border-collapse: collapse; margin: 0 auto; border: none; }
        .piagam-preview-stage table.piagam-kop-table td { border: none; padding: 0; vertical-align: middle; background: transparent; }
        .piagam-preview-stage td.piagam-kop-logo-left { width: 102px; text-align: right; padding-right: 12px; }
        .piagam-preview-stage td.piagam-kop-logo-right { width: 102px; text-align: left; padding-left: 12px; }
        .piagam-preview-stage td.piagam-kop-logo-left img,
        .piagam-preview-stage td.piagam-kop-logo-right img { width: auto; max-width: 92px; height: 98px; display: inline-block; }
        .piagam-preview-stage td.piagam-kop-center {
            text-align: center; font-family: Arial, Helvetica, 'DejaVu Sans', sans-serif; color: #000000; line-height: 1.08;
        }
        .piagam-preview-stage .piagam-kop-aksara { margin: 1px 0 0 0; line-height: 1; text-align: center; }
        .piagam-preview-stage .piagam-kop-aksara img { display: inline-block; vertical-align: middle; }
        .piagam-preview-stage .piagam-kop-pemprov {
            font-size: 19px; font-weight: normal; letter-spacing: 0.4px; color: #000000; margin: 1px 0 2px 0; text-transform: uppercase;
        }
        .piagam-preview-stage .piagam-kop-sekolah {
            font-size: 27.5px; font-weight: bold; letter-spacing: 0.7px; color: #000000; margin: 1px 0 2px 0; text-transform: uppercase;
        }
        .piagam-preview-stage .piagam-kop-alamat { font-size: 13.5px; color: #000000; margin-top: 1px; line-height: 1.22; }
        .piagam-preview-stage .piagam-kop-kontak { font-size: 13px; color: #000000; line-height: 1.22; }
        .piagam-preview-stage .piagam-kop-npsn { font-size: 13.5px; color: #000000; letter-spacing: 0.3px; margin-top: 1px; }
        .piagam-preview-stage .piagam-kop-line { margin-top: 5px; border-top: 3.5px solid #000000; height: 0; width: 100%; }
        .piagam-preview-stage .piagam-title {
            margin-top: 10px; font-size: 33px; font-weight: bold; letter-spacing: 1px; color: #111827; line-height: 1.15; text-align: center;
        }
        .piagam-preview-stage .piagam-number {
            margin-top: 4px; font-size: 15px; font-weight: bold; color: #111827; letter-spacing: 0.3px; text-align: center;
        }
        .piagam-preview-stage .piagam-divider-wrap {
            margin-top: 6px; text-align: center;
        }
        .piagam-preview-stage .piagam-divider-img {
            width: 300px; height: auto; display: block; margin: 0 auto;
        }
        .piagam-preview-stage .piagam-label-italic {
            font-size: 18px; font-style: italic; color: #1F2937; text-align: center;
        }
        .piagam-preview-stage .piagam-recipient {
            margin-top: 5px; font-size: 33.5px; font-weight: bold; color: #781828; line-height: 1.15; text-align: center;
        }
        .piagam-preview-stage .piagam-role {
            margin: 5px auto 0 auto; max-width: 920px; font-size: 19.5px; font-weight: bold; color: #781828; line-height: 1.25; text-align: center;
        }
        .piagam-preview-stage .piagam-desc {
            margin: 10px auto 0 auto; max-width: 880px; font-size: 15px; font-style: italic; color: #374151; line-height: 1.44; text-align: center;
        }
        .piagam-preview-stage .piagam-sign {
            margin-top: 14px; font-size: 14.5px; color: #1F2937; line-height: 1.35; text-align: center;
        }
        .piagam-preview-stage .piagam-sign-inner {
            position: relative; display: block; width: 380px; margin: 0 auto; text-align: center;
        }
        .piagam-preview-stage .piagam-sign-text {
            position: relative; z-index: 6;
        }
        .piagam-preview-stage .piagam-ttd-spacer { height: 48px; }
        .piagam-preview-stage .piagam-ttd-overlay {
            position: absolute; top: 10px; left: 40px; width: 260px; height: auto; z-index: 20; pointer-events: none;
        }
        .piagam-preview-stage .piagam-kepsek-name { font-weight: bold; color: #111827; text-align: center; }
        .piagam-preview-stage .piagam-kepsek-nip { font-weight: bold; color: #111827; text-align: center; }
    </style>

    {{-- Panel Pengaturan & Pemilihan Siswa / Jabatan --}}
    <div class="piagam-studio-card">
        <div class="piagam-studio-header">
            <div>
                <h3 class="piagam-studio-title">Desain Piagam Penghargaan OSIS</h3>
                <p class="piagam-studio-sub">
                    Satu desain resmi dengan KOP Surat terbaru SMA Negeri 1 Gianyar · Pilih siswa atau ubah langsung nama &amp; jabatannya sebelum mencetak.
                </p>
            </div>
            <div class="piagam-btn-row">
                <button type="button"
                        wire:click="saveCertificateSettings"
                        wire:loading.attr="disabled"
                        class="piagam-btn piagam-btn-primary">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                    Simpan Pengaturan
                </button>
                @if($previewMember)
                    <a href="{{ $studio['singlePdfUrl'] }}"
                       target="_blank"
                       class="piagam-btn piagam-btn-amber">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6z" />
                        </svg>
                        Cetak Piagam Ini (PDF)
                    </a>
                @endif
                <a href="{{ $studio['batchPdfUrl'] }}"
                   target="_blank"
                   class="piagam-btn piagam-btn-maroon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3M3 17v3a2 2 0 002 2h14a2 2 0 002-2v-3" />
                    </svg>
                    Cetak Semua OSIS ({{ $osisMembers->count() }} PDF)
                </a>
            </div>
        </div>

        <div class="piagam-form-grid">
            <div class="piagam-field">
                <label>Pilih Pengurus OSIS ({{ $osisMembers->count() }})</label>
                <select wire:model.live="previewMemberId" class="piagam-input">
                    @foreach($osisMembers as $m)
                        <option value="{{ $m->id }}">
                            {{ $m->user?->name }} — {{ $m->positionLabel() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="piagam-field">
                <label>Nama Tercetak di Piagam</label>
                <input type="text"
                       wire:model.live.debounce.250ms="previewName"
                       placeholder="Otomatis terisi saat memilih siswa"
                       class="piagam-input">
            </div>

            <div class="piagam-field">
                <label>Jabatan Tercetak (Pilih / Ketik Langsung)</label>
                <input type="text"
                       list="osis-jabatan-presets"
                       wire:model.live.debounce.250ms="previewPosition"
                       placeholder="Contoh: Ketua Umum OSIS"
                       class="piagam-input">
                <datalist id="osis-jabatan-presets">
                    @foreach($studio['positionPresets'] as $preset)
                        <option value="{{ $preset }}"></option>
                    @endforeach
                </datalist>
            </div>

            <div class="piagam-field">
                <label>Nomor Piagam</label>
                <input type="text"
                       wire:model.live.debounce.300ms="certNumber"
                       class="piagam-input">
            </div>

            <div class="piagam-field">
                <label>Masa Bakti</label>
                <input type="text"
                       wire:model.live.debounce.300ms="certPeriod"
                       placeholder="2026/2027"
                       class="piagam-input">
            </div>

            <div class="piagam-field">
                <label>Kota &amp; Tanggal Penetapan</label>
                <div style="display: grid; grid-template-columns: 1fr 1.5fr; gap: 8px;">
                    <input type="text"
                           wire:model.live.debounce.300ms="certCity"
                           class="piagam-input"
                           placeholder="Gianyar">
                    <input type="text"
                           wire:model.live.debounce.300ms="certDate"
                           class="piagam-input"
                           placeholder="28 Oktober 2026">
                </div>
            </div>

            <div class="piagam-field">
                <label>Nama Kepala Sekolah</label>
                <input type="text"
                       wire:model.live.debounce.300ms="headmasterName"
                       class="piagam-input">
            </div>

            <div class="piagam-field">
                <label>NIP Kepala Sekolah</label>
                <input type="text"
                       wire:model.live.debounce.300ms="headmasterNip"
                       class="piagam-input">
            </div>

            <div class="piagam-field">
                <label class="piagam-check-row">
                    <input type="checkbox"
                           wire:model.live="certShowTtd"
                           style="width: 16px; height: 16px; accent-color: #881337;">
                    <span>Sertakan TTD Digital Kepsek</span>
                </label>
            </div>
        </div>
    </div>

    {{-- Satu Desain Preview Terpusat (Align Center) --}}
    @if($previewMember)
        <div class="piagam-preview-box">
            <div class="piagam-preview-meta">
                <span><strong>Preview Desain Piagam OSIS</strong> — {{ $studio['effectiveName'] }} ({{ $studio['effectivePosition'] }})</span>
                <span>A4 Landscape (297 × 210 mm)</span>
            </div>

            <div class="piagam-preview-center">
                <div class="piagam-preview-stage"
                     x-data="{
                         scale: 0.78,
                         updateScale() {
                             const w = this.$el.clientWidth;
                             if (w > 0) this.scale = Math.min(1, w / 1122);
                         }
                     }"
                     x-init="$nextTick(() => updateScale()); new ResizeObserver(() => updateScale()).observe($el)"
                     :style="`height: ${Math.round(793 * scale)}px;`">
                    <div style="width: 1122px; height: 793px; transform-origin: top left;"
                         :style="`width: 1122px; height: 793px; transform-origin: top left; transform: scale(${scale});`">
                        @include('partials.osis-piagam-sheet', [
                            'member'         => $previewMember,
                            'settings'       => $settings,
                            'assets'         => $assets,
                            'customName'     => $studio['effectiveName'],
                            'customPosition' => $studio['effectivePosition'],
                        ])
                    </div>
                </div>
            </div>
        </div>
    @else
        <div class="piagam-studio-card" style="text-align: center; color: #6b7280; padding: 36px;">
            Belum ada data pengurus OSIS aktif untuk ditampilkan pada preview piagam.
        </div>
    @endif
</div>
