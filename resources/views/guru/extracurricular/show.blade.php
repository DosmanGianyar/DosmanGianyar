@extends('layouts.guru')

@section('title', $extracurricular->name . ' — Jurnal, Absen & Anggota')
@section('page-title', $extracurricular->name)
@section('page-subtitle', 'Pembina: ' . $extracurricular->pembina_names . ' · ' . $totalMembers . ' siswa aktif · ' . $totalSessions . ' sesi jurnal')

@section('content')
<div class="space-y-6">
    <div>
        <a href="{{ route('guru.extracurricular.index') }}"
           class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-[#206bc4] transition">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            <span>Kembali ke Daftar Ekstrakurikuler</span>
        </a>
    </div>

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

    {{-- Header Aksi Utama --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="space-y-1">
            <h2 class="text-lg font-bold text-slate-900">{{ $extracurricular->name }}</h2>
            <p class="text-xs text-slate-500">
                Pembina: <strong class="text-slate-700">{{ $extracurricular->pembina_names }}</strong>
                &middot; <strong class="text-slate-700">{{ $totalMembers }}</strong> anggota aktif
                &middot; <strong class="text-slate-700">{{ $totalSessions }}</strong> jurnal kegiatan
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('guru.extracurricular.journals.create', $extracurricular) }}"
               class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-4 py-2.5 transition shadow-xs">
                <span>+ Buat Jurnal &amp; Absen Kegiatan</span>
            </a>

            <a href="{{ route('guru.extracurricular.members.pdf', ['extracurricular' => $extracurricular, 'class_id' => $filterClassId]) }}"
               class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold px-3.5 py-2.5 transition">
                <span>Download Siswa (PDF)</span>
            </a>

            <a href="{{ route('guru.extracurricular.members.csv', ['extracurricular' => $extracurricular, 'class_id' => $filterClassId]) }}"
               class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold px-3.5 py-2.5 transition">
                <span>Download Siswa (Excel / CSV)</span>
            </a>
        </div>
    </div>

    {{-- Tab Switcher --}}
    <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 pb-3">
        <a href="{{ route('guru.extracurricular.show', ['extracurricular' => $extracurricular, 'tab' => 'journals']) }}"
           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold border transition {{ $tab === 'journals' ? 'bg-[#206bc4] text-white border-[#206bc4]' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' }}">
            <span>Jurnal &amp; Absen Kegiatan</span>
            <span class="px-2 py-0.5 rounded-full text-[11px] {{ $tab === 'journals' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700' }}">
                {{ $totalSessions }}
            </span>
        </a>

        <a href="{{ route('guru.extracurricular.show', ['extracurricular' => $extracurricular, 'tab' => 'members']) }}"
           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold border transition {{ $tab === 'members' ? 'bg-[#206bc4] text-white border-[#206bc4]' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' }}">
            <span>Daftar Siswa Anggota</span>
            <span class="px-2 py-0.5 rounded-full text-[11px] {{ $tab === 'members' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700' }}">
                {{ $totalMembers }}
            </span>
        </a>
    </div>

    @if($tab === 'journals')
        {{-- Filter Bulan & Tahun --}}
        <form method="GET" action="{{ route('guru.extracurricular.show', $extracurricular) }}"
              class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4 flex flex-wrap items-end gap-3">
            <input type="hidden" name="tab" value="journals">
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Bulan</label>
                <select name="month" class="text-xs border border-slate-300 rounded-xl px-3 py-2 bg-white">
                    <option value="">Semua Bulan</option>
                    @foreach(range(1, 12) as $m)
                        <option value="{{ $m }}" @selected($selectedMonth === $m)>
                            {{ \Illuminate\Support\Carbon::create(2026, $m, 1)->locale('id')->translatedFormat('F') }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tahun</label>
                <select name="year" class="text-xs border border-slate-300 rounded-xl px-3 py-2 bg-white">
                    <option value="">Semua Tahun</option>
                    @foreach(range(now()->year, now()->year - 3) as $y)
                        <option value="{{ $y }}" @selected($selectedYear === $y)>{{ $y }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit"
                    class="rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold px-4 py-2 transition">
                Filter
            </button>
            @if($selectedMonth || $selectedYear)
                <a href="{{ route('guru.extracurricular.show', ['extracurricular' => $extracurricular, 'tab' => 'journals']) }}"
                   class="text-xs font-semibold text-slate-500 hover:text-slate-800 px-2 py-2">
                    Reset
                </a>
            @endif
        </form>

        @if($sessions->isEmpty())
            <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-10 text-center space-y-3">
                <h3 class="text-sm font-bold text-slate-900">Belum Ada Jurnal Kegiatan Ekstra</h3>
                <p class="text-xs text-slate-500 max-w-md mx-auto">
                    Klik tombol <strong>Buat Jurnal &amp; Absen Kegiatan</strong> untuk mencatat materi latihan, mengunggah foto dokumentasi, dan mengisi absen siswa.
                </p>
                <a href="{{ route('guru.extracurricular.journals.create', $extracurricular) }}"
                   class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-4 py-2.5 transition">
                    <span>+ Buat Jurnal Pertama</span>
                </a>
            </div>
        @else
            <div class="space-y-4">
                @foreach($sessions as $s)
                    @php
                        $hadir = $s->attendances->where('status', 'hadir')->count();
                        $izin  = $s->attendances->where('status', 'izin')->count();
                        $sakit = $s->attendances->where('status', 'sakit')->count();
                        $alpa  = $s->attendances->where('status', 'alpa')->count();
                    @endphp
                    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 space-y-4">
                        <div class="flex flex-col md:flex-row md:items-start justify-between gap-4">
                            <div class="flex items-start gap-4 min-w-0 flex-1">
                                @if($s->photo)
                                    <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($s->photo) }}"
                                       target="_blank"
                                       class="w-24 h-20 rounded-xl overflow-hidden border border-slate-200 bg-slate-100 shrink-0 block"
                                       title="Lihat foto penuh">
                                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($s->photo) }}"
                                             alt="{{ $s->title }}"
                                             class="w-full h-full object-cover">
                                    </a>
                                @endif

                                <div class="min-w-0 space-y-1.5">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-50 text-[#206bc4] border border-blue-200">
                                            {{ $s->session_date?->locale('id')->translatedFormat('l, d M Y') }}
                                        </span>
                                        <span class="text-xs font-semibold text-slate-600">
                                            {{ substr((string) $s->start_time, 0, 5) }} – {{ substr((string) $s->end_time, 0, 5) }}
                                        </span>
                                        @if($s->location)
                                            <span class="text-xs text-slate-500">· {{ $s->location }}</span>
                                        @endif
                                        @if($s->is_open)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                                Absen Terbuka
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                Selesai
                                            </span>
                                        @endif
                                    </div>

                                    <h3 class="text-base font-bold text-slate-900">{{ $s->title }}</h3>

                                    @if($s->material)
                                        <p class="text-xs text-slate-600"><strong class="text-slate-800">Materi:</strong> {{ \Illuminate\Support\Str::limit($s->material, 180) }}</p>
                                    @endif
                                    @if($s->activity)
                                        <p class="text-xs text-slate-600"><strong class="text-slate-800">Kegiatan:</strong> {{ \Illuminate\Support\Str::limit($s->activity, 200) }}</p>
                                    @endif
                                    @if($s->creator)
                                        <p class="text-[11px] text-slate-400">Dicatat oleh {{ $s->creator->name }}</p>
                                    @endif
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                <a href="{{ route('guru.extracurricular.journals.edit', $s) }}"
                                   class="inline-flex items-center gap-1 rounded-xl bg-[#206bc4] hover:bg-blue-700 text-white text-xs font-bold px-3.5 py-2 transition">
                                    <span>Edit Jurnal &amp; Absen</span>
                                </a>
                                <a href="{{ route('guru.extracurricular.journals.pdf', $s) }}"
                                   class="inline-flex items-center gap-1 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold px-3 py-2 transition">
                                    <span>PDF Rekap</span>
                                </a>
                                <form method="POST"
                                      action="{{ route('guru.extracurricular.journals.destroy', $s) }}"
                                      data-confirm="Hapus jurnal & seluruh data absensi pada sesi ini?"
                                      data-confirm-title="Hapus Jurnal"
                                      data-confirm-button="Ya, Hapus">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="inline-flex items-center gap-1 rounded-xl border border-red-200 bg-red-50 hover:bg-red-100 text-red-700 text-xs font-bold px-3 py-2 transition">
                                        <span>Hapus</span>
                                    </button>
                                </form>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-slate-100 text-xs">
                            <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 font-bold">Hadir: {{ $hadir }}</span>
                            <span class="px-2.5 py-1 rounded-lg bg-sky-50 text-sky-800 font-bold">Izin: {{ $izin }}</span>
                            <span class="px-2.5 py-1 rounded-lg bg-purple-50 text-purple-800 font-bold">Sakit: {{ $sakit }}</span>
                            <span class="px-2.5 py-1 rounded-lg bg-red-50 text-red-800 font-bold">Alpa: {{ $alpa }}</span>
                            <span class="text-slate-400 ml-auto text-[11px]">
                                Tercatat {{ $s->attendances->count() }} dari {{ $totalMembers }} anggota aktif
                            </span>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="pt-2">
                {{ $sessions->links() }}
            </div>
        @endif
    @else
        {{-- Tab Daftar Siswa Anggota --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <form method="GET" action="{{ route('guru.extracurricular.show', $extracurricular) }}"
                  class="p-4 border-b border-slate-100 flex flex-wrap items-end justify-between gap-3 bg-slate-50/70">
                <input type="hidden" name="tab" value="members">
                <div class="flex flex-wrap items-end gap-3 flex-1">
                    <div class="min-w-[200px] flex-1 max-w-xs">
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Cari Siswa</label>
                        <input type="text" name="q" value="{{ $search }}"
                               placeholder="Nama, NIS, atau kelas..."
                               class="w-full text-xs border border-slate-300 rounded-xl px-3 py-2 bg-white">
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Filter Kelas</label>
                        <select name="class_id" class="text-xs border border-slate-300 rounded-xl px-3 py-2 bg-white">
                            <option value="">Semua Kelas</option>
                            @foreach($classes as $cls)
                                <option value="{{ $cls->id }}" @selected($filterClassId === (int) $cls->id)>
                                    {{ $cls->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <button type="submit"
                            class="rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold px-4 py-2 transition">
                        Terapkan
                    </button>

                    @if($search !== '' || $filterClassId)
                        <a href="{{ route('guru.extracurricular.show', ['extracurricular' => $extracurricular, 'tab' => 'members']) }}"
                           class="text-xs font-semibold text-slate-500 hover:text-slate-800 px-2 py-2">
                            Reset
                        </a>
                    @endif
                </div>

                <div class="flex items-center gap-2">
                    <a href="{{ route('guru.extracurricular.members.pdf', ['extracurricular' => $extracurricular, 'class_id' => $filterClassId]) }}"
                       class="inline-flex items-center gap-1 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold px-3 py-2 transition">
                        <span>Download PDF</span>
                    </a>
                    <a href="{{ route('guru.extracurricular.members.csv', ['extracurricular' => $extracurricular, 'class_id' => $filterClassId]) }}"
                       class="inline-flex items-center gap-1 rounded-xl border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold px-3 py-2 transition">
                        <span>Download Excel / CSV</span>
                    </a>
                </div>
            </form>

            @if($members->isEmpty())
                <div class="p-10 text-center text-xs text-slate-500">
                    Tidak ada siswa anggota yang sesuai dengan filter.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] font-bold">
                            <tr>
                                <th class="px-4 py-3 text-left w-12">No</th>
                                <th class="px-4 py-3 text-left">Nama Siswa</th>
                                <th class="px-4 py-3 text-left">NIS</th>
                                <th class="px-4 py-3 text-left">NISN</th>
                                <th class="px-4 py-3 text-left">Kelas</th>
                                <th class="px-4 py-3 text-left">Jabatan</th>
                                <th class="px-4 py-3 text-center">Hadir</th>
                                <th class="px-4 py-3 text-center">Izin</th>
                                <th class="px-4 py-3 text-center">Sakit</th>
                                <th class="px-4 py-3 text-center">Alpa</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @foreach($members as $idx => $m)
                                <tr class="hover:bg-slate-50/80">
                                    <td class="px-4 py-3 text-slate-500">{{ $idx + 1 }}</td>
                                    <td class="px-4 py-3 font-semibold text-slate-900">{{ $m['name'] }}</td>
                                    <td class="px-4 py-3 text-slate-600">{{ $m['nis'] ?: '—' }}</td>
                                    <td class="px-4 py-3 text-slate-600">{{ $m['nisn'] ?: '—' }}</td>
                                    <td class="px-4 py-3 text-slate-700 font-medium">{{ $m['class_name'] }}</td>
                                    <td class="px-4 py-3">
                                        @if($m['role'] === 'ketua' || $m['role'] === 'wakil_ketua')
                                            <span class="px-2 py-0.5 rounded-full text-[10.5px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                                {{ $m['role_label'] }}
                                            </span>
                                        @else
                                            <span class="text-slate-600">{{ $m['role_label'] }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-center font-bold text-emerald-700">{{ $m['hadir_count'] }}</td>
                                    <td class="px-4 py-3 text-center font-bold text-sky-700">{{ $m['izin_count'] }}</td>
                                    <td class="px-4 py-3 text-center font-bold text-purple-700">{{ $m['sakit_count'] }}</td>
                                    <td class="px-4 py-3 text-center font-bold text-red-700">{{ $m['alpa_count'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
</div>
@endsection
