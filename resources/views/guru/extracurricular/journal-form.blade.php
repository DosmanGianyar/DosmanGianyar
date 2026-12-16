@extends('layouts.guru')

@php
    $isEdit = $session !== null;
@endphp
@section('title', ($isEdit ? 'Edit Jurnal & Absen' : 'Buat Jurnal & Absen') . ' — ' . $extracurricular->name)
@section('page-title', ($isEdit ? 'Edit Jurnal & Absensi Ekstrakurikuler' : 'Buat Jurnal & Absensi Ekstrakurikuler'))
@section('page-subtitle', $extracurricular->name . ' · Upload jurnal kegiatan beserta absensi siswa')

@section('content')
<div class="space-y-6">
    <div>
        <a href="{{ route('guru.extracurricular.show', $extracurricular) }}"
           class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-[#206bc4] transition">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            <span>Kembali ke {{ $extracurricular->name }}</span>
        </a>
    </div>

    @if($errors->any())
        <div class="rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-800 space-y-1">
            @foreach($errors->all() as $err)
                <div>{{ $err }}</div>
            @endforeach
        </div>
    @endif

    <form method="POST"
          action="{{ $isEdit ? route('guru.extracurricular.journals.update', $session) : route('guru.extracurricular.journals.store', $extracurricular) }}"
          enctype="multipart/form-data"
          class="space-y-6">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        {{-- Bagian 1: Formulir Jurnal Kegiatan Ekstra --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-5 sm:p-6 space-y-5">
            <div class="border-b border-slate-100 pb-3">
                <h2 class="text-base font-bold text-slate-900">1. Detail Jurnal Kegiatan Ekstra</h2>
                <p class="text-xs text-slate-500 mt-0.5">Lengkapi jadwal, materi, uraian kegiatan, dan foto dokumentasi latihan/kegiatan.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                <div class="md:col-span-6">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Judul / Topik Pertemuan *</label>
                    <input type="text" name="title" required maxlength="150"
                           value="{{ old('title', $session?->title) }}"
                           placeholder="Contoh: Latihan Rutin Persiapan Lomba"
                           class="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 bg-white focus:outline-none focus:border-[#206bc4]">
                </div>

                <div class="md:col-span-3">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Kegiatan *</label>
                    <input type="date" name="session_date" required
                           value="{{ old('session_date', $session?->session_date?->toDateString() ?? now()->toDateString()) }}"
                           class="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 bg-white focus:outline-none focus:border-[#206bc4]">
                </div>

                <div class="md:col-span-3">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Lokasi Kegiatan</label>
                    <input type="text" name="location" maxlength="120"
                           value="{{ old('location', $session?->location) }}"
                           placeholder="Contoh: Lapangan Basket / Aula"
                           class="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 bg-white focus:outline-none focus:border-[#206bc4]">
                </div>

                <div class="md:col-span-3">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Jam Mulai *</label>
                    <input type="time" name="start_time" required
                           value="{{ old('start_time', $session ? substr((string) $session->start_time, 0, 5) : '15:00') }}"
                           class="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 bg-white focus:outline-none focus:border-[#206bc4]">
                </div>

                <div class="md:col-span-3">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Jam Selesai *</label>
                    <input type="time" name="end_time" required
                           value="{{ old('end_time', $session ? substr((string) $session->end_time, 0, 5) : '17:00') }}"
                           class="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 bg-white focus:outline-none focus:border-[#206bc4]">
                </div>

                <div class="md:col-span-6 flex items-end">
                    <label class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 cursor-pointer w-full">
                        <input type="checkbox" name="is_open" value="1"
                               @checked(old('is_open', $session?->is_open ?? false))
                               class="rounded border-slate-300 text-[#206bc4] focus:ring-[#206bc4]">
                        <span class="text-xs font-semibold text-slate-700">
                            Buka absensi mandiri siswa melalui aplikasi mobile
                        </span>
                    </label>
                </div>

                <div class="md:col-span-6">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Materi yang Disampaikan *</label>
                    <textarea name="material" rows="3" required maxlength="1500"
                              placeholder="Tuliskan pokok materi latihan atau pembinaan..."
                              class="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 bg-white focus:outline-none focus:border-[#206bc4]">{{ old('material', $session?->material) }}</textarea>
                </div>

                <div class="md:col-span-6">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Uraian Aktivitas / Kegiatan *</label>
                    <textarea name="activity" rows="3" required maxlength="2000"
                              placeholder="Jelaskan jalannya kegiatan dari awal hingga penutupan..."
                              class="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 bg-white focus:outline-none focus:border-[#206bc4]">{{ old('activity', $session?->activity) }}</textarea>
                </div>

                <div class="md:col-span-6">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kendala / Evaluasi (Opsional)</label>
                    <textarea name="obstacles" rows="2" maxlength="1000"
                              placeholder="Kendala atau catatan evaluasi bila ada..."
                              class="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 bg-white focus:outline-none focus:border-[#206bc4]">{{ old('obstacles', $session?->obstacles) }}</textarea>
                </div>

                <div class="md:col-span-6">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Tambahan (Opsional)</label>
                    <textarea name="notes" rows="2" maxlength="1000"
                              placeholder="Catatan tindak lanjut pertemuan berikutnya..."
                              class="w-full text-xs border border-slate-300 rounded-xl px-3 py-2.5 bg-white focus:outline-none focus:border-[#206bc4]">{{ old('notes', $session?->notes) }}</textarea>
                </div>

                <div class="md:col-span-12">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Upload Foto Dokumentasi Kegiatan (JPG/PNG/WebP, maks. 5 MB)</label>
                    <div class="flex flex-col sm:flex-row sm:items-center gap-4 rounded-xl border border-dashed border-slate-300 bg-slate-50/70 p-4">
                        <div class="flex-1 space-y-2">
                            <input type="file" name="photo" id="journal-photo-input" accept="image/jpeg,image/png,image/webp"
                                   class="block w-full text-xs text-slate-700 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#206bc4] file:text-white hover:file:bg-blue-700">
                            @if($isEdit && $session?->photo)
                                <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-red-700 cursor-pointer">
                                    <input type="checkbox" name="remove_photo" value="1" class="rounded border-red-300 text-red-600">
                                    <span>Hapus foto dokumentasi yang tersimpan</span>
                                </label>
                            @endif
                        </div>

                        <div id="journal-photo-preview-wrap" class="{{ ($isEdit && $session?->photo) ? '' : 'hidden' }} shrink-0">
                            <img id="journal-photo-preview"
                                 src="{{ ($isEdit && $session?->photo) ? \Illuminate\Support\Facades\Storage::disk('public')->url($session->photo) : '' }}"
                                 alt="Pratinjau foto kegiatan"
                                 class="w-32 h-24 rounded-xl object-cover border border-slate-200 bg-white">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Bagian 2: Absen Kegiatan Ekstra --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-5 sm:p-6 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div>
                    <h2 class="text-base font-bold text-slate-900">2. Absen Kegiatan Ekstra ({{ $members->count() }} Anggota)</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Tandai status kehadiran setiap anggota ekstrakurikuler pada kegiatan ini.</p>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-xs font-bold" id="attendance-counters">
                    <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800">Hadir: <span id="cnt-hadir">0</span></span>
                    <span class="px-2.5 py-1 rounded-lg bg-sky-50 text-sky-800">Izin: <span id="cnt-izin">0</span></span>
                    <span class="px-2.5 py-1 rounded-lg bg-purple-50 text-purple-800">Sakit: <span id="cnt-sakit">0</span></span>
                    <span class="px-2.5 py-1 rounded-lg bg-red-50 text-red-800">Alpa: <span id="cnt-alpa">0</span></span>
                </div>
            </div>

            @if($members->isEmpty())
                <div class="p-8 text-center text-xs text-slate-500">
                    Belum ada siswa aktif yang terdaftar di ekstrakurikuler ini. Anda tetap dapat menyimpan jurnal kegiatan.
                </div>
            @else
                <div class="p-4 bg-slate-50/70 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex-1 min-w-[200px] max-w-sm">
                        <input type="text" id="member-search-input"
                               placeholder="Cari nama atau kelas siswa..."
                               class="w-full text-xs border border-slate-300 rounded-xl px-3 py-2 bg-white focus:outline-none focus:border-[#206bc4]">
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" onclick="markAllAttendance('hadir')"
                                class="rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-3.5 py-2 transition">
                            Tandai Semua Hadir
                        </button>
                        <button type="button" onclick="markAllAttendance('alpa')"
                                class="rounded-xl border border-red-200 bg-red-50 hover:bg-red-100 text-red-700 text-xs font-bold px-3.5 py-2 transition">
                            Tandai Semua Alpa
                        </button>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] font-bold">
                            <tr>
                                <th class="px-4 py-3 text-left w-10">No</th>
                                <th class="px-4 py-3 text-left">Nama Siswa</th>
                                <th class="px-4 py-3 text-left">Kelas</th>
                                <th class="px-4 py-3 text-left">Kehadiran</th>
                                <th class="px-4 py-3 text-left">Catatan (Opsional)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white" id="attendance-table-body">
                            @foreach($members as $idx => $m)
                                @php
                                    $uid = $m['user_id'];
                                    $currentStatus = old("attendances.{$uid}.status", $m['attendance'] ?? 'hadir');
                                    $currentNote   = old("attendances.{$uid}.note", $m['note'] ?? '');
                                @endphp
                                <tr class="member-row hover:bg-slate-50/70"
                                    data-search="{{ mb_strtolower($m['name'] . ' ' . $m['class_name'] . ' ' . ($m['nis'] ?? '')) }}">
                                    <td class="px-4 py-2.5 text-slate-500">{{ $idx + 1 }}</td>
                                    <td class="px-4 py-2.5">
                                        <div class="font-semibold text-slate-900">{{ $m['name'] }}</div>
                                        @if($m['role'] === 'ketua' || $m['role'] === 'wakil_ketua')
                                            <span class="text-[10px] font-bold text-amber-700">{{ $m['role_label'] }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 text-slate-700 font-medium">{{ $m['class_name'] }}</td>
                                    <td class="px-4 py-2.5">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            @foreach([
                                                'hadir' => ['Hadir', 'peer-checked:bg-emerald-600 peer-checked:text-white peer-checked:border-emerald-600'],
                                                'izin'  => ['Izin',  'peer-checked:bg-sky-600 peer-checked:text-white peer-checked:border-sky-600'],
                                                'sakit' => ['Sakit', 'peer-checked:bg-purple-600 peer-checked:text-white peer-checked:border-purple-600'],
                                                'alpa'  => ['Alpa',  'peer-checked:bg-red-600 peer-checked:text-white peer-checked:border-red-600'],
                                            ] as $stVal => [$stLbl, $stCls])
                                                <label class="cursor-pointer">
                                                    <input type="radio"
                                                           name="attendances[{{ $uid }}][status]"
                                                           value="{{ $stVal }}"
                                                           class="peer sr-only att-radio"
                                                           @checked($currentStatus === $stVal)>
                                                    <span class="inline-block px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-[11px] font-bold text-slate-600 {{ $stCls }} transition">
                                                        {{ $stLbl }}
                                                    </span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <input type="text"
                                               name="attendances[{{ $uid }}][note]"
                                               value="{{ $currentNote }}"
                                               maxlength="255"
                                               placeholder="Keterangan..."
                                               class="w-full min-w-[140px] text-xs border border-slate-200 rounded-lg px-2.5 py-1.5 bg-white focus:outline-none focus:border-[#206bc4]">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3">
            <a href="{{ route('guru.extracurricular.show', $extracurricular) }}"
               class="rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold px-5 py-3 transition">
                Batal
            </a>
            <button type="submit"
                    class="rounded-xl bg-[#206bc4] hover:bg-blue-700 text-white text-xs font-bold px-6 py-3 transition shadow-xs">
                {{ $isEdit ? 'Simpan Perubahan Jurnal & Absensi' : 'Simpan Jurnal & Absensi' }}
            </button>
        </div>
    </form>
</div>

<script>
(function () {
    const photoInput = document.getElementById('journal-photo-input');
    const previewWrap = document.getElementById('journal-photo-preview-wrap');
    const previewImg = document.getElementById('journal-photo-preview');
    if (photoInput && previewWrap && previewImg) {
        photoInput.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file) return;
            const url = URL.createObjectURL(file);
            previewImg.src = url;
            previewWrap.classList.remove('hidden');
        });
    }

    const searchInput = document.getElementById('member-search-input');
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('#attendance-table-body .member-row').forEach(function (row) {
                const text = row.getAttribute('data-search') || '';
                row.style.display = !q || text.includes(q) ? '' : 'none';
            });
        });
    }

    window.updateAttendanceCounters = function () {
        const counts = { hadir: 0, izin: 0, sakit: 0, alpa: 0 };
        document.querySelectorAll('.att-radio:checked').forEach(function (el) {
            if (counts[el.value] !== undefined) counts[el.value]++;
        });
        Object.keys(counts).forEach(function (k) {
            const target = document.getElementById('cnt-' + k);
            if (target) target.textContent = counts[k];
        });
    };

    window.markAllAttendance = function (status) {
        document.querySelectorAll('#attendance-table-body .member-row').forEach(function (row) {
            if (row.style.display === 'none') return;
            const radio = row.querySelector('input.att-radio[value="' + status + '"]');
            if (radio) radio.checked = true;
        });
        window.updateAttendanceCounters();
    };

    document.querySelectorAll('.att-radio').forEach(function (el) {
        el.addEventListener('change', window.updateAttendanceCounters);
    });
    window.updateAttendanceCounters();
})();
</script>
@endsection
