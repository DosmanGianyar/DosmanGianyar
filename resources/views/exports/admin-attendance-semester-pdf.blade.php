<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Rekap Presensi {{ $semester_label }} - Kelas {{ $class_name }}</title>
<style>
  @page { size: A4 landscape; margin: 8mm 10mm 10mm 10mm; }
  * { box-sizing: border-box; }
  body {
    font-family: 'DejaVu Sans', Arial, sans-serif;
    font-size: 8pt;
    color: #0f172a;
    line-height: 1.25;
    margin: 0;
    padding: 0;
  }

  .page-break { page-break-before: always; }

  .doc-header {
    text-align: center;
    margin-bottom: 6px;
  }
  .doc-title {
    font-size: 11pt;
    font-weight: bold;
    text-transform: uppercase;
    text-decoration: underline;
    margin: 0;
    color: #0f172a;
  }
  .doc-subtitle {
    font-size: 8.8pt;
    font-weight: bold;
    margin-top: 2px;
    color: #1e3a8a;
  }

  .meta-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 6px;
    font-size: 8pt;
  }
  .meta-table td {
    padding: 3px 6px;
    border: 1px solid #cbd5e1;
    background-color: #f8fafc;
  }

  /* ── Grid Harian Per Bulan (1 s/d 31) ───────────────────────────────── */
  table.grid-table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
    font-size: 6.8pt;
    margin-bottom: 6px;
  }
  table.grid-table th, table.grid-table td {
    border: 0.75px solid #334155;
    text-align: center;
    vertical-align: middle;
    padding: 1px 0;
    height: 14px;
  }
  table.grid-table th {
    background-color: #f1f5f9;
    font-weight: bold;
    font-size: 6.8pt;
  }
  table.grid-table td.g-name {
    text-align: left;
    padding: 1px 3px;
    font-weight: bold;
    font-size: 6.6pt;
    line-height: 1.15;
    word-wrap: break-word;
  }

  .bg-hadir      { background-color: #16a34a; color: #ffffff; font-weight: bold; }
  .bg-terlambat  { background-color: #eab308; color: #000000; font-weight: bold; }
  .bg-lupa       { background-color: #9333ea; color: #ffffff; font-weight: bold; font-size: 6pt; }
  .bg-sakit      { background-color: #a855f7; color: #ffffff; font-weight: bold; }
  .bg-izin       { background-color: #2563eb; color: #ffffff; font-weight: bold; }
  .bg-dispensasi { background-color: #0d9488; color: #ffffff; font-weight: bold; }
  .bg-alpa       { background-color: #dc2626; color: #ffffff; font-weight: bold; }
  .bg-libur      { background-color: #e2e8f0; color: #000000; font-weight: bold; }
  .bg-libur-sun  { background-color: #e2e8f0; color: #dc2626; font-weight: bold; }
  .bg-future     { background-color: #f8fafc; color: #cbd5e1; }
  .sum-c         { font-weight: bold; font-size: 7pt; }

  /* ── Tabel Ringkasan Total Semester (Bagian Bawah) ─────────────────── */
  table.data-table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
    font-size: 7.4pt;
    margin-bottom: 8px;
  }
  table.data-table th {
    background-color: #1e3a8a;
    color: #ffffff;
    font-weight: bold;
    padding: 4px 3px;
    border: 1px solid #1e3a8a;
    text-align: center;
    vertical-align: middle;
    font-size: 7.2pt;
  }
  table.data-table th.sub-th {
    background-color: #2563eb;
    font-size: 6.7pt;
    padding: 3px 2px;
  }
  table.data-table td {
    padding: 3px 4px;
    border: 1px solid #94a3b8;
    vertical-align: middle;
    word-wrap: break-word;
  }
  table.data-table tbody tr:nth-child(even) td {
    background-color: #f8fafc;
  }
  .c { text-align: center; }

  .m-cell { text-align: center; font-size: 6.8pt; line-height: 1.25; }
  .m-hadir { font-weight: bold; color: #15803d; }
  .m-other { color: #475569; font-size: 6.3pt; }
  .m-alpa  { color: #b91c1c; font-weight: bold; }

  .tot-h  { font-weight: bold; color: #15803d; }
  .tot-t  { font-weight: bold; color: #b45309; }
  .tot-lp { font-weight: bold; color: #7e22ce; background-color: #faf5ff; }
  .tot-i  { font-weight: bold; color: #1d4ed8; }
  .tot-s  { font-weight: bold; color: #6d28d9; }
  .tot-a  { font-weight: bold; color: #b91c1c; }
  .tot-d  { font-weight: bold; color: #0f766e; }
  .m-lupa { color: #7e22ce; font-weight: bold; }

  .pct-high { font-weight: bold; color: #15803d; }
  .pct-mid  { font-weight: bold; color: #b45309; }
  .pct-low  { font-weight: bold; color: #b91c1c; }

  .legend {
    font-size: 6.8pt;
    color: #334155;
    margin-bottom: 6px;
    line-height: 1.35;
  }

  .ttd-table {
    width: 100%;
    border-collapse: collapse;
    page-break-inside: avoid;
    font-size: 8.2pt;
    margin-top: 8px;
  }
  .ttd-table td {
    border: none;
    vertical-align: top;
    text-align: center;
  }
  .ttd-space { height: 48px; }

  .footer-note {
    font-size: 6.8pt;
    color: #64748b;
    text-align: right;
    border-top: 0.5px solid #cbd5e1;
    padding-top: 3px;
    margin-top: 8px;
    font-style: italic;
  }
</style>
</head>
<body>

@php
  $today     = now();
  $shortDays = [1 => 'Sn', 2 => 'Sl', 3 => 'Rb', 4 => 'Km', 5 => 'Jm', 6 => 'Sb', 7 => 'Mg'];
@endphp

{{-- ═══════════════════════════════════════════════════════════════════════════
     BAGIAN 1: REKAP GRID HARIAN PER BULAN (DIULANG 6 BULAN SESUAI SEMESTER)
     ═══════════════════════════════════════════════════════════════════════════ --}}
@foreach($monthly_grids as $mGrid)
  @if(!$loop->first)
    <div class="page-break"></div>
  @endif

  @php
    $gStart       = $mGrid['start'];
    $daysInMonth  = $mGrid['days_in_month'];
    $gMonthName   = $mGrid['month_name'];
    $gHolidays    = $mGrid['holidays'];
    $gSpecialDays = $mGrid['special_days'];
    $gGrid        = $mGrid['grid'];
  @endphp

  @include('partials.kop-surat-pdf')

  <div class="doc-header">
    <div class="doc-title">REKAPITULASI ABSENSI SISWA BULAN {{ strtoupper($gMonthName) }} {{ $year }}</div>
    <div class="doc-subtitle">Tanggal 1 s/d {{ $daysInMonth }} &mdash; {{ $semester_label }}</div>
  </div>

  <table class="meta-table">
    <tr>
      <td style="width: 35%;"><strong>Kelas:</strong> {{ $class_name }}</td>
      <td style="width: 40%;"><strong>Wali Kelas:</strong> {{ $homeroom_name }}</td>
      <td style="width: 25%;"><strong>Hari Efektif Bulan Ini:</strong> {{ $working_days_per_month[$mGrid['month_num']] ?? 0 }} hari</td>
    </tr>
  </table>

  <table class="grid-table">
    <thead>
      <tr>
        <th style="width: 2.3%;" rowspan="2">No</th>
        <th style="width: 4.7%;" rowspan="2">NIS</th>
        <th style="width: 15%; text-align: left; padding-left: 3px;" rowspan="2">Nama Siswa</th>
        <th colspan="{{ $daysInMonth }}">Tanggal ({{ $gMonthName }} {{ $year }})</th>
        <th colspan="5" style="width: 11%;">Rekap</th>
        <th colspan="2" style="width: 4.5%;">Ket.</th>
      </tr>
      <tr>
        @for($d = 1; $d <= $daysInMonth; $d++)
          @php
            $curDate  = $gStart->copy()->setDay($d);
            $dayName  = $shortDays[$curDate->dayOfWeekIso] ?? '';
            $isSunday = $curDate->isSunday();
            $isOff    = ! \App\Models\Holiday::isSchoolDay($curDate, $gHolidays, $gSpecialDays);
            $hStyle   = $isSunday ? 'background-color:#fee2e2;color:#dc2626;' : ($isOff ? 'background-color:#e2e8f0;color:#000;' : '');
          @endphp
          <th style="{{ $hStyle }}">{{ $dayName }}<br>{{ $d }}</th>
        @endfor
        <th style="background-color:#f3e8ff;color:#7e22ce;">S</th>
        <th style="background-color:#dbeafe;color:#1e40af;">I</th>
        <th style="background-color:#fee2e2;color:#991b1b;">A</th>
        <th style="background-color:#ccfbf1;color:#0f766e;">D</th>
        <th style="background-color:#f3f4f6;color:#4b5563;">L</th>
        <th style="background-color:#fef3c7;color:#92400e;">T</th>
        <th style="background-color:#f3e8ff;color:#6b21a8;">Lp</th>
      </tr>
    </thead>
    <tbody>
      @forelse($students as $idx => $student)
        @php
          $studentGrid = $gGrid[$student->id] ?? [];
          $sCount = 0; $iCount = 0; $aCount = 0; $dCount = 0; $lCount = 0; $tCount = 0; $lpCount = 0;
        @endphp
        <tr>
          <td>{{ $idx + 1 }}</td>
          <td>{{ $student->nis ?? '—' }}</td>
          <td class="g-name">{{ $student->name }}</td>

          @for($d = 1; $d <= $daysInMonth; $d++)
            @php
              $curDate     = $gStart->copy()->setDay($d);
              $isSunday    = $curDate->isSunday();
              $isSchoolDay = \App\Models\Holiday::isSchoolDay($curDate, $gHolidays, $gSpecialDays);
              $isFuture    = $curDate->gt($today);

              $attInfo = $studentGrid[$d] ?? null;
              $status  = is_array($attInfo) ? ($attInfo['status'] ?? null) : $attInfo;
              $viaLupa = is_array($attInfo) ? ($attInfo['via_lupa_absen'] ?? false) : false;

              if ($isFuture) {
                  $cls = 'bg-future'; $ch = '-';
              } elseif (! $isSchoolDay) {
                  $cls = $isSunday ? 'bg-libur-sun' : 'bg-libur';
                  $ch = 'L'; $lCount++;
              } elseif ($status === 'hadir') {
                  if ($viaLupa) { $cls = 'bg-lupa'; $ch = 'Lp'; $lpCount++; }
                  else { $cls = 'bg-hadir'; $ch = 'H'; }
              } elseif ($status === 'terlambat') {
                  $cls = 'bg-terlambat'; $ch = 'H'; $tCount++;
              } elseif ($status === 'sakit') {
                  $cls = 'bg-sakit'; $ch = 'S'; $sCount++;
              } elseif ($status === 'izin') {
                  $cls = 'bg-izin'; $ch = 'I'; $iCount++;
              } elseif ($status === 'dispensasi') {
                  $cls = 'bg-dispensasi'; $ch = 'D'; $dCount++;
              } else {
                  $cls = 'bg-alpa'; $ch = 'A'; $aCount++;
              }
            @endphp
            <td class="{{ $cls }}">{{ $ch }}</td>
          @endfor

          <td class="sum-c" style="color:#7e22ce;">{{ $sCount ?: '-' }}</td>
          <td class="sum-c" style="color:#1e40af;">{{ $iCount ?: '-' }}</td>
          <td class="sum-c" style="color:#dc2626;">{{ $aCount ?: '-' }}</td>
          <td class="sum-c" style="color:#0f766e;">{{ $dCount ?: '-' }}</td>
          <td class="sum-c" style="color:#4b5563;">{{ $lCount ?: '-' }}</td>
          <td class="sum-c" style="color:#b45309;">{{ $tCount ?: '-' }}</td>
          <td class="sum-c" style="color:#6b21a8;">{{ $lpCount ?: '-' }}</td>
        </tr>
      @empty
        <tr>
          <td colspan="{{ $daysInMonth + 10 }}" style="padding:10px;color:#64748b;">Tidak ada siswa di kelas ini.</td>
        </tr>
      @endforelse
    </tbody>
  </table>

  <div class="legend">
    <strong>Keterangan:</strong>
    <span style="color:#16a34a;font-weight:bold;">[H] Hijau</span> = Hadir |
    <span style="color:#ca8a04;font-weight:bold;">[H] Kuning</span> = Terlambat (T) |
    <span style="color:#9333ea;font-weight:bold;">[Lp] Ungu</span> = Lupa Absen |
    <span style="color:#7e22ce;font-weight:bold;">[S]</span> = Sakit |
    <span style="color:#2563eb;font-weight:bold;">[I]</span> = Izin |
    <span style="color:#0d9488;font-weight:bold;">[D]</span> = Dispensasi |
    <span style="color:#dc2626;font-weight:bold;">[A] Merah</span> = Alpa |
    <strong>[L]</strong> = Libur (<span style="color:#dc2626;">Merah=Minggu</span>, Hitam=Libur Khusus).
  </div>
@endforeach

{{-- ═══════════════════════════════════════════════════════════════════════════
     BAGIAN 2 (HALAMAN TERAKHIR): REKAPITULASI TOTAL SEMESTER
     ═══════════════════════════════════════════════════════════════════════════ --}}
<div class="page-break"></div>

@include('partials.kop-surat-pdf')

<div class="doc-header">
  <div class="doc-title">REKAPITULASI TOTAL PRESENSI SISWA PER SEMESTER</div>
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
      <th rowspan="2" style="width: 6.5%;">NIS</th>
      <th rowspan="2" style="width: 17.5%;">Nama Siswa</th>
      <th colspan="6" style="width: 45%;">Rincian Kehadiran Per Bulan</th>
      <th colspan="8" style="width: 28%;">Total Semester</th>
    </tr>
    <tr>
      @foreach($months as $mNum => $mLabel)
        <th class="sub-th" style="width: 7.5%;">
          {{ $mLabel }}<br>
          <span style="font-weight:normal; font-size:6pt;">({{ $working_days_per_month[$mNum] ?? 0 }}h)</span>
        </th>
      @endforeach
      <th class="sub-th" style="width: 3.3%;">H</th>
      <th class="sub-th" style="width: 3.1%;">T</th>
      <th class="sub-th" style="width: 3.4%; background-color:#7e22ce;">Lp</th>
      <th class="sub-th" style="width: 3.1%;">I</th>
      <th class="sub-th" style="width: 3.1%;">S</th>
      <th class="sub-th" style="width: 3.4%;">A</th>
      <th class="sub-th" style="width: 3.1%;">D</th>
      <th class="sub-th" style="width: 5.5%;">%</th>
    </tr>
  </thead>
  <tbody>
    @forelse($rows as $idx => $row)
      <tr>
        <td class="c">{{ $idx + 1 }}</td>
        <td class="c">{{ $row['nis'] }}</td>
        <td><strong>{{ $row['name'] }}</strong></td>

        @foreach($months as $mNum => $mLabel)
          @php $m = $row['months'][$mNum] ?? ['hadir'=>0,'terlambat'=>0,'lupa'=>0,'izin'=>0,'sakit'=>0,'alpa'=>0,'dispensasi'=>0]; @endphp
          <td class="m-cell">
            <div class="m-hadir">
              H:{{ $m['hadir'] + $m['terlambat'] + $m['dispensasi'] }}@if(($m['lupa'] ?? 0) > 0) <span class="m-lupa">Lp:{{ $m['lupa'] }}</span>@endif
            </div>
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
        <td class="c tot-lp">{{ $row['lupa'] ?? 0 }}</td>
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
        <td colspan="17" class="c" style="padding: 14px; color: #64748b;">
          Belum ada data siswa atau presensi pada kelas dan semester ini.
        </td>
      </tr>
    @endforelse
  </tbody>
</table>

<div class="legend">
  <strong>Keterangan:</strong>
  <strong>H</strong> = Hadir &bull;
  <strong>T</strong> = Terlambat &bull;
  <strong style="color:#7e22ce;">Lp</strong> = Lupa Absen (disetujui) &bull;
  <strong>I</strong> = Izin &bull;
  <strong>S</strong> = Sakit &bull;
  <strong>A</strong> = Alpa &bull;
  <strong>D</strong> = Dispensasi &bull;
  <strong>%</strong> = Persentase Kehadiran ((H + T + D) / Hari Efektif &times; 100%).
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
