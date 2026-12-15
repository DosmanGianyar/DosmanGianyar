<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Status Login Akun Orang Tua — Kelas {{ $schoolClass->name }}</title>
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
.badge-ok { color: #166534; font-weight: bold; }
.badge-no { color: #b91c1c; font-weight: bold; }
.badge-na { color: #64748b; font-style: italic; }
.sub { font-size: 8pt; color: #555; }
.ttd-wrap { width: 100%; margin-top: 22px; border-collapse: collapse; }
.ttd-wrap td { width: 50%; vertical-align: top; font-size: 10pt; }
</style>
</head>
<body>
@include('partials.kop-surat-pdf')

<div class="title-block">
    <h2>REKAP STATUS LOGIN AKUN ORANG TUA (SIMAK DOSMAN)</h2>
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
        <td>Sudah / Belum Login</td>
        <td>:</td>
        <td><strong>{{ $summary['logged_in_count'] }}</strong> sudah / <strong>{{ $summary['not_logged_in_count'] + $summary['no_account_count'] }}</strong> belum</td>
    </tr>
</table>

<table class="data-table">
    <thead>
        <tr>
            <th style="width: 28px;">No</th>
            <th style="width: 68px;">NIS</th>
            <th style="width: 175px;">Nama Lengkap Siswa</th>
            <th>Nama Orang Tua / Wali</th>
            <th style="width: 115px;">Status Login Ortu</th>
        </tr>
    </thead>
    <tbody>
        @forelse($students as $idx => $s)
        <tr>
            <td class="center">{{ $idx + 1 }}</td>
            <td class="center">{{ $s['nis'] }}</td>
            <td>{{ $s['name'] }}</td>
            <td>
                {{ $s['parent_name'] }}
                @if($s['parent_name'] !== '—')
                    <span class="sub">({{ $s['parent_relation_label'] }})</span>
                @endif
            </td>
            <td class="center">
                @if($s['status_key'] === 'logged_in')
                    <span class="badge-ok">Sudah Login</span>
                    @if(!empty($s['last_login_human']))
                        <br><span class="sub">{{ $s['last_login_human'] }}</span>
                    @endif
                @elseif($s['status_key'] === 'not_logged_in')
                    <span class="badge-no">Belum Login</span>
                @else
                    <span class="badge-na">Belum Ada Akun</span>
                @endif
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="5" class="center">Tidak ada data siswa pada kelas ini.</td>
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
