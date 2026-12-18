<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
    @page { size: A4 portrait; margin: 10mm 13mm 15mm 13mm; }
    * { box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 8.2px; color: #111827; margin: 0; padding: 0; }

    /* Running Footer disetiap halaman */
    .pdf-footer {
        position: fixed;
        bottom: -9mm;
        left: 0;
        right: 0;
        border-top: 0.5px solid #cbd5e1;
        padding-top: 3px;
        font-size: 7px;
        color: #6b7280;
    }
    .pdf-footer table { width: 100%; border-collapse: collapse; }
    .pdf-footer td { border: none; padding: 0; vertical-align: middle; }
    .page-num:after { content: counter(page); }

    /* Tabel Utama Perangkingan */
    table.rank-table { width: 100%; border-collapse: collapse; margin-top: 6px; font-size: 8.2px; }
    table.rank-table thead { display: table-header-group; }
    table.rank-table tbody tr { page-break-inside: avoid; }
    table.rank-table th, table.rank-table td { border: 1px solid #cbd5e1; padding: 3px 5px; line-height: 1.25; vertical-align: middle; }
    table.rank-table thead th { background-color: #0f2460; color: #ffffff; font-weight: bold; text-align: center; font-size: 7.8px; }
    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .font-bold { font-weight: bold; }
    .top-row { background-color: #fefce8; }
    .zebra { background-color: #f8fafc; }
    .tie-badge { display: inline-block; background: #fef3c7; color: #92400e; border: 1px solid #f59e0b; border-radius: 3px; padding: 1px 4px; font-size: 6.8px; font-weight: bold; }

    /* Blok Tanda Tangan Langsung Di Bawah Tabel */
    .sig-table { width: 100%; border-collapse: collapse; margin-top: 12px; page-break-inside: avoid; }
    .sig-table td { border: none; padding: 0; vertical-align: top; }

    /* Blok Rekomendasi Tie-Breaker Terstruktur (Catatan Di Bawah TTD) */
    .rec-wrap { margin-top: 14px; }
    .rec-wrap.keep-together { page-break-inside: avoid; }
    .rec-wrap.break-before { page-break-before: always; }
    table.rec-table { width: 100%; border-collapse: collapse; }
    table.rec-table thead { display: table-header-group; }
    table.rec-table tbody tr { page-break-inside: avoid; }
    table.rec-table th, table.rec-table td { border: 1px solid #f59e0b; padding: 3px 5px; vertical-align: top; }
    table.rec-table thead tr.rec-banner th {
        background-color: #fef3c7;
        color: #92400e;
        text-align: left;
        padding: 5px 6px;
        font-weight: normal;
    }
    table.rec-table thead tr.rec-cols th {
        background-color: #fde68a;
        color: #78350f;
        font-weight: bold;
        font-size: 7.5px;
        text-align: center;
    }
    table.rec-table thead tr.rec-cols th.is-left { text-align: left; }
    table.rec-table tbody td { font-size: 7.5px; color: #78350f; line-height: 1.3; background-color: #fffdf5; }
    table.rec-table tbody tr:nth-child(even) td { background-color: #fffbeb; }
    .rec-title { font-weight: bold; color: #92400e; font-size: 8.3px; margin-bottom: 2px; }
    .rec-criteria { font-size: 7.3px; color: #78350f; line-height: 1.3; }
</style>
</head>
<body>

@php
    $sigDate = (isset($printDate) && $printDate instanceof \Carbon\CarbonInterface ? $printDate->copy() : now())->locale('id');
@endphp

{{-- RUNNING FOOTER DI SEMUA HALAMAN --}}
<div class="pdf-footer">
    <table>
        <tr>
            <td>
                Dicetak melalui SIMAK DOSMAN &mdash; SMA Negeri 1 Gianyar
                @if($sigDate->isToday())
                    pada {{ now()->locale('id')->isoFormat('D MMMM Y, HH:mm') }} WITA
                @else
                    tanggal {{ $sigDate->isoFormat('D MMMM Y') }}
                @endif
            </td>
            <td style="text-align: right; font-weight: bold;">Halaman <span class="page-num"></span></td>
        </tr>
    </table>
</div>

@php
    $rankMode = in_array(($rankMode ?? 'all'), ['all', 'top3_label', 'top3_only'], true) ? $rankMode : 'all';
    $displayRankings = $rankMode === 'top3_only'
        ? array_values(array_filter($rankings, fn ($r) => (int) ($r['rank'] ?? 99) <= 3))
        : array_values($rankings);

    // Pastikan TTD selalu berada di halaman yang masih memuat baris tabel (tidak yatim di halaman baru)
    $maxRowsSinglePage = 37;
    $tableChunks = count($displayRankings) > $maxRowsSinglePage
        ? [array_slice($displayRankings, 0, 33), array_slice($displayRankings, 33)]
        : [$displayRankings];

    $tiedRows = collect($displayRankings)->filter(fn ($r) => ! empty($r['is_tied']))->values();
    $recWrapClass = $tiedRows->count() <= 24 ? 'keep-together' : 'break-before';
    $globalNo = 0;
@endphp

{{-- KOP SURAT RESMI SMAN 1 GIANYAR (PERGUB BALI NO. 80/2018) --}}
@include('partials.kop-surat-pdf')

{{-- JUDUL LAPORAN --}}
<div style="text-align: center; margin-top: 5px; margin-bottom: 5px;">
    <div style="font-size: 11.5px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; color: #0f2460;">
        LAPORAN PERANGKINGAN LEGER NILAI RAPOR SISWA
    </div>
    <div style="font-size: 8.4px; color: #374151; margin-top: 2px;">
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
        <div style="font-size: 7.6px; color: #92400e; font-weight: bold; margin-top: 2px;">
            Menampilkan Peringkat 1, 2, dan 3 dari {{ count($rankings) }} siswa
        </div>
    @elseif($rankMode === 'top3_label')
        <div style="font-size: 7.6px; color: #4b5563; margin-top: 2px;">
            Menampilkan seluruh siswa dengan peringkat 1, 2, dan 3 terbaik ({{ count($displayRankings) }} siswa)
        </div>
    @endif
</div>

{{-- TABEL PERANGKINGAN (TERBAGI RAPI JIKA >37 SISWA AGAR TTD TETAP MENYATU DENGAN TABEL) --}}
@foreach($tableChunks as $chunkIdx => $chunkRows)
    @if($chunkIdx > 0)
        <div style="page-break-before: always;"></div>
    @endif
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
                <th style="width: 114px;">Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($chunkRows as $row)
                @php
                    $globalNo++;
                    $rank = (int) ($row['rank'] ?? $globalNo);
                    $isTop3 = $rank <= 3;
                    $rowClass = $isTop3 ? 'top-row' : (($globalNo - 1) % 2 === 1 ? 'zebra' : '');
                    $totalFmt = fmod((float) ($row['total_score'] ?? 0), 1.0) === 0.0
                        ? number_format((float) $row['total_score'], 0, ',', '.')
                        : number_format((float) $row['total_score'], 2, ',', '.');
                @endphp
                <tr class="{{ $rowClass }}">
                    @if($rankMode === 'top3_label')
                        <td class="text-center" style="color: #4b5563;">{{ $globalNo }}</td>
                        <td class="text-center font-bold" style="color: {{ $isTop3 ? '#b45309' : '#9ca3af' }};">
                            {{ $isTop3 ? $rank : '-' }}
                        </td>
                    @else
                        <td class="text-center font-bold" style="color: {{ $isTop3 ? '#b45309' : '#0f2460' }};">
                            {{ $rank }}
                        </td>
                    @endif
                    <td class="{{ $isTop3 ? 'font-bold' : '' }}">
                        {{ mb_strtoupper((string) ($row['name'] ?? '-'), 'UTF-8') }}
                    </td>
                    <td class="text-center font-bold" style="color: #334155;">
                        {{ ($row['gender'] ?? '') !== '' ? $row['gender'] : '-' }}
                    </td>
                    <td class="text-center" style="font-size: 7.4px; color: #4b5563;">
                        {{ $row['nisn'] ?: ($row['nis'] ?: '-') }}
                    </td>
                    <td class="text-center font-bold" style="color: #0f2460;">{{ $totalFmt }}</td>
                    <td class="text-center" style="font-size: 7.4px;">
                        {{ $row['sakit'] ?? 0 }}/{{ $row['izin'] ?? 0 }}/{{ $row['alpa'] ?? 0 }}
                    </td>
                    <td style="font-size: 7.4px; color: #374151;">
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
@endforeach

{{-- TANDA TANGAN WALI KELAS LANGSUNG DI BAWAH TABEL (SATU HALAMAN DENGAN BARIS AKHIR TABEL) --}}
<table class="sig-table">
    <tr>
        <td style="width: 60%;"></td>
        <td style="width: 40%; text-align: center; font-size: 8.3px;">
            <div>Gianyar, {{ $sigDate->isoFormat('D MMMM Y') }}</div>
            <div style="margin-top: 2px;">Wali Kelas {{ $leger->class_name }}</div>
            <div style="height: 42px;"></div>
            <div style="font-weight: bold; text-decoration: underline;">{{ $leger->homeroom_teacher_name ?: ($teacher?->name ?? 'Wali Kelas') }}</div>
            @php
                $rawNip = preg_replace('/\s+/', '', (string) ($teacher?->nip ?? ''));
                $displayNip = preg_match('/^\d{18}$/', $rawNip) ? $rawNip : '-';
            @endphp
            <div style="font-size: 7.8px; color: #374151; margin-top: 2px;">NIP. {{ $displayNip }}</div>
        </td>
    </tr>
</table>

{{-- CATATAN REKOMENDASI JIKA ADA TOTAL NILAI SAMA (DI BAWAH TTD, ANTI TERBELAH) --}}
@if($tiedRows->isNotEmpty())
<div class="rec-wrap {{ $recWrapClass }}">
    <table class="rec-table">
        <thead>
            <tr class="rec-banner">
                <th colspan="4">
                    <div class="rec-title">
                        @if($rankMode === 'top3_only')
                            Rekomendasi Penentuan Peringkat untuk Total Nilai Sama pada 3 Besar:
                        @else
                            Rekomendasi Penentuan Peringkat untuk Total Nilai Sama ({{ $leger->tied_groups_count }} kelompok):
                        @endif
                    </div>
                    <div class="rec-criteria">
                        <em>Kriteria tie-breaker otomatis: (1) Nilai Mapel Wajib TKA (Matematika, B. Indonesia, B. Inggris), (2) Rata-rata tertinggi, (3) Alpa &amp; ketidakhadiran tersedikit, (4) Nilai minimum tertinggi, (5) Predikat Ekstrakurikuler (SB/B).</em>
                    </div>
                </th>
            </tr>
            <tr class="rec-cols">
                <th style="width: 34px;">Rank</th>
                <th class="is-left" style="width: 148px;">Nama Siswa</th>
                <th style="width: 66px;">Total / TKA</th>
                <th class="is-left">Dasar Penentuan Peringkat</th>
            </tr>
        </thead>
        <tbody>
            @foreach($tiedRows as $tr)
                @php
                    $trTotal = fmod((float) ($tr['total_score'] ?? 0), 1.0) === 0.0
                        ? number_format((float) $tr['total_score'], 0, ',', '.')
                        : number_format((float) $tr['total_score'], 2, ',', '.');
                    $trTka = isset($tr['tka_total']) && ($tr['tka_count'] ?? 0) > 0
                        ? (fmod((float) $tr['tka_total'], 1.0) === 0.0
                            ? number_format((float) $tr['tka_total'], 0, ',', '.')
                            : number_format((float) $tr['tka_total'], 2, ',', '.'))
                        : '-';
                @endphp
                <tr>
                    <td class="text-center font-bold">#{{ $tr['rank'] ?? '-' }}</td>
                    <td class="font-bold">{{ mb_strtoupper((string) ($tr['name'] ?? '-'), 'UTF-8') }}</td>
                    <td class="text-center">
                        <strong>{{ $trTotal }}</strong><br>
                        <span style="font-size: 6.8px;">TKA: {{ $trTka }}</span>
                    </td>
                    <td>{{ $tr['tie_recommendation'] ?? 'Total nilai sama.' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif

</body>
</html>
