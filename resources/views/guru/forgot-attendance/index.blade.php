@extends('layouts.guru')
@section('title', 'Lupa Absen Siswa')
@section('page-title', 'Persetujuan Lupa Absen')

@section('content')
<div class="space-y-4">

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 rounded-xl p-3">
        <p class="text-sm text-green-700">{{ session('success') }}</p>
    </div>
    @endif

    {{-- Filter status --}}
    <div class="flex flex-wrap gap-2">
        @foreach(['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'all' => 'Semua'] as $val => $label)
        <a href="{{ route('guru.forgot-attendance.index', array_filter(['status' => $val, 'class_id' => $classId, 'q' => $search !== '' ? $search : null])) }}"
            class="px-4 py-2 rounded-xl text-sm font-semibold transition-colors inline-flex items-center gap-1.5
                {{ $status === $val
                    ? 'bg-blue-600 text-white shadow-sm'
                    : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50' }}">
            <span>{{ $label }}</span>
            @if($val === 'pending' && ($pendingCount ?? 0) > 0)
            <span class="px-1.5 py-0.5 text-[11px] rounded-full font-bold {{ $status === 'pending' ? 'bg-white/20 text-white' : 'bg-blue-100 text-blue-700' }}">
                {{ $pendingCount }}
            </span>
            @endif
        </a>
        @endforeach
    </div>

    {{-- Filter pencarian & kelas --}}
    <form method="GET" action="{{ route('guru.forgot-attendance.index') }}" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-3 flex flex-wrap items-center gap-2">
        <input type="hidden" name="status" value="{{ $status }}">
        <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama / NIS / NISN siswa..."
            class="flex-1 min-w-[200px] border border-gray-200 rounded-xl px-3 py-2 text-xs focus:outline-none focus:border-blue-400">
        <select name="class_id" class="border border-gray-200 rounded-xl px-3 py-2 text-xs bg-white focus:outline-none focus:border-blue-400">
            <option value="">Semua Kelas</option>
            @foreach($classes as $cls)
                <option value="{{ $cls->id }}" @selected((string) $classId === (string) $cls->id)>{{ $cls->name }}</option>
            @endforeach
        </select>
        <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-xl text-xs font-semibold transition-colors">
            Filter
        </button>
        @if($classId || $search !== '')
            <a href="{{ route('guru.forgot-attendance.index', ['status' => $status]) }}" class="px-3 py-2 text-xs font-semibold text-gray-500 hover:text-gray-800">
                Reset
            </a>
        @endif
    </form>

    @forelse($requests as $req)
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4">

        {{-- Header siswa --}}
        <div class="flex items-start justify-between gap-2 mb-3">
            <div>
                <p class="font-semibold text-gray-800 text-sm">{{ $req->student->name }}</p>
                <p class="text-xs text-gray-400">
                    {{ $req->student->schoolClass?->name ?? '—' }} · NIS: {{ $req->student->nis ?? '—' }}
                </p>
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
                <span class="text-[11px] font-semibold px-2.5 py-1 rounded-full border {{ $req->typeBadgeClass() }}">
                    {{ $req->typeLabel() }}
                </span>
                <span class="text-[11px] font-semibold px-2.5 py-1 rounded-full {{ $req->statusBadgeClass() }}">
                    {{ $req->statusLabel() }}
                </span>
            </div>
        </div>

        {{-- Ringkasan Akumulasi Riwayat Siswa --}}
        @if($req->student)
        @php $stats = $req->student->getAttendanceStatsSummary(); @endphp
        <div class="bg-indigo-50/70 border border-indigo-100 rounded-xl p-2.5 mb-3">
            <p class="text-[11px] font-bold text-indigo-900 mb-1 flex items-center gap-1">
                <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 002 2h2a2 2 0 002-2z"/></svg>
                Akumulasi Riwayat Siswa Ini:
            </p>
            <div class="text-[11px]">
                <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-purple-100/90 text-purple-900 border border-purple-200 rounded-lg font-semibold" title="Pengajuan Lupa Absen Bulan Ini (Maksimal {{ $stats['lupa_absen_limit'] ?? 10 }}x/bulan)">
                    <span>📊 Lupa Absen Bulan Ini: <strong>{{ $stats['lupa_absen_total'] }}/{{ $stats['lupa_absen_limit'] ?? 10 }}x</strong> <span class="text-[10px] text-purple-700 font-normal">(ACC: {{ $stats['lupa_absen_approved'] }}, Sisa: {{ $stats['lupa_absen_remaining'] ?? 0 }}x)</span></span>
                </span>
            </div>
        </div>
        @endif

        {{-- Detail pengajuan --}}
        <div class="bg-gray-50 rounded-xl p-3 mb-3 space-y-1.5">
            <div class="flex items-center gap-2 text-xs">
                <svg class="w-3.5 h-3.5 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
                <span class="text-gray-500">Tanggal:</span>
                <span class="font-semibold text-gray-700">{{ $req->date->isoFormat('dddd, D MMMM Y') }}</span>
            </div>
            <div class="flex items-start gap-2 text-xs">
                <svg class="w-3.5 h-3.5 text-gray-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                </svg>
                <span class="text-gray-500 shrink-0">Alasan:</span>
                <span class="text-gray-700 leading-snug">{{ $req->reason }}</span>
            </div>
            <div class="flex items-center gap-2 text-xs">
                <svg class="w-3.5 h-3.5 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span class="text-gray-500">Diajukan:</span>
                <span class="text-gray-600">{{ $req->created_at->isoFormat('D MMM Y, HH:mm') }}</span>
            </div>
        </div>

        @if(($req->reviewer || $req->teacher_note) && ! $req->isPending())
        <div class="bg-gray-50 rounded-xl px-3 py-2 mb-3 space-y-0.5 border border-gray-100">
            @if($req->reviewer)
            <p class="text-xs text-gray-600">
                {{ $req->status === 'approved' ? 'Disetujui oleh:' : ($req->status === 'rejected' ? 'Ditolak oleh:' : 'Diproses oleh:') }}
                <strong class="text-gray-800 font-semibold">{{ $req->reviewer->name }}</strong>
                @if($req->reviewed_at)
                    <span class="text-[11px] text-gray-400">({{ $req->reviewed_at->isoFormat('D MMM Y, HH:mm') }})</span>
                @endif
            </p>
            @endif
            @if($req->teacher_note)
            <p class="text-xs text-gray-500">
                <span class="font-semibold">Catatan:</span> {{ $req->teacher_note }}
            </p>
            @endif
        </div>
        @endif

        {{-- Action buttons (only for pending) --}}
        @if($req->isPending())
        <div class="space-y-2 mt-1" x-data="{ showReject: false }">

            {{-- Approve --}}
            <form action="{{ route('guru.forgot-attendance.approve', $req) }}" method="POST"
                data-confirm="Setujui pengajuan {{ $req->typeLabel() }} untuk {{ $req->student->name }}?"
                data-confirm-title="Setujui Lupa Absen"
                data-confirm-icon="question"
                data-confirm-color="#16a34a"
                data-confirm-button="Ya, Setujui">
                @csrf
                @method('PATCH')
                <div class="flex gap-2">
                    <input type="text" name="teacher_note"
                        placeholder="Catatan (opsional)"
                        maxlength="255"
                        class="flex-1 border border-gray-200 rounded-xl px-3 py-2 text-xs focus:outline-none focus:border-green-400 focus:ring-1 focus:ring-green-400">
                    <button type="submit"
                        class="px-4 py-2 bg-green-500 hover:bg-green-600 text-white text-xs font-semibold rounded-xl transition-colors shrink-0 cursor-pointer">
                        Setujui
                    </button>
                </div>
            </form>

            {{-- Reject --}}
            <div>
                <button type="button"
                    x-on:click="showReject = !showReject"
                    class="text-xs font-medium text-red-500 hover:text-red-700 flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                    Tolak Pengajuan
                </button>
                <div x-show="showReject" x-cloak class="mt-2">
                    <form action="{{ route('guru.forgot-attendance.reject', $req) }}" method="POST">
                        @csrf
                        @method('PATCH')
                        <div class="flex gap-2">
                            <input type="text" name="teacher_note"
                                placeholder="Alasan penolakan (wajib)"
                                maxlength="255"
                                required
                                class="flex-1 border border-red-200 rounded-xl px-3 py-2 text-xs focus:outline-none focus:border-red-400 focus:ring-1 focus:ring-red-400">
                            <button type="submit"
                                class="px-4 py-2 bg-red-500 hover:bg-red-600 text-white text-xs font-semibold rounded-xl transition-colors shrink-0">
                                Tolak
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @endif

    </div>
    @empty
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 py-14 text-center">
        <svg class="w-12 h-12 text-gray-200 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
        </svg>
        <p class="text-sm font-medium text-gray-400">Tidak ada pengajuan lupa absen</p>
        <p class="text-xs text-gray-300 mt-1">untuk filter yang dipilih</p>
    </div>
    @endforelse

    {{ $requests->links() }}

</div>
@endsection
