<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Daftar Data Kelas dan Wali Kelas — SMA Negeri 1 Gianyar</title>
<style>
  @page { size: A4 portrait; margin: 12mm 14mm 12mm 14mm; }
  * { box-sizing: border-box; }
  body {
    font-family: 'Arial', 'Helvetica', 'DejaVu Sans', sans-serif;
    font-size: 9.5pt;
    color: #0f172a;
    line-height: 1.35;
    margin: 0;
    padding: 0;
  }

  /* ── Judul Dokumen ────────────────────────────────────────────── */
  .doc-header { text-align: center; margin: 10px 0 10px; }
  .doc-title {
    font-size: 12pt;
    font-weight: bold;
    text-transform: uppercase;
    text-decoration: underline;
    letter-spacing: 0.4px;
    color: #0f2452;
  }
  .doc-subtitle {
    font-size: 9.5pt;
    font-weight: bold;
    margin-top: 3px;
    color: #1e293b;
  }
  .doc-filter {
    font-size: 8.5pt;
    font-style: italic;
    color: #475569;
    margin-top: 2px;
  }

  /* ── Ringkasan Metadata ───────────────────────────────────────── */
  .meta-table {
    width: 100%;
    table-layout: fixed;
    border-collapse: collapse;
    margin-bottom: 10px;
    font-size: 9pt;
    background-color: #f8fafc;
    border: 1px solid #cbd5e1;
  }
  .meta-table td {
    padding: 5px 8px;
    border: none;
    vertical-align: middle;
  }
  .meta-label { width: 140px; font-weight: bold; color: #334155; }
  .meta-colon { width: 12px; font-weight: bold; text-align: center; color: #334155; }

  /* ── Tabel Data Kelas ─────────────────────────────────────────── */
  table.data-table {
    width: 100%;
    table-layout: fixed;
    border-collapse: collapse;
    margin-bottom: 12px;
    font-size: 8.8pt;
  }
  table.data-table th {
    background-color: #0f2452;
    color: #ffffff;
    font-weight: bold;
    padding: 6px 5px;
    border: 1px solid #0f2452;
    text-align: center;
    font-size: 8.2pt;
    word-wrap: break-word;
  }
  table.data-table td {
    padding: 5px 6px;
    border: 1px solid #94a3b8;
    vertical-align: middle;
    word-wrap: break-word;
  }
  table.data-table tbody tr:nth-child(even) td {
    background-color: #f8fafc;
  }
  table.data-table tfoot td {
    background-color: #e2e8f0;
    font-weight: bold;
    color: #0f2452;
    border: 1px solid #64748b;
    padding: 6px 6px;
  }
  .text-center { text-align: center; }
  .text-right { text-align: right; }
  .muted { color: #64748b; font-style: italic; }

  /* ── Rekap Per Tingkat ────────────────────────────────────────── */
  .summary-title {
    font-size: 9pt;
    font-weight: bold;
    color: #0f2452;
    margin: 6px 0 4px;
    text-transform: uppercase;
  }
  table.summary-table {
    width: 68%;
    table-layout: fixed;
    border-collapse: collapse;
    margin-bottom: 14px;
    font-size: 8.5pt;
    page-break-inside: avoid;
  }
  table.summary-table th {
    background-color: #1e3a8a;
    color: #ffffff;
    font-weight: bold;
    padding: 4px 5px;
    border: 1px solid #1e3a8a;
    text-align: center;
  }
  table.summary-table td {
    padding: 4px 6px;
    border: 1px solid #94a3b8;
    text-align: center;
  }

  /* ── Tanda Tangan Formal ──────────────────────────────────────── */
  .ttd-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 16px;
    page-break-inside: avoid;
    font-size: 9.5pt;
  }
  .ttd-table td {
    border: none;
    vertical-align: top;
    padding: 0 8px;
  }
  .ttd-space { height: 54px; }

  .footer-note {
    font-size: 7.8pt;
    color: #64748b;
    text-align: right;
    border-top: 0.5px solid #cbd5e1;
    padding-top: 4px;
    margin-top: 14px;
    font-style: italic;
  }
</style>
</head>
<body>

{{-- ── KOP SURAT RESMI SEKOLAH ─────────────────────────────────── --}}
@include('partials.kop-surat-pdf')

@php
  $gradeRoman = match ($grade) {
      '10' => 'X (Sepuluh)',
      '11' => 'XI (Sebelas)',
      '12' => 'XII (Dua Belas)',
      default => 'Semua Tingkat (X, XI, dan XII)',
  };
@endphp

{{-- ── JUDUL DOKUMEN ───────────────────────────────────────────── --}}
<div class="doc-header">
  <div class="doc-title">DAFTAR DATA KELAS DAN WALI KELAS</div>
  <div class="doc-subtitle">SMA NEGERI 1 GIANYAR</div>
  <div class="doc-filter">Cakupan Data: Tingkat {{ $gradeRoman }}</div>
</div>

{{-- ── RINGKASAN SINGKAT ───────────────────────────────────────── --}}
<table class="meta-table">
  <tr>
    <td class="meta-label">Jumlah Rombel / Kelas</td>
    <td class="meta-colon">:</td>
    <td><strong>{{ $totalClasses }} Kelas</strong></td>
    <td class="meta-label">Tanggal Cetak</td>
    <td class="meta-colon">:</td>
    <td>{{ now()->locale('id')->isoFormat('D MMMM Y') }}</td>
  </tr>
  <tr>
    <td class="meta-label">Total Peserta Didik</td>
    <td class="meta-colon">:</td>
    <td colspan="4">
      <strong>{{ $totalStudents }} Siswa</strong>
      (Laki-laki: <strong>{{ $totalMale }}</strong>, Perempuan: <strong>{{ $totalFemale }}</strong>)
    </td>
  </tr>
</table>

{{-- ── TABEL DATA KELAS ────────────────────────────────────────── --}}
<table class="data-table">
  <thead>
    <tr>
      <th style="width: 5%;">NO</th>
      <th style="width: 14%;">NAMA KELAS</th>
      <th style="width: 9%;">TINGKAT</th>
      <th style="width: 14%;">JURUSAN</th>
      <th style="width: 36%;">WALI KELAS</th>
      <th style="width: 6%;">L</th>
      <th style="width: 6%;">P</th>
      <th style="width: 10%;">JUMLAH SISWA</th>
    </tr>
  </thead>
  <tbody>
    @forelse($classes as $i => $class)
    <tr>
      <td class="text-center">{{ $i + 1 }}</td>
      <td class="text-center"><strong>{{ $class->name }}</strong></td>
      <td class="text-center">{{ $class->grade ?? '—' }}</td>
      <td class="text-center">{{ $class->major ?: 'Umum' }}</td>
      <td>
        @if($class->homeroomTeacher?->name)
          {{ $class->homeroomTeacher->name }}
        @else
          <span class="muted">Belum ditentukan</span>
        @endif
      </td>
      <td class="text-center">{{ (int) ($class->male_count ?? 0) }}</td>
      <td class="text-center">{{ (int) ($class->female_count ?? 0) }}</td>
      <td class="text-center"><strong>{{ (int) ($class->students_count ?? 0) }}</strong></td>
    </tr>
    @empty
    <tr>
      <td colspan="8" class="text-center muted" style="padding: 16px;">
        Tidak ada data kelas yang sesuai dengan filter.
      </td>
    </tr>
    @endforelse
  </tbody>
  @if($classes->isNotEmpty())
  <tfoot>
    <tr>
      <td colspan="5" class="text-right">TOTAL KESELURUHAN ({{ $totalClasses }} Kelas)</td>
      <td class="text-center">{{ $totalMale }}</td>
      <td class="text-center">{{ $totalFemale }}</td>
      <td class="text-center">{{ $totalStudents }}</td>
    </tr>
  </tfoot>
  @endif
</table>

{{-- ── REKAP PER TINGKAT (SAAT MENAMPILKAN SEMUA TINGKAT) ──────── --}}
@if($grade === '' && $gradeSummary->count() > 1)
  <div class="summary-title">Rekapitulasi Per Tingkat</div>
  <table class="summary-table">
    <thead>
      <tr>
        <th style="width: 24%;">TINGKAT</th>
        <th style="width: 20%;">JUMLAH KELAS</th>
        <th style="width: 18%;">LAKI-LAKI</th>
        <th style="width: 18%;">PEREMPUAN</th>
        <th style="width: 20%;">TOTAL SISWA</th>
      </tr>
    </thead>
    <tbody>
      @foreach($gradeSummary as $gKey => $sum)
      <tr>
        <td><strong>Tingkat {{ $gKey }}</strong></td>
        <td>{{ $sum['classes'] }}</td>
        <td>{{ $sum['male'] }}</td>
        <td>{{ $sum['female'] }}</td>
        <td><strong>{{ $sum['students'] }}</strong></td>
      </tr>
      @endforeach
    </tbody>
  </table>
@endif

{{-- ── TANDA TANGAN FORMAL KEPALA SEKOLAH ──────────────────────── --}}
<table class="ttd-table">
  <tr>
    <td style="width: 58%;"></td>
    <td style="width: 42%; text-align: center;">
      Gianyar, {{ now()->locale('id')->isoFormat('D MMMM Y') }}<br>
      Mengetahui,<br>
      <strong>Kepala SMA Negeri 1 Gianyar,</strong>
      <div class="ttd-space"></div>
      <strong><u>I Wayan Sudra Astra, S.Pd., M.Pd.</u></strong><br>
      NIP. 19710415 199703 1 007
    </td>
  </tr>
</table>

<div class="footer-note">
  Dicetak melalui SIMAK DOSMAN SMA Negeri 1 Gianyar pada {{ now()->locale('id')->isoFormat('D MMMM Y HH:mm') }} WITA.
</div>

</body>
</html>
