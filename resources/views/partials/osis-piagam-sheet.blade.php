@php
    $recipientName = !empty($customName ?? null)
        ? trim((string) $customName)
        : \App\Http\Controllers\Admin\OsisCertificateController::formatRecipientName($member->user?->name);
    $roleTitle = !empty($customPosition ?? null)
        ? trim((string) $customPosition)
        : \App\Http\Controllers\Admin\OsisCertificateController::formatCertificatePosition($member);
    $periodText = $settings['period'] ?: ($member->period ?: '2026/2027');
@endphp
<div class="piagam-sheet">
    {{-- Frame Full Canvas (Border Mengelilingi Desain + Wave Besar Kanan Atas & Kiri Bawah + Ornamen Sulur + Aksen Emas) --}}
    <img src="{{ $assets['fullFrameUri'] }}" class="piagam-frame-bg" alt="">

    {{-- Watermark Logo Sekolah di Tengah --}}
    @if(!empty($assets['watermarkImage']))
        <img src="{{ $assets['watermarkImage'] }}" class="piagam-watermark" alt="">
    @endif

    {{-- Konten Utama Piagam (Full Align Center) --}}
    <div class="piagam-content" style="text-align: center;">
        {{-- KOP Surat Resmi Terbaru --}}
        @if(!empty($assets['kopImage']))
            <div class="piagam-kop-wrap" style="text-align: center;">
                <img src="{{ $assets['kopImage'] }}" class="piagam-kop-img" style="display: block; margin: 0 auto;" alt="KOP SMA Negeri 1 Gianyar">
            </div>
        @endif

        <div class="piagam-title" style="text-align: center;">PIAGAM PENGHARGAAN</div>
        <div class="piagam-number" style="text-align: center;">NOMOR : {{ $settings['number'] }}</div>

        <div class="piagam-divider-wrap" style="text-align: center;">
            <img src="{{ $assets['dividerOrnamentUri'] }}" class="piagam-divider-img" style="display: block; margin: 0 auto;" alt="">
        </div>

        <div class="piagam-label-italic" style="margin-top: 10px; text-align: center;">Diberikan kepada:</div>

        <div class="piagam-recipient" style="text-align: center;">{{ $recipientName }}</div>

        <div class="piagam-label-italic" style="margin-top: 8px; text-align: center;">Sebagai</div>

        <div class="piagam-role" style="text-align: center; margin-left: auto; margin-right: auto;">{{ $roleTitle }}</div>

        <div class="piagam-desc" style="text-align: center; margin-left: auto; margin-right: auto;">
            Atas pengabdian dan dedikasinya di Organisasi Siswa Intra Sekolah (OSIS) SMA Negeri 1 Gianyar masa bakti {{ $periodText }}.
            Semoga piagam ini dapat menjadi sebuah motivasi agar terus berprestasi dan berkarya di masa yang akan datang.
        </div>

        <div class="piagam-sign" style="text-align: center;">
            <div class="piagam-sign-inner">
                @if(!empty($settings['show_ttd']) && !empty($assets['ttdImage']))
                    <img src="{{ $assets['ttdImage'] }}" class="piagam-ttd-overlay" alt="TTD & Stempel Kepala Sekolah">
                @endif
                <div class="piagam-sign-text" style="text-align: center;">
                    <div style="text-align: center;">{{ $settings['city'] }}, {{ $settings['date'] }}</div>
                    <div style="text-align: center;">Kepala Sekolah</div>
                    <div class="piagam-ttd-spacer"></div>
                    <div class="piagam-kepsek-name" style="text-align: center;">{{ $settings['headmaster_name'] }}</div>
                    <div class="piagam-kepsek-nip" style="text-align: center;">NIP. {{ $settings['headmaster_nip'] }}</div>
                </div>
            </div>
        </div>
    </div>
</div>
