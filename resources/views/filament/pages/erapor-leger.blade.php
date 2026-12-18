<x-filament-panels::page>
@php
    $legers = $this->legers;
    $activeLeger = $this->activeLeger;
    $semesterOptions = $this->semesterOptions;
    $totalClasses = $legers->count();
    $totalStudents = (int) $legers->sum('total_students');
    $totalTies = (int) $legers->sum('tied_groups_count');
    $lastSync = $legers->max('synced_at');
@endphp

<style>
    .el-wrap {
        display: flex;
        flex-direction: column;
        gap: 18px;
        color: #1e293b;
        font-size: 13px;
    }

    /* Ringkasan Statistik */
    .el-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
    }
    .el-stat-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 16px 18px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);
        border-top: 3px solid #cbd5e1;
        transition: box-shadow 0.15s ease;
    }
    .el-stat-card:hover {
        box-shadow: 0 4px 10px rgba(15, 23, 42, 0.07);
    }
    .el-stat-card.accent-blue { border-top-color: #2563eb; }
    .el-stat-card.accent-amber { border-top-color: #d97706; }
    .el-stat-card.accent-emerald { border-top-color: #059669; }
    .el-stat-card.accent-slate { border-top-color: #334155; }

    .el-stat-label {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
    }
    .el-stat-value {
        margin-top: 6px;
        font-size: 26px;
        line-height: 1.15;
        font-weight: 800;
        color: #0f172a;
    }
    .el-stat-value.is-blue { color: #2563eb; }
    .el-stat-value.is-amber { color: #d97706; }
    .el-stat-value.is-sync {
        margin-top: 10px;
        font-size: 14px;
        font-weight: 700;
        color: #334155;
    }

    /* Empty State */
    .el-empty-card {
        background: #ffffff;
        border: 2px dashed #cbd5e1;
        border-radius: 14px;
        padding: 40px 24px;
        text-align: center;
    }
    .el-empty-title {
        font-size: 16px;
        font-weight: 700;
        color: #0f172a;
    }
    .el-empty-desc {
        margin: 8px auto 0;
        max-width: 560px;
        font-size: 13px;
        color: #64748b;
        line-height: 1.6;
    }

    /* Filter Bar */
    .el-filter-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 16px 18px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
    }
    .el-field-label {
        display: block;
        font-size: 12px;
        font-weight: 700;
        color: #475569;
        margin-bottom: 6px;
    }
    .el-input,
    .el-select {
        width: 100%;
        height: 38px;
        padding: 0 12px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background-color: #ffffff;
        color: #0f172a;
        font-size: 13px;
        outline: none;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .el-input:focus,
    .el-select:focus {
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
    }
    .el-select-compact {
        height: 36px;
        padding: 0 10px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background-color: #ffffff;
        color: #0f172a;
        font-size: 12.5px;
        font-weight: 600;
        outline: none;
        cursor: pointer;
    }
    .el-select-compact:focus {
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
    }
    .el-date-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 36px;
        padding: 0 10px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #ffffff;
        font-size: 12px;
        font-weight: 600;
        color: #475569;
    }
    .el-date-input {
        border: none;
        background: transparent;
        color: #0f172a;
        font-size: 12.5px;
        font-weight: 700;
        padding: 0;
        outline: none;
        cursor: pointer;
    }

    /* Main Card */
    .el-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        box-shadow: 0 1px 4px rgba(15, 23, 42, 0.05);
        overflow: hidden;
    }
    .el-card-header {
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding: 16px 20px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
    }
    .el-card-title {
        margin: 0;
        font-size: 17px;
        font-weight: 800;
        color: #0f172a;
    }
    .el-card-sub {
        margin: 4px 0 0;
        font-size: 12.5px;
        color: #64748b;
    }
    .el-actions {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }
    .el-toggle-pill {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        height: 36px;
        padding: 0 12px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #ffffff;
        font-size: 12.5px;
        font-weight: 600;
        color: #334155;
        cursor: pointer;
        user-select: none;
        transition: border-color 0.15s ease, background-color 0.15s ease;
    }
    .el-toggle-pill:hover {
        border-color: #94a3b8;
        background: #f1f5f9;
    }
    .el-toggle-pill input[type="checkbox"] {
        width: 15px;
        height: 15px;
        accent-color: #2563eb;
        cursor: pointer;
    }
    .el-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        height: 36px;
        padding: 0 14px;
        border-radius: 8px;
        font-size: 12.5px;
        font-weight: 700;
        color: #ffffff !important;
        text-decoration: none !important;
        transition: background-color 0.15s ease, transform 0.1s ease;
        white-space: nowrap;
    }
    .el-btn:active {
        transform: translateY(1px);
    }
    .el-btn-pdf {
        background: #059669;
    }
    .el-btn-pdf:hover {
        background: #047857;
    }
    .el-btn-csv {
        background: #0284c7;
    }
    .el-btn-csv:hover {
        background: #0369a1;
    }

    /* Collapsible Tie-Breaker Callout */
    .el-tie-box {
        margin: 16px 20px 0;
        background: #fffbeb;
        border: 1px solid #fcd34d;
        border-radius: 10px;
        overflow: hidden;
    }
    .el-tie-summary {
        padding: 12px 16px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 8px;
        font-size: 13px;
        font-weight: 700;
        color: #92400e;
        list-style: none;
        user-select: none;
    }
    .el-tie-summary::-webkit-details-marker {
        display: none;
    }
    .el-tie-summary-hint {
        font-size: 11.5px;
        font-weight: 600;
        color: #b45309;
        background: #fef3c7;
        border: 1px solid #fde68a;
        border-radius: 999px;
        padding: 2px 10px;
    }
    .el-tie-box[open] .el-tie-summary {
        border-bottom: 1px solid #fde68a;
    }
    .el-tie-body {
        padding: 12px 16px 14px;
        background: #fffdf5;
    }
    .el-tie-rule {
        margin: 0 0 8px;
        font-size: 12px;
        color: #92400e;
        line-height: 1.5;
    }
    .el-tie-list {
        margin: 0;
        padding-left: 18px;
        font-size: 12px;
        color: #78350f;
        line-height: 1.65;
    }

    /* Table */
    .el-table-wrap {
        padding: 16px 20px 20px;
        overflow-x: auto;
    }
    .el-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 12.5px;
        border: 1px solid #e2e8f0;
    }
    .el-table thead th {
        background: #0f2452;
        color: #ffffff;
        font-weight: 700;
        font-size: 11.5px;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        padding: 11px 10px;
        border: 1px solid #1e3a7a;
        text-align: center;
        white-space: nowrap;
    }
    .el-table thead th.is-left {
        text-align: left;
    }
    .el-table thead th.is-total {
        background: #1e3a8a;
    }
    .el-table tbody td {
        padding: 10px;
        border-bottom: 1px solid #e2e8f0;
        border-right: 1px solid #f1f5f9;
        vertical-align: middle;
        color: #334155;
    }
    .el-table tbody tr:nth-child(even) {
        background: #f8fafc;
    }
    .el-table tbody tr:hover {
        background: #eff6ff;
    }
    .el-table tbody tr.is-top3 {
        background: #fefce8;
    }
    .el-table tbody tr.is-top3:hover {
        background: #fef9c3;
    }

    .el-td-center { text-align: center; }
    .el-td-nowrap { white-space: nowrap; }
    .el-td-name {
        font-weight: 700;
        color: #0f172a;
        white-space: nowrap;
    }
    .el-td-mono {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 12px;
        color: #64748b;
        text-align: center;
    }
    .el-td-total {
        text-align: center;
        font-weight: 800;
        font-size: 13.5px;
        color: #1d4ed8;
        background: rgba(239, 246, 255, 0.55);
    }
    .el-td-tka {
        text-align: center;
        font-weight: 700;
        color: #0f766e;
        background: rgba(240, 253, 250, 0.55);
    }
    .el-td-avg {
        text-align: center;
        font-weight: 700;
        color: #0f172a;
    }
    .el-td-status {
        min-width: 220px;
        max-width: 300px;
    }
    .el-tie-note {
        margin-top: 4px;
        font-size: 11.5px;
        color: #92400e;
        line-height: 1.4;
    }
    .el-td-empty {
        padding: 28px 16px !important;
        text-align: center;
        color: #64748b;
    }

    /* Badges */
    .el-rank-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 34px;
        height: 24px;
        padding: 0 8px;
        border-radius: 999px;
        font-weight: 800;
        font-size: 12px;
        background: #f1f5f9;
        color: #334155;
    }
    .el-rank-badge.rank-1 {
        background: #fef08a;
        color: #854d0e;
        border: 1px solid #facc15;
    }
    .el-rank-badge.rank-2 {
        background: #e2e8f0;
        color: #1e293b;
        border: 1px solid #cbd5e1;
    }
    .el-rank-badge.rank-3 {
        background: #fed7aa;
        color: #9a3412;
        border: 1px solid #fdba74;
    }

    .el-gender-pill {
        display: inline-block;
        min-width: 24px;
        padding: 2px 6px;
        border-radius: 6px;
        font-size: 11px;
        font-weight: 800;
        text-align: center;
    }
    .el-gender-pill.is-l {
        background: #e0f2fe;
        color: #0369a1;
    }
    .el-gender-pill.is-p {
        background: #fce7f3;
        color: #be185d;
    }
    .el-gender-pill.is-none {
        background: #f1f5f9;
        color: #94a3b8;
    }

    .el-badge {
        display: inline-block;
        padding: 2px 9px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
    }
    .el-badge-tie {
        background: #fef3c7;
        color: #92400e;
        border: 1px solid #fcd34d;
    }
    .el-badge-top3 {
        background: #dcfce7;
        color: #166534;
        border: 1px solid #86efac;
    }
    .el-badge-rank {
        background: #eff6ff;
        color: #1e40af;
        border: 1px solid #bfdbfe;
    }

    /* Responsive */
    @media (max-width: 960px) {
        .el-stats,
        .el-filter-card {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 540px) {
        .el-stats,
        .el-filter-card {
            grid-template-columns: minmax(0, 1fr);
        }
        .el-card-header,
        .el-table-wrap {
            padding-left: 14px;
            padding-right: 14px;
        }
        .el-tie-box {
            margin-left: 14px;
            margin-right: 14px;
        }
    }

    /* Dark Mode Overrides */
    .dark .el-wrap { color: #e2e8f0; }
    .dark .el-stat-card,
    .dark .el-filter-card,
    .dark .el-card,
    .dark .el-empty-card {
        background: #111827;
        border-color: #1f2937;
    }
    .dark .el-stat-label,
    .dark .el-card-sub,
    .dark .el-empty-desc,
    .dark .el-field-label { color: #9ca3af; }
    .dark .el-stat-value,
    .dark .el-stat-value.is-sync,
    .dark .el-card-title,
    .dark .el-empty-title,
    .dark .el-td-name,
    .dark .el-td-avg { color: #f8fafc; }
    .dark .el-stat-value.is-blue { color: #60a5fa; }
    .dark .el-stat-value.is-amber { color: #fbbf24; }
    .dark .el-input,
    .dark .el-select,
    .dark .el-select-compact,
    .dark .el-toggle-pill,
    .dark .el-date-pill {
        background: #1f2937;
        border-color: #374151;
        color: #f3f4f6;
    }
    .dark .el-date-input {
        color: #f3f4f6;
        color-scheme: dark;
    }
    .dark .el-card-header {
        background: #0f172a;
        border-bottom-color: #1f2937;
    }
    .dark .el-tie-box {
        background: rgba(120, 53, 15, 0.25);
        border-color: rgba(217, 119, 6, 0.5);
    }
    .dark .el-tie-summary { color: #fde68a; }
    .dark .el-tie-summary-hint {
        background: rgba(146, 64, 14, 0.45);
        border-color: rgba(217, 119, 6, 0.6);
        color: #fef3c7;
    }
    .dark .el-tie-body { background: rgba(17, 24, 39, 0.6); }
    .dark .el-tie-rule,
    .dark .el-tie-list,
    .dark .el-tie-note { color: #fcd34d; }
    .dark .el-table { border-color: #1f2937; }
    .dark .el-table tbody td {
        color: #cbd5e1;
        border-bottom-color: #1f2937;
        border-right-color: #1f2937;
    }
    .dark .el-table tbody tr:nth-child(even) { background: rgba(31, 41, 55, 0.45); }
    .dark .el-table tbody tr:hover { background: rgba(30, 58, 138, 0.25); }
    .dark .el-table tbody tr.is-top3 { background: rgba(113, 63, 18, 0.22); }
    .dark .el-td-total {
        color: #93c5fd;
        background: rgba(30, 58, 138, 0.22);
    }
    .dark .el-td-tka {
        color: #5eead4;
        background: rgba(19, 78, 74, 0.22);
    }
    .dark .el-rank-badge {
        background: #1f2937;
        color: #e2e8f0;
    }
</style>

<div class="el-wrap">
    {{-- Ringkasan Statistik --}}
    <div class="el-stats">
        <div class="el-stat-card accent-slate">
            <div class="el-stat-label">Total Kelas Tersinkron</div>
            <div class="el-stat-value">{{ $totalClasses }}</div>
        </div>
        <div class="el-stat-card accent-blue">
            <div class="el-stat-label">Total Siswa Dirangking</div>
            <div class="el-stat-value is-blue">{{ number_format($totalStudents, 0, ',', '.') }}</div>
        </div>
        <div class="el-stat-card accent-amber">
            <div class="el-stat-label">Kelompok Jumlah Nilai Sama</div>
            <div class="el-stat-value is-amber">{{ $totalTies }}</div>
        </div>
        <div class="el-stat-card accent-emerald">
            <div class="el-stat-label">Sinkronisasi Terakhir</div>
            <div class="el-stat-value is-sync">
                {{ $lastSync ? \Illuminate\Support\Carbon::parse($lastSync)->locale('id')->isoFormat('D MMM Y HH:mm') . ' WITA' : 'Belum ditarik' }}
            </div>
        </div>
    </div>

    @if($legers->isEmpty() && empty($semesterOptions))
        <div class="el-empty-card">
            <div class="el-empty-title">Belum Ada Data Leger e-Rapor yang Ditarik</div>
            <p class="el-empty-desc">
                Klik tombol <strong>Tarik Data dari e-Rapor</strong> di kanan atas untuk menarik data nilai akhir seluruh kelas dari server e-Rapor dan menghitung perangkingan otomatis.
            </p>
        </div>
    @else
        {{-- Filter Kontrol --}}
        <div class="el-filter-card">
            <div>
                <label class="el-field-label" for="el-semester">Semester</label>
                <select id="el-semester" wire:model.live="selectedSemesterId" class="el-select">
                    @foreach($semesterOptions as $sid => $slabel)
                        <option value="{{ $sid }}">{{ $slabel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="el-field-label" for="el-grade">Tingkat</label>
                <select id="el-grade" wire:model.live="selectedGrade" class="el-select">
                    <option value="">Semua Tingkat (X, XI, XII)</option>
                    <option value="10">Tingkat 10 (X)</option>
                    <option value="11">Tingkat 11 (XI)</option>
                    <option value="12">Tingkat 12 (XII)</option>
                </select>
            </div>
            <div>
                <label class="el-field-label" for="el-class">Pilih Kelas ({{ $legers->count() }})</label>
                <select id="el-class" wire:model.live="selectedLegerId" class="el-select">
                    @foreach($legers as $item)
                        <option value="{{ $item->id }}">
                            {{ $item->class_name }} ({{ $item->total_students }} siswa{{ $item->tied_groups_count > 0 ? ' • ' . $item->tied_groups_count . ' sama' : '' }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="el-field-label" for="el-search">Cari Siswa</label>
                <input id="el-search" type="text" wire:model.live.debounce.250ms="search" placeholder="Nama atau NISN..." class="el-input">
            </div>
        </div>

        @if($activeLeger)
            @php
                $rawRankings = is_array($activeLeger->rankings_json) ? $activeLeger->rankings_json : [];
                $subjects = is_array($activeLeger->subjects_json) ? $activeLeger->subjects_json : [];
                $rankMode = in_array($this->rankMode, ['all', 'top3_label', 'top3_only'], true) ? $this->rankMode : 'all';
                $needle = mb_strtolower(trim($this->search));
                $filteredRankings = collect($rawRankings)->filter(function ($r) use ($needle, $rankMode) {
                    if ($rankMode === 'top3_only' && (int) ($r['rank'] ?? 99) > 3) {
                        return false;
                    }
                    if ($needle === '') return true;
                    $name = mb_strtolower((string) ($r['name'] ?? ''));
                    $nisn = mb_strtolower((string) ($r['nisn'] ?? ''));
                    $nis  = mb_strtolower((string) ($r['nis'] ?? ''));
                    return str_contains($name, $needle) || str_contains($nisn, $needle) || str_contains($nis, $needle);
                })->values();
                $tiedRows = collect($rawRankings)->filter(fn ($r) => ! empty($r['is_tied']))->values();
                $waliName = $activeLeger->homeroom_teacher_name
                    ?: (($activeLeger->teacher && $activeLeger->teacher->role === 'guru') ? $activeLeger->teacher->name : null)
                    ?: ($activeLeger->schoolClass?->homeroomTeacher?->name ?: ($activeLeger->teacher?->name ?: '—'));
                $colSpan = 12 + ($showSubjectColumns ? count($subjects) : 0);
            @endphp

            <div class="el-card">
                {{-- Header Kelas Aktif --}}
                <div class="el-card-header">
                    <div>
                        <h3 class="el-card-title">Peringkat Leger Kelas {{ $activeLeger->class_name }}</h3>
                        <p class="el-card-sub">
                            {{ $activeLeger->title }} &middot; Wali Kelas: <strong>{{ $waliName }}</strong> &middot; {{ $activeLeger->total_students }} siswa &middot; {{ count($subjects) }} mapel
                        </p>
                    </div>
                    <div class="el-actions">
                        <select wire:model.live="rankMode" class="el-select-compact" title="Mode tampilan & cetak peringkat">
                            <option value="all">Ranking Semua Siswa (1 s.d. Terakhir)</option>
                            <option value="top3_label">Semua Siswa, Ranking 1–3 Saja</option>
                            <option value="top3_only">Hanya Peringkat 1, 2, 3 Saja</option>
                        </select>
                        <label class="el-toggle-pill">
                            <input type="checkbox" wire:model.live="showSubjectColumns">
                            <span>Tampilkan Nilai Per Mapel</span>
                        </label>
                        <label class="el-date-pill" title="Atur tanggal cetak pada tanda tangan PDF">
                            <span>Tgl Cetak:</span>
                            <input type="date" wire:model.live="printDate" class="el-date-input">
                        </label>
                        <a href="{{ route('admin.erapor-leger.pdf', ['leger' => $activeLeger, 'rank_mode' => $rankMode, 'print_date' => $this->printDate]) }}" target="_blank" class="el-btn el-btn-pdf">
                            Cetak PDF (KOP Resmi)
                        </a>
                        <a href="{{ route('admin.erapor-leger.csv', ['leger' => $activeLeger, 'rank_mode' => $rankMode]) }}" class="el-btn el-btn-csv">
                            Export Excel (.csv)
                        </a>
                    </div>
                </div>

                {{-- Panduan & Rekomendasi Tie-Breaker (Collapsible) --}}
                @if($tiedRows->isNotEmpty())
                    <details class="el-tie-box">
                        <summary class="el-tie-summary">
                            <span>Terdapat {{ $activeLeger->tied_groups_count }} Kelompok Siswa dengan Jumlah Nilai Sama ({{ $tiedRows->count() }} siswa)</span>
                            <span class="el-tie-summary-hint">Klik untuk lihat detail Tie-Breaker</span>
                        </summary>
                        <div class="el-tie-body">
                            <p class="el-tie-rule">
                                <strong>Penentu urutan otomatis (Tie-Breaker):</strong> (1) Nilai Mapel Wajib TKA (Matematika, B. Indonesia, B. Inggris), (2) Predikat Ekstrakurikuler (SB/B), (3) Alpa &amp; ketidakhadiran (S/I/A) tersedikit, (4) Nilai mapel terendah paling tinggi.
                            </p>
                            <ul class="el-tie-list">
                                @foreach($tiedRows as $tr)
                                    <li><strong>Rank {{ $tr['rank'] }} — {{ mb_strtoupper((string) ($tr['name'] ?? '-'), 'UTF-8') }}:</strong> {{ $tr['tie_recommendation'] }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </details>
                @endif

                {{-- Tabel Perangkingan --}}
                <div class="el-table-wrap">
                    <table class="el-table">
                        <thead>
                            <tr>
                                <th>Ranking</th>
                                <th class="is-left">Nama Siswa</th>
                                <th>L/P</th>
                                <th>NISN</th>
                                <th>Jml Mapel</th>
                                <th class="is-total">Jumlah Nilai</th>
                                <th title="Jumlah nilai 3 mapel wajib TKA: Matematika Umum, Bahasa Indonesia, Bahasa Inggris">Wajib TKA</th>
                                <th>Rata-rata</th>
                                <th>Min / Max</th>
                                <th>S / I / A</th>
                                <th>Ekstra</th>
                                <th class="is-left">Status / Rekomendasi</th>
                                @if($showSubjectColumns)
                                    @foreach($subjects as $subj)
                                        <th title="{{ $subj['name'] }}">{{ $subj['code'] }}</th>
                                    @endforeach
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($filteredRankings as $row)
                                @php
                                    $rank = (int) ($row['rank'] ?? 99);
                                    $isTop3 = $rank <= 3;
                                    $rankClass = $rank === 1 ? 'rank-1' : ($rank === 2 ? 'rank-2' : ($rank === 3 ? 'rank-3' : ''));
                                    $gender = (string) ($row['gender'] ?? '');
                                    $genderClass = $gender === 'L' ? 'is-l' : ($gender === 'P' ? 'is-p' : 'is-none');
                                    $totalFmt = fmod((float) ($row['total_score'] ?? 0), 1.0) === 0.0
                                        ? number_format((float) $row['total_score'], 0, ',', '.')
                                        : number_format((float) $row['total_score'], 2, ',', '.');
                                    $tkaTotalRaw = $row['tka_total'] ?? null;
                                    $tkaFmt = $tkaTotalRaw !== null && ($row['tka_count'] ?? 0) > 0
                                        ? (fmod((float) $tkaTotalRaw, 1.0) === 0.0
                                            ? number_format((float) $tkaTotalRaw, 0, ',', '.')
                                            : number_format((float) $tkaTotalRaw, 2, ',', '.'))
                                        : '—';
                                    $tkaTooltip = "MTK: " . ($row['tka_mtk'] ?? '-') . " | B.Ind: " . ($row['tka_bin'] ?? '-') . " | B.Ing: " . ($row['tka_bing'] ?? '-');
                                @endphp
                                <tr class="{{ $isTop3 ? 'is-top3' : '' }}">
                                    <td class="el-td-center">
                                        @if($rankMode === 'top3_label' && ! $isTop3)
                                            <span style="color: #94a3b8;">—</span>
                                        @else
                                            <span class="el-rank-badge {{ $rankClass }}">#{{ $rank }}</span>
                                        @endif
                                    </td>
                                    <td class="el-td-name">{{ mb_strtoupper((string) ($row['name'] ?? '-'), 'UTF-8') }}</td>
                                    <td class="el-td-center">
                                        <span class="el-gender-pill {{ $genderClass }}">{{ $gender !== '' ? $gender : '-' }}</span>
                                    </td>
                                    <td class="el-td-mono">{{ $row['nisn'] ?: ($row['nis'] ?: '-') }}</td>
                                    <td class="el-td-center">{{ $row['subject_count'] }}</td>
                                    <td class="el-td-total">{{ $totalFmt }}</td>
                                    <td class="el-td-tka" title="{{ $tkaTooltip }}">{{ $tkaFmt }}</td>
                                    <td class="el-td-avg">{{ number_format((float) $row['average'], 2, ',', '.') }}</td>
                                    <td class="el-td-center el-td-nowrap">{{ $row['min_score'] }} / {{ $row['max_score'] }}</td>
                                    <td class="el-td-center el-td-nowrap">{{ $row['sakit'] ?? 0 }}/{{ $row['izin'] ?? 0 }}/{{ $row['alpa'] ?? 0 }}</td>
                                    <td class="el-td-center el-td-nowrap">SB:{{ $row['extra_sb'] ?? 0 }} B:{{ $row['extra_b'] ?? 0 }}</td>
                                    <td class="el-td-status">
                                        @if(! empty($row['is_tied']))
                                            <span class="el-badge el-badge-tie">Nilai Sama</span>
                                            @if($rankMode === 'all')
                                                <span class="el-badge {{ $isTop3 ? 'el-badge-top3' : 'el-badge-rank' }}">Peringkat {{ $rank }}</span>
                                            @elseif($isTop3)
                                                <span class="el-badge el-badge-top3">Peringkat {{ $rank }}</span>
                                            @endif
                                            <div class="el-tie-note">{{ $row['tie_recommendation'] }}</div>
                                        @elseif($isTop3)
                                            <span class="el-badge el-badge-top3">Peringkat {{ $rank }}</span>
                                        @elseif($rankMode === 'all')
                                            <span class="el-badge el-badge-rank">Peringkat {{ $rank }}</span>
                                        @else
                                            <span style="color: #94a3b8;">—</span>
                                        @endif
                                    </td>
                                    @if($showSubjectColumns)
                                        @php $scores = is_array($row['scores'] ?? null) ? $row['scores'] : []; @endphp
                                        @foreach($subjects as $subj)
                                            <td class="el-td-center">{{ $scores[$subj['code']] ?? '—' }}</td>
                                        @endforeach
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $colSpan }}" class="el-td-empty">
                                        Tidak ada data siswa yang cocok dengan pencarian.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif
</div>
</x-filament-panels::page>
