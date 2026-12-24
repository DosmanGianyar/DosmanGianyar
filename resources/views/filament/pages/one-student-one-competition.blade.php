<x-filament-panels::page>
    @php
        $summary = $this->getSummary();
    @endphp

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                Total Siswa Aktif
            </div>
            <div class="mt-2 text-2xl font-extrabold text-gray-900 dark:text-white">
                {{ number_format($summary['total_students']) }} Siswa
            </div>
            <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                Sasaran program 1 Siswa 1 Kompetisi
            </div>
        </div>

        <div class="rounded-xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 p-5 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wide text-emerald-700 dark:text-emerald-300">
                Sudah Ikut Kompetisi
            </div>
            <div class="mt-2 text-2xl font-extrabold text-emerald-800 dark:text-emerald-200">
                {{ number_format($summary['achieved_count']) }} Siswa ({{ $summary['percentage'] }}%)
            </div>
            <div class="mt-2 h-2 w-full rounded-full bg-emerald-200 dark:bg-emerald-900 overflow-hidden">
                <div class="h-full rounded-full bg-emerald-600" style="width: {{ min(100, $summary['percentage']) }}%"></div>
            </div>
        </div>

        <div class="rounded-xl border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 p-5 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-300">
                Belum Ikut Kompetisi
            </div>
            <div class="mt-2 text-2xl font-extrabold text-amber-800 dark:text-amber-200">
                {{ number_format($summary['not_achieved_count']) }} Siswa
            </div>
            <div class="mt-1 text-xs text-amber-700 dark:text-amber-400">
                Gunakan filter "Belum Mengikuti" untuk kirim pengingat
            </div>
        </div>

        <div class="rounded-xl border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/40 p-5 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wide text-sky-700 dark:text-sky-300">
                Total Laporan Masuk
            </div>
            <div class="mt-2 text-2xl font-extrabold text-sky-800 dark:text-sky-200">
                {{ number_format($summary['juara_count'] + $summary['partisipasi_count']) }} Laporan
            </div>
            <div class="mt-1 text-xs text-sky-700 dark:text-sky-400">
                🏆 {{ number_format($summary['juara_count']) }} Juara &bull; 🎯 {{ number_format($summary['partisipasi_count']) }} Partisipasi
            </div>
        </div>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
