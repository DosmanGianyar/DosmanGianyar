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
            text-align: center;
            margin: 0 auto;
        }
        .piagam-kop-img {
            width: 635px;
            height: auto;
            display: inline-block;
        }
        .piagam-title {
            margin-top: 12px;
            font-size: 30px;
            font-weight: bold;
            letter-spacing: 1px;
            color: #111827;
            line-height: 1.15;
        }
        .piagam-number {
            margin-top: 5px;
            font-size: 13.5px;
            font-weight: bold;
            color: #111827;
            letter-spacing: 0.3px;
        }
        .piagam-divider-wrap {
            margin-top: 8px;
            text-align: center;
        }
        .piagam-divider-img {
            width: 280px;
            height: auto;
            display: inline-block;
        }
        .piagam-label-italic {
            font-size: 16.5px;
            font-style: italic;
            color: #1F2937;
        }
        .piagam-recipient {
            margin-top: 8px;
            font-size: 31px;
            font-weight: bold;
            color: #781828;
            line-height: 1.2;
        }
        .piagam-role {
            margin: 6px auto 0 auto;
            max-width: 780px;
            font-size: 18.5px;
            font-weight: bold;
            color: #781828;
            line-height: 1.3;
        }
        .piagam-desc {
            margin: 14px auto 0 auto;
            max-width: 750px;
            font-size: 13.5px;
            font-style: italic;
            color: #374151;
            line-height: 1.55;
        }
        .piagam-sign {
            margin-top: 22px;
            font-size: 13.5px;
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
