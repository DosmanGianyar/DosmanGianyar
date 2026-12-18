<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
    @page { size: A4 portrait; margin: 12mm 14mm 14mm 14mm; }
    * { box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 8.5px; color: #111827; margin: 0; padding: 0; }
    table.rank-table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    table.rank-table th, table.rank-table td { border: 1px solid #cbd5e1; padding: 4px 6px; vertical-align: middle; }
    table.rank-table thead th { background-color: #0f2460; color: #ffffff; font-weight: bold; text-align: center; font-size: 8px; }
    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .font-bold { font-weight: bold; }
    .top-row { background-color: #fefce8; }
    .zebra { background-color: #f8fafc; }
    .tie-badge { display: inline-block; background: #fef3c7; color: #92400e; border: 1px solid #f59e0b; border-radius: 3px; padding: 1px 4px; font-size: 7px; font-weight: bold; }
    .rec-box { margin-top: 10px; padding: 8px 10px; border: 1px solid #f59e0b; background-color: #fffbeb; border-radius: 4px; }
    .rec-title { font-weight: bold; color: #92400e; font-size: 8.5px; margin-bottom: 4px; }
    .rec-item { font-size: 7.8px; color: #78350f; margin-bottom: 2px; line-height: 1.35; }
    .sig-table { width: 100%; border-collapse: collapse; margin-top: 22px; page-break-inside: avoid; }
    .sig-table td { border: none; padding: 0; vertical-align: top; }
</style>
</head>
<body>

@php
    $rankMode = in_array(($rankMode ?? 'all'), ['all', 'top3_label', 'top3_only'], true) ? $rankMode : 'all';
    $displayRankings = $rankMode === 'top3_only'
        ? array_values(array_filter($rankings, fn ($r) => (int) ($r['rank'] ?? 99) <= 3))
        : $rankings;
    $tiedRows = collect($displayRankings)->filter(fn ($r) => ! empty($r['is_tied']))->values();
@endphp

{{-- KOP SURAT RESMI SMAN 1 GIANYAR (PERGUB BALI NO. 80/2018) --}}
@include('partials.kop-surat-pdf')

{{-- JUDUL LAPORAN --}}
<div style="text-align: center; margin-top: 6px; margin-bottom: 6px;">
    <div style="font-size: 11.5px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; color: #0f2460;">
        LAPORAN PERANGKINGAN LEGER NILAI RAPOR SISWA
    </div>
    <div style="font-size: 8.5px; color: #374151; margin-top: 3px;">
        Kelas: <strong>{{ $leger->class_name }}</strong>
        @if($leger->academic_year)
            &nbsp;&middot;&nbsp; Tahun Pelajaran: <strong>{{ $leger->academic_year }}</strong>
        @endif
        @if($leger->semester)
            &nbsp;&middot;&nbsp; Semester: <strong>{{ $leger->semester }}</strong>
        @endif
        &nbsp;&middot;&nbsp; Wali Kelas: <strong>{{ $leger->homeroom_teacher_name ?: ($teacher?->name ?? '—') }}</strong>
    </div>
    @if($rankMode === 'top3_only')
        <div style="font-size: 7.8px; color: #92400e; font-weight: bold; margin-top: 2px;">
            Menampilkan Peringkat 1, 2, dan 3 dari {{ count($rankings) }} siswa
        </div>
    @elseif($rankMode === 'top3_label')
        <div style="font-size: 7.8px; color: #4b5563; margin-top: 2px;">
            Menampilkan seluruh siswa dengan peringkat 1, 2, dan 3 terbaik ({{ count($displayRankings) }} siswa)
        </div>
    @endif
</div>

{{-- TABEL PERANGKINGAN --}}
<table class="rank-table">
    <thead>
        <tr>
            @if($rankMode === 'top3_label')
                <th style="width: 26px;">No</th>
                <th style="width: 40px;">Ranking</th>
            @else
                <th style="width: 42px;">Ranking</th>
            @endif
            <th>Nama Siswa</th>
            <th style="width: 26px;">L/P</th>
            <th style="width: 72px;">NISN</th>
            <th style="width: 58px;">Jumlah Nilai</th>
            <th style="width: 48px;">S / I / A</th>
            <th style="width: 112px;">Keterangan</th>
        </tr>
    </thead>
    <tbody>
        @foreach($displayRankings as $i => $row)
            @php
                $rank = (int) ($row['rank'] ?? ($i + 1));
                $isTop3 = $rank <= 3;
                $rowClass = $isTop3 ? 'top-row' : ($i % 2 === 1 ? 'zebra' : '');
                $totalFmt = fmod((float) ($row['total_score'] ?? 0), 1.0) === 0.0
                    ? number_format((float) $row['total_score'], 0, ',', '.')
                    : number_format((float) $row['total_score'], 2, ',', '.');
            @endphp
            <tr class="{{ $rowClass }}">
                @if($rankMode === 'top3_label')
                    <td class="text-center" style="color: #4b5563;">{{ $i + 1 }}</td>
                    <td class="text-center font-bold" style="color: {{ $isTop3 ? '#b45309' : '#9ca3af' }};">
                        {{ $isTop3 ? $rank : '-' }}
                    </td>
                @else
                    <td class="text-center font-bold" style="color: {{ $isTop3 ? '#b45309' : '#0f2460' }};">
                        {{ $rank }}
                    </td>
                @endif
                <td class="{{ $isTop3 ? 'font-bold' : '' }}">
                    {{ $row['name'] ?? '-' }}
                </td>
                <td class="text-center font-bold" style="color: #334155;">
                    {{ ($row['gender'] ?? '') !== '' ? $row['gender'] : '-' }}
                </td>
                <td class="text-center" style="font-size: 7.5px; color: #4b5563;">
                    {{ $row['nisn'] ?: ($row['nis'] ?: '-') }}
                </td>
                <td class="text-center font-bold" style="color: #0f2460;">{{ $totalFmt }}</td>
                <td class="text-center" style="font-size: 7.5px;">
                    {{ $row['sakit'] ?? 0 }}/{{ $row['izin'] ?? 0 }}/{{ $row['alpa'] ?? 0 }}
                </td>
                <td style="font-size: 7.5px; color: #374151;">
                    @if($rankMode === 'top3_label')
                        @if(! empty($row['is_tied']))
                            <span class="tie-badge">Nilai Sama</span>
                            @if($isTop3)
                                <strong style="color: #92400e;"> Peringkat {{ $rank }}</strong>
                            @endif
                        @elseif($isTop3)
                            <strong style="color: #92400e;">Peringkat {{ $rank }}</strong>
                        @else
                            -
                        @endif
                    @else
                        @if(! empty($row['is_tied']))
                            <span class="tie-badge">Nilai Sama</span>
                        @endif
                        <span class="{{ $isTop3 ? 'font-bold' : '' }}" style="color: {{ $isTop3 ? '#92400e' : '#374151' }};">
                            Peringkat {{ $rank }}
                        </span>
                    @endif
                </td>
            </tr>
        @endforeach
    </tbody>
</table>

{{-- REKOMENDASI JIKA ADA TOTAL NILAI SAMA --}}
@if($tiedRows->isNotEmpty())
<div class="rec-box">
    <div class="rec-title">
        @if($rankMode === 'top3_only')
            Rekomendasi Penentuan Peringkat untuk Total Nilai Sama pada 3 Besar:
        @else
            Rekomendasi Penentuan Peringkat untuk Total Nilai Sama ({{ $leger->tied_groups_count }} kelompok):
        @endif
    </div>
    <div class="rec-item" style="margin-bottom: 4px;">
        <em>Kriteria tie-breaker otomatis: (1) Nilai Mapel Wajib TKA (Matematika, B. Indonesia, B. Inggris), (2) Rata-rata tertinggi, (3) Alpa &amp; ketidakhadiran tersedikit, (4) Nilai minimum tertinggi, (5) Predikat Ekstrakurikuler (SB/B).</em>
    </div>
    @foreach($tiedRows as $tr)
        <div class="rec-item">
            &bull; <strong>Rank {{ $tr['rank'] }} — {{ $tr['name'] }}:</strong> {{ $tr['tie_recommendation'] ?? 'Total nilai sama.' }}
        </div>
    @endforeach
</div>
@endif

{{-- TANDA TANGAN WALI KELAS --}}
<table class="sig-table">
    <tr>
        <td style="width: 60%;"></td>
        <td style="width: 40%; text-align: center; font-size: 8.5px;">
            <div>Gianyar, {{ now()->isoFormat('D MMMM Y') }}</div>
            <div style="margin-top: 2px;">Wali Kelas {{ $leger->class_name }}</div>
            <div style="height: 52px;"></div>
            <div style="font-weight: bold; text-decoration: underline;">{{ $leger->homeroom_teacher_name ?: ($teacher?->name ?? 'Wali Kelas') }}</div>
            @if(!empty($teacher?->nip))
                <div style="font-size: 8px; color: #374151; margin-top: 2px;">NIP. {{ $teacher->nip }}</div>
            @endif
        </td>
    </tr>
</table>

{{-- FOOTER --}}
<div style="margin-top: 12px; padding-top: 4px; border-top: 0.5px solid #e5e7eb; font-size: 7px; color: #6b7280;">
    Dicetak melalui SIMAK DOSMAN — SMA Negeri 1 Gianyar pada {{ now()->isoFormat('D MMMM Y, HH:mm') }} WITA
</div>

</body>
</html>
