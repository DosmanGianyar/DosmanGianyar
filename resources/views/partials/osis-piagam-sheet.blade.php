@php
    $recipientName = \App\Http\Controllers\Admin\OsisCertificateController::formatRecipientName($member->user?->name);
    $roleTitle     = \App\Http\Controllers\Admin\OsisCertificateController::formatCertificatePosition($member);
    $periodText    = $settings['period'] ?: ($member->period ?: '2026/2027');
@endphp
<div class="piagam-sheet">
    {{-- Strip Pinggir Kiri & Kanan --}}
    <div class="piagam-edge-left"></div>
    <div class="piagam-edge-right"></div>

    {{-- Wave Lengkung Kanan Atas & Kiri Bawah --}}
    <img src="{{ $assets['topRightWaveUri'] }}" class="piagam-wave-tr" alt="">
    <img src="{{ $assets['bottomLeftWaveUri'] }}" class="piagam-wave-bl" alt="">

    {{-- Ornamen Garis & Sulur Pojok Kiri Atas & Kanan Bawah --}}
    <img src="{{ $assets['topLeftCornerUri'] }}" class="piagam-corner-tl" alt="">
    <img src="{{ $assets['bottomRightCornerUri'] }}" class="piagam-corner-br" alt="">

    {{-- Watermark Logo Sekolah di Tengah --}}
    @if(!empty($assets['watermarkImage']))
        <img src="{{ $assets['watermarkImage'] }}" class="piagam-watermark" alt="">
    @endif

    {{-- Konten Utama Piagam --}}
    <div class="piagam-content">
        {{-- KOP Surat Resmi Terbaru --}}
        @if(!empty($assets['kopImage']))
            <div class="piagam-kop-wrap">
                <img src="{{ $assets['kopImage'] }}" class="piagam-kop-img" alt="KOP SMA Negeri 1 Gianyar">
            </div>
        @endif

        <div class="piagam-title">PIAGAM PENGHARGAAN</div>
        <div class="piagam-number">NOMOR : {{ $settings['number'] }}</div>

        <div class="piagam-label-italic" style="margin-top: 18px;">Diberikan kepada:</div>

        <div class="piagam-recipient">{{ $recipientName }}</div>

        <div class="piagam-label-italic" style="margin-top: 8px;">Sebagai</div>

        <div class="piagam-role">{{ $roleTitle }}</div>

        <div class="piagam-desc">
            Atas pengabdian dan dedikasinya di Organisasi Siswa Intra Sekolah (OSIS) SMA Negeri 1 Gianyar masa bakti {{ $periodText }}.
            Semoga piagam ini dapat menjadi sebuah motivasi agar terus berprestasi dan berkarya di masa yang akan datang.
        </div>

        <div class="piagam-sign">
            <div>{{ $settings['city'] }}, {{ $settings['date'] }}</div>
            <div>Kepala Sekolah</div>
            @if(!empty($settings['show_ttd']) && !empty($assets['ttdImage']))
                <div class="piagam-ttd-img-wrap">
                    <img src="{{ $assets['ttdImage'] }}" class="piagam-ttd-img" alt="TTD Kepala Sekolah">
                </div>
            @else
                <div class="piagam-ttd-spacer"></div>
            @endif
            <div class="piagam-kepsek-name">{{ $settings['headmaster_name'] }}</div>
            <div class="piagam-kepsek-nip">NIP. {{ $settings['headmaster_nip'] }}</div>
        </div>
    </div>
</div>
