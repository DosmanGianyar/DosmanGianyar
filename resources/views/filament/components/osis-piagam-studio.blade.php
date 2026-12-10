@php
    $studio = $this->getOsisPreviewData();
    $osisMembers   = $studio['osisMembers'];
    $previewMember = $studio['previewMember'];
    $settings      = $studio['settings'];
    $assets        = $studio['assets'];
@endphp

<div class="space-y-4">
    <style>
        .piagam-preview-stage .piagam-sheet {
            position: relative;
            width: 1122px;
            height: 793px;
            background-color: #FFFDFB;
            overflow: hidden;
            font-family: 'DejaVu Serif', Georgia, 'Times New Roman', serif;
            color: #111827;
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.14);
        }
        .piagam-preview-stage .piagam-edge-left {
            position: absolute; top: 0; bottom: 0; left: 0; width: 16px; background-color: #EBDACA; z-index: 1;
        }
        .piagam-preview-stage .piagam-edge-right {
            position: absolute; top: 0; bottom: 0; right: 0; width: 16px; background-color: #EBDACA; z-index: 1;
        }
        .piagam-preview-stage .piagam-wave-tr {
            position: absolute; top: 0; right: 0; width: 470px; height: 244px; z-index: 2; pointer-events: none;
        }
        .piagam-preview-stage .piagam-wave-bl {
            position: absolute; bottom: 0; left: 0; width: 470px; height: 244px; z-index: 2; pointer-events: none;
        }
        .piagam-preview-stage .piagam-corner-tl {
            position: absolute; top: 14px; left: 22px; width: 215px; height: 180px; z-index: 3; pointer-events: none;
        }
        .piagam-preview-stage .piagam-corner-br {
            position: absolute; bottom: 14px; right: 22px; width: 215px; height: 180px; z-index: 3; pointer-events: none;
        }
        .piagam-preview-stage .piagam-watermark {
            position: absolute; top: 280px; left: 416px; width: 290px; height: auto; opacity: 0.08; z-index: 1; pointer-events: none;
        }
        .piagam-preview-stage .piagam-content {
            position: relative; z-index: 5; text-align: center; padding: 24px 96px 0 96px;
        }
        .piagam-preview-stage .piagam-kop-wrap { text-align: center; margin: 0 auto; }
        .piagam-preview-stage .piagam-kop-img { width: 650px; height: auto; display: inline-block; }
        .piagam-preview-stage .piagam-title {
            margin-top: 10px; font-size: 29px; font-weight: bold; letter-spacing: 0.8px; color: #111827; line-height: 1.15;
        }
        .piagam-preview-stage .piagam-number {
            margin-top: 4px; font-size: 13.5px; font-weight: bold; color: #111827; letter-spacing: 0.3px;
        }
        .piagam-preview-stage .piagam-label-italic {
            font-size: 16px; font-style: italic; color: #1F2937;
        }
        .piagam-preview-stage .piagam-recipient {
            margin-top: 6px; font-size: 30px; font-weight: bold; color: #781928; line-height: 1.2;
        }
        .piagam-preview-stage .piagam-role {
            margin: 6px auto 0 auto; max-width: 780px; font-size: 18px; font-weight: bold; color: #781928; line-height: 1.3;
        }
        .piagam-preview-stage .piagam-desc {
            margin: 14px auto 0 auto; max-width: 750px; font-size: 13.5px; font-style: italic; color: #374151; line-height: 1.5;
        }
        .piagam-preview-stage .piagam-sign {
            margin-top: 22px; font-size: 13.5px; color: #1F2937; line-height: 1.4;
        }
        .piagam-preview-stage .piagam-ttd-spacer { height: 60px; }
        .piagam-preview-stage .piagam-ttd-img-wrap { height: 60px; text-align: center; }
        .piagam-preview-stage .piagam-ttd-img { height: 58px; width: auto; display: inline-block; }
        .piagam-preview-stage .piagam-kepsek-name { font-weight: bold; color: #111827; }
        .piagam-preview-stage .piagam-kepsek-nip { font-weight: bold; color: #111827; }
    </style>

    {{-- Panel Pengaturan & Aksi Cetak Piagam OSIS --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 pb-3 dark:border-gray-800">
            <div>
                <h3 class="text-base font-bold text-gray-900 dark:text-white">
                    Desain &amp; Cetak Piagam Penghargaan OSIS
                </h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    KOP Surat Resmi Terbaru SMA Negeri 1 Gianyar · Ukuran Cetak A4 Landscape · Khusus Pengurus OSIS ({{ $osisMembers->count() }} Siswa)
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($previewMember)
                    <a href="{{ $studio['singlePdfUrl'] }}"
                       target="_blank"
                       class="inline-flex items-center gap-1.5 rounded-lg bg-amber-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-amber-700">
                        <x-heroicon-o-printer class="h-4 w-4" />
                        Cetak Preview Ini (PDF)
                    </a>
                @endif
                <a href="{{ $studio['batchPdfUrl'] }}"
                   target="_blank"
                   class="inline-flex items-center gap-1.5 rounded-lg bg-rose-700 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-rose-800">
                    <x-heroicon-o-document-arrow-down class="h-4 w-4" />
                    Cetak Semua Piagam OSIS ({{ $osisMembers->count() }} PDF)
                </a>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
            <div>
                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">Pilih Pengurus (Preview)</label>
                <select wire:model.live="previewMemberId"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-900 focus:border-primary-500 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                    @foreach($osisMembers as $m)
                        <option value="{{ $m->id }}">
                            {{ $m->user?->name }} — {{ $m->positionLabel() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">Nomor Piagam</label>
                <input type="text"
                       wire:model.live.debounce.300ms="certNumber"
                       class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-900 focus:border-primary-500 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">Masa Bakti</label>
                <input type="text"
                       wire:model.live.debounce.300ms="certPeriod"
                       placeholder="2026/2027"
                       class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-900 focus:border-primary-500 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
            </div>

            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">Kota</label>
                    <input type="text"
                           wire:model.live.debounce.300ms="certCity"
                           class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-900 focus:border-primary-500 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">Tanggal</label>
                    <input type="text"
                           wire:model.live.debounce.300ms="certDate"
                           class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-900 focus:border-primary-500 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                </div>
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">Nama Kepala Sekolah</label>
                <input type="text"
                       wire:model.live.debounce.300ms="headmasterName"
                       class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-900 focus:border-primary-500 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold text-gray-700 dark:text-gray-300">NIP Kepala Sekolah</label>
                <input type="text"
                       wire:model.live.debounce.300ms="headmasterNip"
                       class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-900 focus:border-primary-500 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
            </div>

            <div class="flex items-end pb-1">
                <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-gray-700 dark:text-gray-300">
                    <input type="checkbox"
                           wire:model.live="certShowTtd"
                           class="h-4 w-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                    <span>Sertakan TTD Digital Kepsek</span>
                </label>
            </div>

            <div class="flex items-end justify-end">
                <button type="button"
                        wire:click="saveCertificateSettings"
                        wire:loading.attr="disabled"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-primary-700">
                    <x-heroicon-o-check-circle class="h-4 w-4" />
                    Simpan Pengaturan Default
                </button>
            </div>
        </div>
    </div>

    {{-- Live Preview Piagam (Skala Proporsional A4 Landscape) --}}
    @if($previewMember)
        <div class="rounded-xl border border-gray-200 bg-gray-100 p-4 dark:border-gray-700 dark:bg-gray-950">
            <div class="mb-2 flex items-center justify-between text-xs text-gray-500 dark:text-gray-400">
                <span class="font-semibold">Live Preview Piagam OSIS ({{ $previewMember->user?->name }})</span>
                <span>A4 Landscape (297 × 210 mm)</span>
            </div>

            <div class="piagam-preview-stage mx-auto max-w-4xl"
                 x-data="{
                     scale: 0.75,
                     updateScale() {
                         const w = this.$el.clientWidth;
                         if (w > 0) this.scale = w / 1122;
                     }
                 }"
                 x-init="updateScale(); new ResizeObserver(() => updateScale()).observe($el)"
                 :style="`height: ${Math.round(793 * scale)}px;`">
                <div class="origin-top-left"
                     :style="`width: 1122px; height: 793px; transform: scale(${scale});`">
                    @include('partials.osis-piagam-sheet', [
                        'member'   => $previewMember,
                        'settings' => $settings,
                        'assets'   => $assets,
                    ])
                </div>
            </div>
        </div>
    @else
        <div class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500">
            Belum ada data pengurus OSIS aktif untuk ditampilkan pada preview piagam.
        </div>
    @endif
</div>
