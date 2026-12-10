<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Piagam Penghargaan Pengurus OSIS - SMA Negeri 1 Gianyar</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 0;
        }
        * {
            box-sizing: border-box;
        }
        html, body {
            margin: 0;
            padding: 0;
            background: #FFFDFB;
            font-family: 'DejaVu Serif', Georgia, 'Times New Roman', serif;
            color: #111827;
        }
        .piagam-page {
            width: 1122px;
            height: 793px;
            position: relative;
            overflow: hidden;
        }
        .piagam-page-break {
            page-break-after: always;
        }
        .piagam-sheet {
            position: relative;
            width: 1122px;
            height: 793px;
            background-color: #FFFFFF;
            overflow: hidden;
            font-family: 'DejaVu Serif', Georgia, 'Times New Roman', serif;
        }
        .piagam-frame-bg {
            position: absolute;
            top: 0;
            left: 0;
            width: 1122px;
            height: 793px;
            z-index: 1;
        }
        .piagam-watermark {
            position: absolute;
            top: 255px;
            left: 406px;
            width: 310px;
            height: auto;
            opacity: 0.08;
            z-index: 2;
        }
        .piagam-content {
            position: relative;
            z-index: 5;
            text-align: center;
            padding: 36px 96px 0 96px;
        }
        .piagam-kop-wrap {
            width: 710px;
            margin: 0 auto;
            text-align: center;
        }
        table.piagam-kop-table {
            width: 100%;
            border-collapse: collapse;
            margin: 0 auto;
            border: none;
        }
        table.piagam-kop-table td {
            border: none;
            padding: 0;
            vertical-align: middle;
            background: transparent;
        }
        td.piagam-kop-logo-left {
            width: 96px;
            text-align: right;
            padding-right: 12px;
        }
        td.piagam-kop-logo-right {
            width: 96px;
            text-align: left;
            padding-left: 12px;
        }
        td.piagam-kop-logo-left img,
        td.piagam-kop-logo-right img {
            width: auto;
            max-width: 84px;
            height: 88px;
            display: inline-block;
        }
        td.piagam-kop-center {
            text-align: center;
            font-family: Arial, Helvetica, 'DejaVu Sans', sans-serif;
            color: #000000;
            line-height: 1.08;
        }
        .piagam-kop-aksara {
            margin: 1px 0 0 0;
            line-height: 1;
            text-align: center;
        }
        .piagam-kop-aksara img {
            display: inline-block;
            vertical-align: middle;
        }
        .piagam-kop-pemprov {
            font-size: 16px;
            font-weight: normal;
            letter-spacing: 0.4px;
            color: #000000;
            margin: 1px 0 2px 0;
            text-transform: uppercase;
        }
        .piagam-kop-sekolah {
            font-size: 23px;
            font-weight: bold;
            letter-spacing: 0.7px;
            color: #000000;
            margin: 1px 0 2px 0;
            text-transform: uppercase;
        }
        .piagam-kop-alamat {
            font-size: 12px;
            color: #000000;
            margin-top: 1px;
            line-height: 1.22;
        }
        .piagam-kop-kontak {
            font-size: 11.5px;
            color: #000000;
            line-height: 1.22;
        }
        .piagam-kop-npsn {
            font-size: 12px;
            color: #000000;
            letter-spacing: 0.3px;
            margin-top: 1px;
        }
        .piagam-kop-line {
            margin-top: 5px;
            border-top: 3px solid #000000;
            height: 0;
            width: 100%;
        }
        .piagam-title {
            margin-top: 10px;
            font-size: 25.5px;
            font-weight: bold;
            letter-spacing: 0.9px;
            color: #111827;
            line-height: 1.15;
        }
        .piagam-number {
            margin-top: 4px;
            font-size: 12.5px;
            font-weight: bold;
            color: #111827;
            letter-spacing: 0.3px;
        }
        .piagam-divider-wrap {
            margin-top: 6px;
            text-align: center;
        }
        .piagam-divider-img {
            width: 260px;
            height: auto;
            display: inline-block;
        }
        .piagam-label-italic {
            font-size: 15px;
            font-style: italic;
            color: #1F2937;
        }
        .piagam-recipient {
            margin-top: 6px;
            font-size: 27px;
            font-weight: bold;
            color: #781828;
            line-height: 1.2;
        }
        .piagam-role {
            margin: 5px auto 0 auto;
            max-width: 740px;
            font-size: 15.5px;
            font-weight: bold;
            color: #781828;
            line-height: 1.3;
        }
        .piagam-desc {
            margin: 12px auto 0 auto;
            max-width: 730px;
            font-size: 13px;
            font-style: italic;
            color: #374151;
            line-height: 1.5;
        }
        .piagam-sign {
            margin-top: 18px;
            font-size: 13px;
            color: #1F2937;
            line-height: 1.4;
            text-align: center;
        }
        .piagam-sign-inner {
            position: relative;
            display: block;
            width: 320px;
            margin: 0 auto;
            text-align: center;
        }
        .piagam-sign-text {
            position: relative;
            z-index: 6;
        }
        .piagam-ttd-spacer {
            height: 52px;
        }
        .piagam-ttd-overlay {
            position: absolute;
            top: 8px;
            left: 18px;
            width: 245px;
            height: auto;
            z-index: 20;
        }
        .piagam-kepsek-name {
            font-weight: bold;
            color: #111827;
        }
        .piagam-kepsek-nip {
            font-weight: bold;
            color: #111827;
        }
    </style>
</head>
<body>
@foreach($members as $member)
    <div class="piagam-page {{ !$loop->last ? 'piagam-page-break' : '' }}">
        @include('partials.osis-piagam-sheet', [
            'member'         => $member,
            'settings'       => $settings,
            'assets'         => $assets,
            'customName'     => $customName ?? null,
            'customPosition' => $customPosition ?? null,
        ])
    </div>
@endforeach
</body>
</html>
