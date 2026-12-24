<x-filament-panels::page>
    <style>
        .s1k-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        @media (min-width: 640px) {
            .s1k-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (min-width: 1024px) {
            .s1k-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }
        .s1k-card {
            border-radius: 0.75rem;
            border: 1px solid #e2e8f0;
            border-top: 3px solid #64748b;
            background: #ffffff;
            padding: 1.25rem;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);
            min-width: 0;
        }
        .s1k-card--emerald {
            border-color: #a7f3d0;
            border-top-color: #059669;
            background: #ecfdf5;
        }
        .s1k-card--amber {
            border-color: #fde68a;
            border-top-color: #d97706;
            background: #fffbeb;
        }
        .s1k-card--sky {
            border-color: #bae6fd;
            border-top-color: #0284c7;
            background: #f0f9ff;
        }
        .s1k-label {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
        }
        .s1k-card--emerald .s1k-label { color: #047857; }
        .s1k-card--amber .s1k-label { color: #b45309; }
        .s1k-card--sky .s1k-label { color: #0369a1; }

        .s1k-value {
            margin-top: 0.5rem;
            font-size: 1.5rem;
            line-height: 1.25;
            font-weight: 800;
            color: #0f172a;
        }
        .s1k-card--emerald .s1k-value { color: #065f46; }
        .s1k-card--amber .s1k-value { color: #92400e; }
        .s1k-card--sky .s1k-value { color: #075985; }

        .s1k-sub {
            margin-top: 0.35rem;
            font-size: 0.75rem;
            line-height: 1.4;
            color: #64748b;
        }
        .s1k-card--amber .s1k-sub { color: #b45309; }
        .s1k-card--sky .s1k-sub { color: #0369a1; }

        .s1k-progress {
            margin-top: 0.625rem;
            height: 0.5rem;
            width: 100%;
            border-radius: 9999px;
            background: #a7f3d0;
            overflow: hidden;
        }
        .s1k-progress-bar {
            height: 100%;
            border-radius: 9999px;
            background: #059669;
            transition: width 0.3s ease;
        }

        /* Fallback dark mode */
        .dark .s1k-card {
            background: #0f172a;
            border-color: #334155;
            border-top-color: #94a3b8;
        }
        .dark .s1k-label { color: #94a3b8; }
        .dark .s1k-value { color: #f8fafc; }
        .dark .s1k-sub { color: #94a3b8; }
        .dark .s1k-card--emerald {
            background: rgba(6, 78, 59, 0.35);
            border-color: #065f46;
            border-top-color: #10b981;
        }
        .dark .s1k-card--emerald .s1k-label { color: #6ee7b7; }
        .dark .s1k-card--emerald .s1k-value { color: #d1fae5; }
        .dark .s1k-progress { background: #064e3b; }
        .dark .s1k-card--amber {
            background: rgba(120, 53, 15, 0.3);
            border-color: #92400e;
            border-top-color: #f59e0b;
        }
        .dark .s1k-card--amber .s1k-label,
        .dark .s1k-card--amber .s1k-sub { color: #fcd34d; }
        .dark .s1k-card--amber .s1k-value { color: #fef3c7; }
        .dark .s1k-card--sky {
            background: rgba(12, 74, 110, 0.35);
            border-color: #075985;
            border-top-color: #38bdf8;
        }
        .dark .s1k-card--sky .s1k-label,
        .dark .s1k-card--sky .s1k-sub { color: #7dd3fc; }
        .dark .s1k-card--sky .s1k-value { color: #e0f2fe; }
    </style>

    @php
        $summary = $this->getSummary();
    @endphp

    <div class="s1k-grid">
        <div class="s1k-card">
            <div class="s1k-label">Total Siswa Aktif</div>
            <div class="s1k-value">{{ number_format($summary['total_students']) }} Siswa</div>
            <div class="s1k-sub">Sasaran program 1 Siswa 1 Kompetisi</div>
        </div>

        <div class="s1k-card s1k-card--emerald">
            <div class="s1k-label">Sudah Ikut Kompetisi</div>
            <div class="s1k-value">{{ number_format($summary['achieved_count']) }} Siswa ({{ $summary['percentage'] }}%)</div>
            <div class="s1k-progress">
                <div class="s1k-progress-bar" style="width: {{ min(100, $summary['percentage']) }}%"></div>
            </div>
        </div>

        <div class="s1k-card s1k-card--amber">
            <div class="s1k-label">Belum Ikut Kompetisi</div>
            <div class="s1k-value">{{ number_format($summary['not_achieved_count']) }} Siswa</div>
            <div class="s1k-sub">Gunakan filter &ldquo;Belum Mengikuti&rdquo; untuk kirim pengingat</div>
        </div>

        <div class="s1k-card s1k-card--sky">
            <div class="s1k-label">Total Laporan Masuk</div>
            <div class="s1k-value">{{ number_format($summary['juara_count'] + $summary['partisipasi_count']) }} Laporan</div>
            <div class="s1k-sub">
                🏆 {{ number_format($summary['juara_count']) }} Juara &bull; 🎯 {{ number_format($summary['partisipasi_count']) }} Partisipasi
            </div>
        </div>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
