<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Rekap Presensi {{ $semester_label }} - Kelas {{ $class_name }}</title>
<style>
  @page { size: A4 landscape; margin: 10mm 12mm 12mm 12mm; }
  * { box-sizing: border-box; }
  body {
    font-family: 'DejaVu Sans', Arial, sans-serif;
    font-size: 8.5pt;
    color: #0f172a;
    line-height: 1.3;
    margin: 0;
    padding: 0;
  }

  .doc-header {
    text-align: center;
    margin-bottom: 10px;
  }
  .doc-title {
    font-size: 11.5pt;
    font-weight: bold;
    text-transform: uppercase;
    text-decoration: underline;
    margin: 0;
    color: #0f172a;
  }
  .doc-subtitle {
    font-size: 9pt;
    font-weight: bold;
    margin-top: 2px;
    color: #1e3a8a;
  }

  .meta-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 8px;
    font-size: 8.2pt;
  }
  .meta-table td {
    padding: 4px 8px;
    border: 1px solid #cbd5e1;
    background-color: #f8fafc;
  }

  table.data-table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
    font-size: 7.6pt;
    margin-bottom: 10px;
  }
  table.data-table th {
    background-color: #1e3a8a;
    color: #ffffff;
    font-weight: bold;
    padding: 4px 3px;
    border: 1px solid #1e3a8a;
    text-align: center;
    vertical-align: middle;
    font-size: 7.4pt;
  }
  table.data-table th.sub-th {
    background-color: #2563eb;
    font-size: 6.8pt;
    padding: 3px 2px;
  }
  table.data-table td {
    padding: 4px 4px;
    border: 1px solid #94a3b8;
    vertical-align: middle;
    word-wrap: break-word;
  }
  table.data-table tbody tr:nth-child(even) td {
    background-color: #f8fafc;
  }
  .c { text-align: center; }
  .r { text-align: right; }

  .m-cell {
    text-align: center;
    font-size: 6.9pt;
    line-height: 1.25;
  }
  .m-hadir {
    font-weight: bold;
    color: #15803d;
  }
  .m-other {
    color: #475569;
    font-size: 6.4pt;
  }
  .m-alpa {
    color: #b91c1c;
    font-weight: bold;
  }

  .tot-h { font-weight: bold; color: #15803d; }
  .tot-t { font-weight: bold; color: #b45309; }
  .tot-i { font-weight: bold; color: #1d4ed8; }
  .tot-s { font-weight: bold; color: #7e22ce; }
  .tot-a { font-weight: bold; color: #b91c1c; }
  .tot-d { font-weight: bold; color: #0f766e; }

  .pct-high { font-weight: bold; color: #15803d; }
  .pct-mid  { font-weight: bold; color: #b45309; }
  .pct-low  { font-weight: bold; color: #b91c1c; }

  .legend {
    font-size: 7pt;
    color: #475569;
    margin-bottom: 12px;
  }

  .ttd-table {
    width: 100%;
    border-collapse: collapse;
    page-break-inside: avoid;
    font-size: 8.5pt;
    margin-top: 8px;
  }
  .ttd-table td {
    border: none;
    vertical-align: top;
    text-align: center;
  }
  .ttd-space { height: 52px; }

  .footer-note {
    font-size: 7pt;
    color: #64748b;
    text-align: right;
    border-top: 0.5px solid #cbd5e1;
    padding-top: 3px;
    margin-top: 10px;
    font-style: italic;
  }
</style>
</head>
<body>

{{-- KOP SURAT RESMI --}}
@include('partials.kop-surat-pdf')

<div class="doc-header">
  <div class="doc-title">REKAPITULASI PRESENSI SISWA PER SEMESTER</div>
  <div class="doc-subtitle">{{ strtoupper($semester_label) }}</div>
</div>

<table class="meta-table">
  <tr>
    <td style="width: 24%;"><strong>Kelas:</strong> {{ $class_name }}</td>
    <td style="width: 32%;"><strong>Wali Kelas:</strong> {{ $homeroom_name }}</td>
    <td style="width: 18%;"><strong>Jumlah Siswa:</strong> {{ $total_students }}</td>
    <td style="width: 14%;"><strong>Hari Efektif:</strong> {{ $working_days }} hari</td>
    <td style="width: 12%;"><strong>Rata-rata:</strong> {{ $avg_pct }}%</td>
  </tr>
</table>

<table class="data-table">
  <thead>
    <tr>
      <th rowspan="2" style="width: 3%;">No</th>
      <th rowspan="2" style="width: 7%;">NIS</th>
      <th rowspan="2" style="width: 18%;">Nama Siswa</th>
      <th colspan="6" style="width: 45%;">Rincian Kehadiran Per Bulan</th>
      <th colspan="7" style="width: 27%;">Total Semester</th>
    </tr>
    <tr>
      @foreach($months as $mNum => $mLabel)
        <th class="sub-th" style="width: 7.5%;">
          {{ $mLabel }}<br>
          <span style="font-weight:normal; font-size:6pt;">({{ $working_days_per_month[$mNum] ?? 0 }}h)</span>
        </th>
      @endforeach
      <th class="sub-th" style="width: 3.6%;">H</th>
      <th class="sub-th" style="width: 3.6%;">T</th>
      <th class="sub-th" style="width: 3.6%;">I</th>
      <th class="sub-th" style="width: 3.6%;">S</th>
      <th class="sub-th" style="width: 3.6%;">A</th>
      <th class="sub-th" style="width: 3.6%;">D</th>
      <th class="sub-th" style="width: 5.4%;">%</th>
    </tr>
  </thead>
  <tbody>
    @forelse($rows as $idx => $row)
      <tr>
        <td class="c">{{ $idx + 1 }}</td>
        <td class="c">{{ $row['nis'] }}</td>
        <td><strong>{{ $row['name'] }}</strong></td>

        @foreach($months as $mNum => $mLabel)
          @php $m = $row['months'][$mNum] ?? ['hadir'=>0,'terlambat'=>0,'izin'=>0,'sakit'=>0,'alpa'=>0,'dispensasi'=>0]; @endphp
          <td class="m-cell">
            <div class="m-hadir">H:{{ $m['hadir'] + $m['terlambat'] + $m['dispensasi'] }}</div>
            <div class="m-other">
              I:{{ $m['izin'] }} S:{{ $m['sakit'] }}
              @if($m['alpa'] > 0)
                <span class="m-alpa">A:{{ $m['alpa'] }}</span>
              @else
                A:0
              @endif
            </div>
          </td>
        @endforeach

        <td class="c tot-h">{{ $row['hadir'] }}</td>
        <td class="c tot-t">{{ $row['terlambat'] }}</td>
        <td class="c tot-i">{{ $row['izin'] }}</td>
        <td class="c tot-s">{{ $row['sakit'] }}</td>
        <td class="c tot-a">{{ $row['alpa'] }}</td>
        <td class="c tot-d">{{ $row['dispensasi'] }}</td>
        <td class="c {{ $row['pct'] >= 90 ? 'pct-high' : ($row['pct'] >= 75 ? 'pct-mid' : 'pct-low') }}">
          {{ $row['pct'] }}%
        </td>
      </tr>
    @empty
      <tr>
        <td colspan="16" class="c" style="padding: 14px; color: #64748b;">
          Belum ada data siswa atau presensi pada kelas dan semester ini.
        </td>
      </tr>
    @endforelse
  </tbody>
</table>

<div class="legend">
  <strong>Keterangan:</strong>
  <strong>H</strong> = Hadir Tepat Waktu &bull;
  <strong>T</strong> = Terlambat &bull;
  <strong>I</strong> = Izin &bull;
  <strong>S</strong> = Sakit &bull;
  <strong>A</strong> = Alpa &bull;
  <strong>D</strong> = Dispensasi &bull;
  <strong>%</strong> = Persentase Kehadiran ((H + T + D) / Hari Efektif &times; 100%). Pada kolom bulan, <em>H</em> mencakup Hadir, Terlambat, dan Dispensasi.
</div>

<table class="ttd-table">
  <tr>
    <td style="width: 35%;">
      Mengetahui,<br>
      <strong>Kepala SMAN 1 Gianyar</strong>
      <div class="ttd-space"></div>
      <strong><u>I Wayan Sudra Astra, S.Pd., M.Pd.</u></strong><br>
      NIP. 19680512 199103 1 008
    </td>
    <td style="width: 30%;"></td>
    <td style="width: 35%;">
      Gianyar, {{ now()->translatedFormat('d F Y') }}<br>
      <strong>Wali Kelas {{ $class_name }}</strong>
      <div class="ttd-space"></div>
      <strong><u>{{ $homeroom_name }}</u></strong>
      @if($homeroom_nip)
        <br>NIP. {{ $homeroom_nip }}
      @endif
    </td>
  </tr>
</table>

<div class="footer-note">
  Dicetak melalui SIMAK DOSMAN pada {{ now()->translatedFormat('d F Y, H:i') }} WITA.
</div>

</body>
</html>
