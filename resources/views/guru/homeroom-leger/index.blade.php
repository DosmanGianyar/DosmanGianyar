@extends('layouts.guru')

@section('title', 'Laporan Wali Kelas — Leger & Perangkingan Otomatis')
@section('page-title', 'Laporan Wali Kelas (Leger & Ranking)')
@section('page-subtitle', 'Upload leger nilai Excel dari e-Rapor untuk perangkingan otomatis, rekomendasi nilai sama, & ekspor PDF ber-Kop Sekolah')

@section('content')
<div class="space-y-6">
    @if(session('success'))
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800 font-medium">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-800 space-y-1">
            @foreach($errors->all() as $err)
                <div>{{ $err }}</div>
            @endforeach
        </div>
    @endif

    {{-- Form Upload Leger e-Rapor --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5">
        <h2 class="text-base font-bold text-slate-900">Upload Leger Nilai e-Rapor (.xlsx / .xls)</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            Sistem otomatis membaca seluruh kolom mata pelajaran, menjumlahkan total nilai tiap siswa, merangking dari total nilai terbesar, memberikan rekomendasi tie-breaker jika ada nilai sama, dan menyiapkan PDF resmi dengan Kop Sekolah &amp; TTD Wali Kelas.
        </p>

        <form action="{{ route('guru.homeroom-leger.upload') }}" method="POST" enctype="multipart/form-data" class="mt-4 grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            @csrf
            <div class="md:col-span-5">
                <label class="block text-xs font-semibold text-slate-700 mb-1">File Leger Excel e-Rapor *</label>
                <input type="file" name="leger_file" accept=".xlsx,.xls" required
                    class="block w-full text-xs text-slate-700 border border-slate-300 rounded-xl p-2 bg-slate-50 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-600 file:text-white hover:file:bg-indigo-700">
            </div>

            <div class="md:col-span-4">
                <label class="block text-xs font-semibold text-slate-700 mb-1">Kelas Perwalian (Opsional — otomatis terbaca dari Excel)</label>
                <select name="school_class_id" class="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 bg-white">
                    <option value="">— Deteksi otomatis dari file Excel —</option>
                    @foreach($homeroomClasses as $cls)
                        <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-3">
                <button type="submit" class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-4 py-2.5 transition">
                    <span>Olahan &amp; Rangking Otomatis</span>
                </button>
            </div>
        </form>
    </div>

    {{-- Riwayat Leger --}}
    @if($legers->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-semibold text-slate-500">Arsip Leger:</span>
            @foreach($legers as $item)
                <a href="{{ route('guru.homeroom-leger.index', ['leger_id' => $item->id]) }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold border transition {{ $activeLeger && $activeLeger->id === $item->id ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-200 hover:border-indigo-400' }}">
                    <span>{{ $item->class_name }}</span>
                    @if($item->academic_year || $item->semester)
                        <span class="opacity-75">({{ trim(($item->academic_year ?? '') . ' ' . ($item->semester ?? '')) }})</span>
                    @endif
                    @if($item->source_type === 'erapor')
                        <span class="rounded bg-emerald-100 text-emerald-800 px-1.5 py-0.5 text-[10px] font-bold">e-Rapor</span>
                    @endif
                </a>
            @endforeach
        </div>
    @endif

    {{-- Hasil Perangkingan --}}
    @if($activeLeger)
        @php
            $rankings = is_array($activeLeger->rankings_json) ? $activeLeger->rankings_json : [];
            $tiedRows = collect($rankings)->filter(fn ($r) => !empty($r['is_tied']))->values();
        @endphp

        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="text-base font-bold text-slate-900">
                        Hasil Perangkingan — Kelas {{ $activeLeger->class_name }}
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        {{ $activeLeger->title }} &middot; {{ $activeLeger->total_students }} siswa
                        @if($activeLeger->tied_groups_count > 0)
                            &middot; <span class="text-amber-700 font-semibold">{{ $activeLeger->tied_groups_count }} kelompok nilai sama</span>
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <form action="{{ route('guru.homeroom-leger.pdf', $activeLeger) }}" method="GET" target="_blank" class="flex flex-wrap items-center gap-2">
                        <select name="rank_mode" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700">
                            <option value="all">Ranking Semua Siswa (1 s.d. Terakhir)</option>
                            <option value="top3_label">Semua Siswa, Ranking 1–3 Saja</option>
                            <option value="top3_only">Hanya Peringkat 1, 2, 3 Saja</option>
                        </select>
                        <label class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700" title="Atur tanggal cetak pada dokumen PDF">
                            <span class="text-slate-500">Tgl Cetak:</span>
                            <input type="date" name="print_date" value="{{ now()->format('Y-m-d') }}" class="border-0 bg-transparent p-0 text-xs font-semibold text-slate-800 focus:ring-0">
                        </label>
                        <button type="submit"
                           class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-4 py-2 transition">
                            <span>Download PDF (Kop &amp; TTD)</span>
                        </button>
                    </form>
                    @if($activeLeger->source_type !== 'erapor')
                    <form action="{{ route('guru.homeroom-leger.destroy', $activeLeger) }}" method="POST"
                        data-confirm="Hapus arsip leger ini?"
                        data-confirm-title="Hapus Arsip Leger"
                        data-confirm-button="Ya, Hapus">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex items-center gap-1 rounded-xl border border-red-200 bg-red-50 hover:bg-red-100 text-red-700 text-xs font-semibold px-3 py-2 transition">
                            Hapus
                        </button>
                    </form>
                    @endif
                </div>
            </div>

            {{-- Rekomendasi Nilai Sama --}}
            @if($tiedRows->isNotEmpty())
                <div class="m-5 mb-2 rounded-xl border border-amber-300 bg-amber-50 p-4 space-y-2">
                    <div class="text-xs font-bold text-amber-900">
                        Rekomendasi Perangkingan untuk Total Nilai Sama ({{ $activeLeger->tied_groups_count }} kelompok)
                    </div>
                    <p class="text-[11px] text-amber-800">
                        Kriteria tie-breaker otomatis: (1) Nilai Mapel Wajib TKA (Matematika, B. Indonesia, B. Inggris), (2) Predikat Ekstrakurikuler (SB/B), (3) Alpa &amp; ketidakhadiran (S/I/A) tersedikit, (4) Nilai mapel terendah paling tinggi.
                    </p>
                    <ul class="space-y-1 text-xs text-amber-950 list-disc pl-4">
                        @foreach($tiedRows as $tr)
                            <li><strong>Rank {{ $tr['rank'] }} — {{ mb_strtoupper((string) ($tr['name'] ?? '-'), 'UTF-8') }}:</strong> {{ $tr['tie_recommendation'] }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Tabel Peringkat --}}
            <div class="overflow-x-auto p-5 pt-3">
                <table class="min-w-full text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-800 text-white">
                            <th class="px-3 py-2 text-center border border-slate-700">Ranking</th>
                            <th class="px-3 py-2 text-left border border-slate-700">Nama Siswa</th>
                            <th class="px-3 py-2 text-center border border-slate-700">L/P</th>
                            <th class="px-3 py-2 text-center border border-slate-700">NISN / NIS</th>
                            <th class="px-3 py-2 text-center border border-slate-700">Jml Mapel</th>
                            <th class="px-3 py-2 text-center border border-slate-700">Jumlah Nilai</th>
                            <th class="px-3 py-2 text-center border border-slate-700">Rata-rata</th>
                            <th class="px-3 py-2 text-center border border-slate-700">Min / Max</th>
                            <th class="px-3 py-2 text-center border border-slate-700">S / I / A</th>
                            <th class="px-3 py-2 text-center border border-slate-700">Ekstra</th>
                            <th class="px-3 py-2 text-left border border-slate-700">Status / Rekomendasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @foreach($rankings as $row)
                            @php $isTop3 = ($row['rank'] ?? 99) <= 3; @endphp
                            <tr class="{{ $isTop3 ? 'bg-amber-50/70' : 'hover:bg-slate-50' }}">
                                <td class="px-3 py-2 text-center font-extrabold {{ $isTop3 ? 'text-amber-700' : 'text-slate-800' }}">
                                    #{{ $row['rank'] }}
                                </td>
                                <td class="px-3 py-2 font-semibold text-slate-900">{{ mb_strtoupper((string) ($row['name'] ?? '-'), 'UTF-8') }}</td>
                                <td class="px-3 py-2 text-center font-bold text-slate-700">{{ ($row['gender'] ?? '') !== '' ? $row['gender'] : '-' }}</td>
                                <td class="px-3 py-2 text-center text-slate-500">{{ $row['nisn'] ?: ($row['nis'] ?: '-') }}</td>
                                <td class="px-3 py-2 text-center">{{ $row['subject_count'] }}</td>
                                <td class="px-3 py-2 text-center font-extrabold text-indigo-700">{{ $row['total_score'] }}</td>
                                <td class="px-3 py-2 text-center font-semibold">{{ number_format((float) $row['average'], 2) }}</td>
                                <td class="px-3 py-2 text-center text-slate-600">{{ $row['min_score'] }} / {{ $row['max_score'] }}</td>
                                <td class="px-3 py-2 text-center text-slate-600">{{ $row['sakit'] }}/{{ $row['izin'] }}/{{ $row['alpa'] }}</td>
                                <td class="px-3 py-2 text-center text-slate-600">SB:{{ $row['extra_sb'] }} B:{{ $row['extra_b'] }}</td>
                                <td class="px-3 py-2">
                                    @if(!empty($row['is_tied']))
                                        <span class="inline-block rounded-full bg-amber-100 text-amber-800 border border-amber-300 px-2 py-0.5 text-[10px] font-bold">Nilai Sama</span>
                                        <div class="text-[11px] text-amber-900 mt-0.5">{{ $row['tie_recommendation'] }}</div>
                                    @elseif($isTop3)
                                        <span class="inline-block rounded-full bg-emerald-100 text-emerald-800 px-2 py-0.5 text-[10px] font-bold">Peringkat {{ $row['rank'] }}</span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
