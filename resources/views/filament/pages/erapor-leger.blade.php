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

<div class="space-y-5">
    {{-- Ringkasan Statistik --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="rounded-xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 p-4">
            <div class="text-xs font-medium text-gray-500">Total Kelas Tersinkron</div>
            <div class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ $totalClasses }}</div>
        </div>
        <div class="rounded-xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 p-4">
            <div class="text-xs font-medium text-gray-500">Total Siswa Dirangking</div>
            <div class="text-2xl font-bold text-primary-600 mt-1">{{ number_format($totalStudents, 0, ',', '.') }}</div>
        </div>
        <div class="rounded-xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 p-4">
            <div class="text-xs font-medium text-gray-500">Kelompok Jumlah Nilai Sama</div>
            <div class="text-2xl font-bold text-amber-600 mt-1">{{ $totalTies }}</div>
        </div>
        <div class="rounded-xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 p-4">
            <div class="text-xs font-medium text-gray-500">Sinkronisasi Terakhir</div>
            <div class="text-sm font-bold text-gray-800 dark:text-gray-200 mt-2">
                {{ $lastSync ? \Illuminate\Support\Carbon::parse($lastSync)->locale('id')->isoFormat('D MMM Y HH:mm') . ' WITA' : 'Belum ditarik' }}
            </div>
        </div>
    </div>

    @if($legers->isEmpty() && empty($semesterOptions))
        <div class="rounded-2xl bg-white dark:bg-gray-900 border border-dashed border-gray-300 dark:border-gray-700 p-10 text-center space-y-3">
            <div class="text-base font-bold text-gray-800 dark:text-white">Belum Ada Data Leger e-Rapor yang Ditarik</div>
            <p class="text-sm text-gray-500 max-w-xl mx-auto">
                Klik tombol <strong>Tarik Data dari e-Rapor</strong> di kanan atas untuk menarik data nilai akhir seluruh kelas dari server e-Rapor dan menghitung perangkingan otomatis.
            </p>
        </div>
    @else
        {{-- Filter Kontrol --}}
        <div class="rounded-2xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Semester</label>
                <select wire:model.live="selectedSemesterId" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm">
                    @foreach($semesterOptions as $sid => $slabel)
                        <option value="{{ $sid }}">{{ $slabel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Tingkat</label>
                <select wire:model.live="selectedGrade" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm">
                    <option value="">Semua Tingkat (X, XI, XII)</option>
                    <option value="10">Tingkat 10 (X)</option>
                    <option value="11">Tingkat 11 (XI)</option>
                    <option value="12">Tingkat 12 (XII)</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Pilih Kelas ({{ $legers->count() }})</label>
                <select wire:model.live="selectedLegerId" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm">
                    @foreach($legers as $item)
                        <option value="{{ $item->id }}">
                            {{ $item->class_name }} ({{ $item->total_students }} siswa{{ $item->tied_groups_count > 0 ? ' • ' . $item->tied_groups_count . ' sama' : '' }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Cari Siswa</label>
                <input type="text" wire:model.live.debounce.250ms="search" placeholder="Nama atau NISN..."
                    class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm">
            </div>
        </div>

        @if($activeLeger)
            @php
                $rawRankings = is_array($activeLeger->rankings_json) ? $activeLeger->rankings_json : [];
                $subjects = is_array($activeLeger->subjects_json) ? $activeLeger->subjects_json : [];
                $needle = mb_strtolower(trim($this->search));
                $filteredRankings = collect($rawRankings)->filter(function ($r) use ($needle) {
                    if ($needle === '') return true;
                    $name = mb_strtolower((string) ($r['name'] ?? ''));
                    $nisn = mb_strtolower((string) ($r['nisn'] ?? ''));
                    $nis  = mb_strtolower((string) ($r['nis'] ?? ''));
                    return str_contains($name, $needle) || str_contains($nisn, $needle) || str_contains($nis, $needle);
                })->values();
                $tiedRows = collect($rawRankings)->filter(fn ($r) => ! empty($r['is_tied']))->values();
                $waliName = $activeLeger->schoolClass?->homeroomTeacher?->name ?: ($activeLeger->homeroom_teacher_name ?: ($activeLeger->teacher?->name ?: '—'));
            @endphp

            <div class="rounded-2xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 overflow-hidden">
                {{-- Header Kelas Aktif --}}
                <div class="p-4 sm:p-5 border-b border-gray-200 dark:border-gray-800 flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white">
                            Peringkat Leger Kelas {{ $activeLeger->class_name }}
                        </h3>
                        <p class="text-xs text-gray-500 mt-0.5">
                            {{ $activeLeger->title }} &middot; Wali Kelas: <strong>{{ $waliName }}</strong> &middot; {{ $activeLeger->total_students }} siswa &middot; {{ count($subjects) }} mapel
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-700 dark:text-gray-300 px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-700 cursor-pointer">
                            <input type="checkbox" wire:model.live="showSubjectColumns" class="rounded border-gray-300">
                            <span>Tampilkan Nilai Per Mapel</span>
                        </label>
                        <a href="{{ route('admin.erapor-leger.pdf', $activeLeger) }}" target="_blank"
                           class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-3.5 py-2 transition">
                            Cetak PDF (KOP Resmi)
                        </a>
                        <a href="{{ route('admin.erapor-leger.csv', $activeLeger) }}"
                           class="inline-flex items-center gap-1.5 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold px-3.5 py-2 transition">
                            Export Excel (.csv)
                        </a>
                    </div>
                </div>

                {{-- Panduan & Rekomendasi Tie-Breaker --}}
                @if($tiedRows->isNotEmpty())
                    <div class="m-4 mb-2 rounded-xl border border-amber-300 bg-amber-50 dark:bg-amber-950/30 p-4 space-y-2">
                        <div class="text-xs font-bold text-amber-900 dark:text-amber-200">
                            Terdapat {{ $activeLeger->tied_groups_count }} Kelompok Siswa dengan Jumlah Nilai Sama
                        </div>
                        <p class="text-[11px] text-amber-800 dark:text-amber-300">
                            Penentu urutan otomatis (Tie-Breaker): (1) Rata-rata tertinggi, (2) Alpa &amp; total ketidakhadiran tersedikit, (3) Nilai mapel terendah paling tinggi, (4) Predikat ekstrakurikuler (SB/B).
                        </p>
                        <ul class="space-y-1 text-xs text-amber-950 dark:text-amber-100 list-disc pl-4">
                            @foreach($tiedRows as $tr)
                                <li><strong>Rank {{ $tr['rank'] }} — {{ $tr['name'] }}:</strong> {{ $tr['tie_recommendation'] }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Tabel Perangkingan --}}
                <div class="overflow-x-auto p-4">
                    <table class="min-w-full text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-800 text-white">
                                <th class="px-3 py-2.5 text-center border border-slate-700">Ranking</th>
                                <th class="px-3 py-2.5 text-left border border-slate-700">Nama Siswa</th>
                                <th class="px-3 py-2.5 text-center border border-slate-700">L/P</th>
                                <th class="px-3 py-2.5 text-center border border-slate-700">NISN</th>
                                <th class="px-3 py-2.5 text-center border border-slate-700">Jml Mapel</th>
                                <th class="px-3 py-2.5 text-center border border-slate-700 bg-slate-900">Jumlah Nilai</th>
                                <th class="px-3 py-2.5 text-center border border-slate-700">Rata-rata</th>
                                <th class="px-3 py-2.5 text-center border border-slate-700">Min / Max</th>
                                <th class="px-3 py-2.5 text-center border border-slate-700">S / I / A</th>
                                <th class="px-3 py-2.5 text-center border border-slate-700">Ekstra</th>
                                <th class="px-3 py-2.5 text-left border border-slate-700">Status / Rekomendasi</th>
                                @if($showSubjectColumns)
                                    @foreach($subjects as $subj)
                                        <th class="px-2 py-2.5 text-center border border-slate-700 whitespace-nowrap" title="{{ $subj['name'] }}">
                                            {{ $subj['code'] }}
                                        </th>
                                    @endforeach
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                            @forelse($filteredRankings as $row)
                                @php
                                    $isTop3 = ($row['rank'] ?? 99) <= 3;
                                    $totalFmt = fmod((float) ($row['total_score'] ?? 0), 1.0) === 0.0
                                        ? number_format((float) $row['total_score'], 0, ',', '.')
                                        : number_format((float) $row['total_score'], 2, ',', '.');
                                @endphp
                                <tr class="{{ $isTop3 ? 'bg-amber-50/70 dark:bg-amber-950/20' : 'hover:bg-gray-50 dark:hover:bg-gray-800/50' }}">
                                    <td class="px-3 py-2 text-center font-extrabold {{ $isTop3 ? 'text-amber-700 dark:text-amber-400' : 'text-gray-800 dark:text-gray-200' }}">
                                        #{{ $row['rank'] }}
                                    </td>
                                    <td class="px-3 py-2 font-semibold text-gray-900 dark:text-white whitespace-nowrap">
                                        {{ $row['name'] }}
                                    </td>
                                    <td class="px-3 py-2 text-center font-bold {{ ($row['gender'] ?? '') === 'P' ? 'text-pink-600' : (($row['gender'] ?? '') === 'L' ? 'text-sky-600' : 'text-gray-400') }}">
                                        {{ ($row['gender'] ?? '') !== '' ? $row['gender'] : '-' }}
                                    </td>
                                    <td class="px-3 py-2 text-center text-gray-500 font-mono">
                                        {{ $row['nisn'] ?: ($row['nis'] ?: '-') }}
                                    </td>
                                    <td class="px-3 py-2 text-center">{{ $row['subject_count'] }}</td>
                                    <td class="px-3 py-2 text-center font-extrabold text-indigo-700 dark:text-indigo-400">
                                        {{ $totalFmt }}
                                    </td>
                                    <td class="px-3 py-2 text-center font-semibold">
                                        {{ number_format((float) $row['average'], 2, ',', '.') }}
                                    </td>
                                    <td class="px-3 py-2 text-center text-gray-500">
                                        {{ $row['min_score'] }} / {{ $row['max_score'] }}
                                    </td>
                                    <td class="px-3 py-2 text-center text-gray-500">
                                        {{ $row['sakit'] ?? 0 }}/{{ $row['izin'] ?? 0 }}/{{ $row['alpa'] ?? 0 }}
                                    </td>
                                    <td class="px-3 py-2 text-center text-gray-500 whitespace-nowrap">
                                        SB:{{ $row['extra_sb'] ?? 0 }} B:{{ $row['extra_b'] ?? 0 }}
                                    </td>
                                    <td class="px-3 py-2 min-w-[210px]">
                                        @if(! empty($row['is_tied']))
                                            <span class="inline-block rounded-full bg-amber-100 text-amber-800 border border-amber-300 px-2 py-0.5 text-[10px] font-bold">
                                                Nilai Sama
                                            </span>
                                            <div class="text-[11px] text-amber-900 dark:text-amber-300 mt-0.5">
                                                {{ $row['tie_recommendation'] }}
                                            </div>
                                        @elseif($isTop3)
                                            <span class="inline-block rounded-full bg-emerald-100 text-emerald-800 px-2 py-0.5 text-[10px] font-bold">
                                                Peringkat {{ $row['rank'] }}
                                            </span>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                    @if($showSubjectColumns)
                                        @php $scores = is_array($row['scores'] ?? null) ? $row['scores'] : []; @endphp
                                        @foreach($subjects as $subj)
                                            <td class="px-2 py-2 text-center text-gray-700 dark:text-gray-300 border-l border-gray-100 dark:border-gray-800">
                                                {{ $scores[$subj['code']] ?? '—' }}
                                            </td>
                                        @endforeach
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="11" class="px-4 py-6 text-center text-gray-500">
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
