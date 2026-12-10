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
            background-color: #FFFDFB;
            overflow: hidden;
            font-family: 'DejaVu Serif', Georgia, 'Times New Roman', serif;
        }
        .piagam-edge-left {
            position: absolute;
            top: 0;
            bottom: 0;
            left: 0;
            width: 16px;
            background-color: #EBDACA;
            z-index: 1;
        }
        .piagam-edge-right {
            position: absolute;
            top: 0;
            bottom: 0;
            right: 0;
            width: 16px;
            background-color: #EBDACA;
            z-index: 1;
        }
        .piagam-wave-tr {
            position: absolute;
            top: 0;
            right: 0;
            width: 470px;
            height: 244px;
            z-index: 2;
        }
        .piagam-wave-bl {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 470px;
            height: 244px;
            z-index: 2;
        }
        .piagam-corner-tl {
            position: absolute;
            top: 14px;
            left: 22px;
            width: 215px;
            height: 180px;
            z-index: 3;
        }
        .piagam-corner-br {
            position: absolute;
            bottom: 14px;
            right: 22px;
            width: 215px;
            height: 180px;
            z-index: 3;
        }
        .piagam-watermark {
            position: absolute;
            top: 280px;
            left: 416px;
            width: 290px;
            height: auto;
            opacity: 0.08;
            z-index: 1;
        }
        .piagam-content {
            position: relative;
            z-index: 5;
            text-align: center;
            padding: 24px 96px 0 96px;
        }
        .piagam-kop-wrap {
            text-align: center;
            margin: 0 auto;
        }
        .piagam-kop-img {
            width: 650px;
            height: auto;
            display: inline-block;
        }
        .piagam-title {
            margin-top: 10px;
            font-size: 29px;
            font-weight: bold;
            letter-spacing: 0.8px;
            color: #111827;
            line-height: 1.15;
        }
        .piagam-number {
            margin-top: 4px;
            font-size: 13.5px;
            font-weight: bold;
            color: #111827;
            letter-spacing: 0.3px;
        }
        .piagam-label-italic {
            font-size: 16px;
            font-style: italic;
            color: #1F2937;
        }
        .piagam-recipient {
            margin-top: 6px;
            font-size: 30px;
            font-weight: bold;
            color: #781928;
            line-height: 1.2;
        }
        .piagam-role {
            margin: 6px auto 0 auto;
            max-width: 780px;
            font-size: 18px;
            font-weight: bold;
            color: #781928;
            line-height: 1.3;
        }
        .piagam-desc {
            margin: 14px auto 0 auto;
            max-width: 750px;
            font-size: 13.5px;
            font-style: italic;
            color: #374151;
            line-height: 1.5;
        }
        .piagam-sign {
            margin-top: 22px;
            font-size: 13.5px;
            color: #1F2937;
            line-height: 1.4;
        }
        .piagam-ttd-spacer {
            height: 60px;
        }
        .piagam-ttd-img-wrap {
            height: 60px;
            text-align: center;
        }
        .piagam-ttd-img {
            height: 58px;
            width: auto;
            display: inline-block;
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
