<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Rekap Keaktifan Kelas — {{ $schoolClass['name'] ?? '' }}</title>
<style>
@page { size: A4 portrait; margin: 14mm 15mm; }
body { font-family: 'Times New Roman', Times, serif; font-size: 10.5pt; color: #111; line-height: 1.35; }
.title-block { text-align: center; margin: 10px 0 12px; }
.title-block h2 { margin: 0; font-size: 12.5pt; text-transform: uppercase; text-decoration: underline; }
.title-block p { margin: 3px 0 0; font-size: 10pt; font-weight: bold; }
.meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10pt; }
.meta td { padding: 2px 4px; }
.data-table { width: 100%; border-collapse: collapse; font-size: 9.5pt; }
.data-table th { background: #e8eef5; border: 1px solid #333; padding: 6px 5px; text-align: center; font-weight: bold; }
.data-table td { border: 1px solid #333; padding: 5px 6px; vertical-align: middle; }
.center { text-align: center; }
.ok { color: #166534; font-weight: bold; }
.bad { color: #b91c1c; font-weight: bold; }
.note-formula { margin-top: 8px; font-size: 8.5pt; color: #555; font-style: italic; }
.ttd-wrap { width: 100%; margin-top: 22px; border-collapse: collapse; }
.ttd-wrap td { width: 50%; vertical-align: top; font-size: 10pt; }
</style>
</head>
<body>
@include('partials.kop-surat-pdf')

<div class="title-block">
    <h2>REKAP KEAKTIFAN SISWA DI KELAS</h2>
    <p>{{ $periodLabel }}</p>
</div>

<table class="meta">
    <tr>
        <td style="width: 120px;">Kelas</td>
        <td style="width: 12px;">:</td>
        <td><strong>{{ $schoolClass['name'] ?? '—' }}</strong></td>
        <td style="width: 120px;">Guru Pengajar</td>
        <td style="width: 12px;">:</td>
        <td><strong>{{ $teacher->name }}</strong></td>
    </tr>
    <tr>
        <td>Mata Pelajaran</td>
        <td>:</td>
        <td>{{ $subject['name'] ?? 'Semua Mapel Guru' }}</td>
        <td>Total Tanda</td>
        <td>:</td>
        <td><span class="ok">Aktif: {{ $summary['total_active'] }}</span> &nbsp;|&nbsp; <span class="bad">Silang: {{ $summary['total_disruptive'] }}</span></td>
    </tr>
</table>

<table class="data-table">
    <thead>
        <tr>
            <th style="width: 28px;">No</th>
            <th style="width: 72px;">NIS</th>
            <th>Nama Lengkap Siswa</th>
            <th style="width: 68px;">Aktif (✓)</th>
            <th style="width: 68px;">Silang (✗)</th>
            <th style="width: 60px;">Selisih</th>
            @if($withScore)
            <th style="width: 72px;">Nilai</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @forelse($students as $idx => $s)
        <tr>
            <td class="center">{{ $idx + 1 }}</td>
            <td class="center">{{ $s['nis'] }}</td>
            <td>{{ $s['name'] }}</td>
            <td class="center {{ $s['total_active'] > 0 ? 'ok' : '' }}">{{ $s['total_active'] }}</td>
            <td class="center {{ $s['total_disruptive'] > 0 ? 'bad' : '' }}">{{ $s['total_disruptive'] }}</td>
            <td class="center">{{ $s['net_score'] > 0 ? '+' . $s['net_score'] : $s['net_score'] }}</td>
            @if($withScore)
            <td class="center"><strong>{{ $s['converted_score'] }}</strong></td>
            @endif
        </tr>
        @empty
        <tr>
            <td colspan="{{ $withScore ? 7 : 6 }}" class="center">Tidak ada data siswa.</td>
        </tr>
        @endforelse
    </tbody>
</table>

@if($withScore)
<p class="note-formula">
    Rumus konversi nilai opsional: Nilai Dasar ({{ $baseScore }}) + (Aktif × {{ $activeWeight }}) − (Silang × {{ $disruptiveWeight }}), dibatasi 0–100.
</p>
@endif

<table class="ttd-wrap">
    <tr>
        <td></td>
        <td style="text-align: center;">
            Gianyar, {{ $printedAt }}<br>
            Guru Mata Pelajaran,
            <br><br><br><br>
            <strong><u>{{ $teacher->name }}</u></strong><br>
            @if(!empty($teacher->nip))
                NIP. {{ $teacher->nip }}
            @endif
        </td>
    </tr>
</table>
</body>
</html>
