@extends('layouts.guru')

@section('title', 'Ekstrakurikuler & Jurnal Kegiatan')
@section('page-title', 'Ekstrakurikuler & Jurnal Kegiatan')
@section('page-subtitle', 'Kelola jurnal kegiatan ekstra, absensi kehadiran siswa, serta unduh daftar anggota ekstrakurikuler')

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

    @if($items->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-10 text-center space-y-3">
            <div class="w-12 h-12 rounded-2xl bg-blue-50 text-[#206bc4] mx-auto flex items-center justify-center">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                </svg>
            </div>
            <h2 class="text-base font-bold text-slate-900">Belum Ada Ekstrakurikuler Binaan</h2>
            <p class="text-xs text-slate-500 max-w-md mx-auto">
                Akun Bapak/Ibu belum ditugaskan sebagai pembina ekstrakurikuler aktif. Hubungi Admin atau Wakil Kepala Sekolah bidang Kesiswaan bila seharusnya membina unit ekstra.
            </p>
        </div>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
            @foreach($items as $row)
                @php
                    $extra = $row->extra;
                @endphp
                <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 flex flex-col justify-between gap-4 hover:border-blue-300 transition-colors">
                    <div class="space-y-4">
                        <div class="flex items-start gap-3.5">
                            @if($extra->logo)
                                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($extra->logo) }}"
                                     alt="{{ $extra->name }}"
                                     class="w-12 h-12 rounded-xl object-cover border border-slate-200 bg-slate-50 shrink-0">
                            @else
                                <div class="w-12 h-12 rounded-xl bg-blue-50 border border-blue-100 text-[#206bc4] flex items-center justify-center font-bold text-base shrink-0">
                                    {{ mb_strtoupper(mb_substr($extra->name, 0, 2)) }}
                                </div>
                            @endif

                            <div class="min-w-0 flex-1">
                                <h2 class="text-base font-bold text-slate-900 leading-snug">
                                    {{ $extra->name }}
                                </h2>
                                <p class="text-xs text-slate-500 mt-0.5 line-clamp-2">
                                    Pembina: {{ $extra->pembina_names }}
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-2 text-center">
                            <div class="rounded-xl bg-slate-50 border border-slate-100 px-2 py-2.5">
                                <div class="text-base font-bold text-slate-900">{{ $row->active_members_count }}</div>
                                <div class="text-[11px] text-slate-500 font-medium">Siswa Aktif</div>
                            </div>
                            <div class="rounded-xl bg-blue-50/70 border border-blue-100 px-2 py-2.5">
                                <div class="text-base font-bold text-[#206bc4]">{{ $row->journals_count }}</div>
                                <div class="text-[11px] text-slate-600 font-medium">Jurnal Sesi</div>
                            </div>
                            <div class="rounded-xl bg-emerald-50/70 border border-emerald-100 px-2 py-2.5">
                                <div class="text-xs font-bold text-emerald-700 leading-tight mt-0.5">
                                    {{ $row->last_session_date ? $row->last_session_date->format('d/m/Y') : '—' }}
                                </div>
                                <div class="text-[11px] text-slate-600 font-medium mt-0.5">Terakhir</div>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2 pt-3 border-t border-slate-100">
                        <div class="grid grid-cols-2 gap-2">
                            <a href="{{ route('guru.extracurricular.show', $extra) }}"
                               class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#206bc4] hover:bg-blue-700 text-white text-xs font-bold px-3 py-2.5 transition">
                                <span>Kelola Jurnal &amp; Absen</span>
                            </a>
                            <a href="{{ route('guru.extracurricular.journals.create', $extra) }}"
                               class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-3 py-2.5 transition">
                                <span>+ Buat Jurnal</span>
                            </a>
                        </div>

                        <div class="flex items-center justify-between gap-2 pt-1">
                            <span class="text-[11px] font-semibold text-slate-500">Download Siswa:</span>
                            <div class="flex items-center gap-1.5">
                                <a href="{{ route('guru.extracurricular.members.pdf', $extra) }}"
                                   class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 px-2.5 py-1.5 text-[11px] font-bold text-slate-700 transition">
                                    <span>PDF</span>
                                </a>
                                <a href="{{ route('guru.extracurricular.members.csv', $extra) }}"
                                   class="inline-flex items-center gap-1 rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 px-2.5 py-1.5 text-[11px] font-bold text-emerald-800 transition">
                                    <span>Excel / CSV</span>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
