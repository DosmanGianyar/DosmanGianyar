<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Daftar Ekstrakurikuler Siswa — Kelas {{ $schoolClass->name }}</title>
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
.data-table td { border: 1px solid #333; padding: 5px 6px; vertical-align: top; }
.center { text-align: center; }
.muted { color: #666; font-style: italic; }
.tag { display: inline-block; background: #eff6ff; border: 1px solid #bfdbfe; color: #1e3a8a; border-radius: 3px; padding: 1px 5px; margin: 1px 2px 1px 0; font-size: 8.5pt; }
.tag-pending { background: #fef3c7; border-color: #fcd34d; color: #92400e; }
.summary { margin-top: 10px; font-size: 9.5pt; }
.ttd-wrap { width: 100%; margin-top: 22px; border-collapse: collapse; }
.ttd-wrap td { width: 50%; vertical-align: top; font-size: 10pt; }
</style>
</head>
<body>
@include('partials.kop-surat-pdf')

<div class="title-block">
    <h2>DAFTAR PILIHAN EKSTRAKURIKULER SISWA</h2>
    <p>Kelas {{ $schoolClass->name }}</p>
</div>

<table class="meta">
    <tr>
        <td style="width: 130px;">Kelas</td>
        <td style="width: 12px;">:</td>
        <td><strong>{{ $schoolClass->name }}</strong></td>
        <td style="width: 130px;">Total Siswa</td>
        <td style="width: 12px;">:</td>
        <td><strong>{{ $summary['total_students'] }}</strong> siswa</td>
    </tr>
    <tr>
        <td>Wali Kelas</td>
        <td>:</td>
        <td>{{ $teacher?->name ?? '—' }}</td>
        <td>Sudah / Belum Pilih</td>
        <td>:</td>
        <td><strong>{{ $summary['students_with_extra'] }}</strong> sudah / <strong>{{ $summary['students_without_extra'] }}</strong> belum</td>
    </tr>
</table>

<table class="data-table">
    <thead>
        <tr>
            <th style="width: 30px;">No</th>
            <th style="width: 72px;">NIS</th>
            <th style="width: 195px;">Nama Lengkap Siswa</th>
            <th>Pilihan Ekstrakurikuler / Organisasi</th>
            <th style="width: 50px;">Jml</th>
        </tr>
    </thead>
    <tbody>
        @forelse($students as $idx => $s)
        <tr>
            <td class="center">{{ $idx + 1 }}</td>
            <td class="center">{{ $s['nis'] }}</td>
            <td>{{ $s['name'] }}</td>
            <td>
                @if(count($s['extracurriculars']) > 0)
                    @foreach($s['extracurriculars'] as $ex)
                        <span class="tag {{ $ex['status'] === 'pending_join' ? 'tag-pending' : '' }}">
                            {{ $ex['name'] }}@if($ex['status'] === 'pending_join') (Pending)@endif
                        </span>
                    @endforeach
                @else
                    <span class="muted">Belum memilih ekstrakurikuler</span>
                @endif
            </td>
            <td class="center">{{ $s['total_extras'] }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="5" class="center muted">Tidak ada data siswa pada kelas ini.</td>
        </tr>
        @endforelse
    </tbody>
</table>

<table class="ttd-wrap">
    <tr>
        <td></td>
        <td style="text-align: center;">
            Gianyar, {{ $printedAt }}<br>
            Wali Kelas {{ $schoolClass->name }},
            <br><br><br><br>
            <strong><u>{{ $teacher?->name ?? '....................................' }}</u></strong><br>
            @if(!empty($teacher?->nip))
                NIP. {{ $teacher->nip }}
            @endif
        </td>
    </tr>
</table>
</body>
</html>
