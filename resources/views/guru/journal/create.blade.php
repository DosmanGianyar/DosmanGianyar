@extends('layouts.guru')
@section('title', 'Buat Jurnal Mengajar')
@section('page-title', 'Buat Jurnal Mengajar')

@section('content')
<div class="space-y-4 max-w-2xl">

    <form method="POST" action="{{ route('guru.journal.store') }}" id="journal-form" enctype="multipart/form-data">
        @csrf

        {{-- ─── Tanggal --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 space-y-3">
            <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Tanggal</p>
            <input type="date" name="date" required
                value="{{ old('date', date('Y-m-d')) }}"
                class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            @error('date')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
        </div>

        {{-- ─── Kelas --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 space-y-3 mt-3">
            <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Kelas *</p>
            <select name="class_id" id="class-select" required
                onchange="onClassChange(this.value)"
                class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">— Pilih Kelas —</option>
                @foreach($classes as $class)
                <option value="{{ $class->id }}" data-grade="{{ $class->grade }}" {{ old('class_id', $preClassId) == $class->id ? 'selected' : '' }}>
                    {{ $class->name }}
                </option>
                @endforeach
            </select>
            @error('class_id')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
        </div>

        {{-- ─── Mata Pelajaran --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 space-y-3 mt-3">
            <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Mata Pelajaran <span class="font-normal text-gray-400">(opsional)</span></p>
            <select name="subject_id" id="subject-select"
                class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">— Tidak dipilih —</option>
                @foreach($subjects as $subject)
                <option value="{{ $subject->id }}" {{ old('subject_id', $preSubjectId) == $subject->id ? 'selected' : '' }}>
                    {{ $subject->name }}
                </option>
                @endforeach
            </select>
        </div>

        {{-- ─── Jam Pelajaran --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 space-y-3 mt-3">
            <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Jam Ke- <span class="font-normal text-gray-400">(opsional)</span></p>
            <div class="flex flex-wrap gap-2" id="period-chips">
                @for($p = 1; $p <= 12; $p++)
                <button type="button"
                    onclick="selectPeriod({{ $p }})"
                    data-period="{{ $p }}"
                    class="w-9 h-9 rounded-xl border text-sm font-semibold transition-colors period-btn
                        {{ old('period') == $p ? 'bg-blue-600 border-blue-600 text-white' : 'bg-gray-50 border-gray-200 text-gray-700 hover:border-blue-400' }}">
                    {{ $p }}
                </button>
                @endfor
            </div>
            <input type="hidden" name="period" id="period-input" value="{{ old('period') }}">
            <input type="hidden" name="period_end" id="period-end-input" value="{{ old('period_end') }}">

            <div id="period-count-wrap" class="{{ old('period') ? '' : 'hidden' }} space-y-2">
                <p class="text-xs text-gray-500">Jumlah Jam Pelajaran:</p>
                <div class="flex gap-2" id="period-count-chips">
                    @foreach([1 => 'label', 2 => 'label', 3 => 'label'] as $cnt => $__)
                    <button type="button"
                        onclick="selectPeriodCount({{ $cnt }})"
                        data-count="{{ $cnt }}"
                        class="px-3 py-1.5 rounded-xl border text-sm font-semibold transition-colors period-count-btn
                            {{ old('period_end') && (old('period_end') - old('period') + 1) == $cnt ? 'bg-blue-600 border-blue-600 text-white' : 'bg-gray-50 border-gray-200 text-gray-700 hover:border-blue-400' }}">
                        {{ $cnt }} Jam
                    </button>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- ─── Tujuan Pembelajaran --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 space-y-3 mt-3">
            <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Tujuan Pembelajaran <span class="font-normal text-gray-400">(opsional)</span></p>
            @if($tps->isEmpty())
            <p class="text-xs text-gray-400">Belum ada TP. <a href="{{ route('guru.tp.index') }}" class="text-blue-600 hover:underline">Tambah TP terlebih dahulu.</a></p>
            @else
            <select name="tp_id" id="tp-select"
                class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">— Tidak dipilih —</option>
                @foreach($tps as $tp)
                <option value="{{ $tp->id }}"
                    data-subject-id="{{ $tp->subject_id ?? '' }}"
                    data-grade-level="{{ $tp->grade_level ?? '' }}"
                    data-is-own="{{ $tp->teacher_id === auth()->id() ? '1' : '0' }}"
                    {{ old('tp_id') == $tp->id ? 'selected' : '' }}>
                    {{ $tp->subject ? '[' . $tp->subject->name . '] ' : '' }}{{ $tp->grade_level ? '[Kls '.$tp->grade_level.'] ' : '' }}{{ $tp->code ? '('.$tp->code.') ' : '' }}{{ Str::limit($tp->description, 60) }}
                </option>
                @endforeach
            </select>
            @endif
        </div>

        {{-- ─── 1. Absensi Siswa (Diisi Dahulu) ─── --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 space-y-3 mt-3">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold text-gray-700 uppercase tracking-wide flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-blue-600"></span>
                        Absensi Siswa & Intervensi Kehadiran
                    </p>
                    <p class="text-[11px] text-gray-400 mt-0.5">Tandai siswa yang tidak hadir / izin / sakit / dispen sebelum mengisi materi.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="markAllPresent()" class="text-[11px] font-semibold text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 px-2.5 py-1 rounded-lg transition-colors">
                        Semua Hadir
                    </button>
                    <span id="absent-count-badge" class="hidden px-2 py-0.5 rounded-lg text-xs font-semibold bg-red-100 text-red-600"></span>
                </div>
            </div>
            <div id="student-list-wrap">
                <p class="text-xs text-gray-400">Pilih kelas terlebih dahulu.</p>
            </div>
            <div id="absent-hidden-inputs"></div>
        </div>

        {{-- ─── 2. Materi & Aktivitas Pembelajaran ─── --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 space-y-4 mt-3">
            <div>
                <label class="block text-xs font-semibold text-gray-600 uppercase tracking-wide mb-1.5">Materi *</label>
                <textarea name="material" rows="3" required maxlength="1000"
                    placeholder="Topik / bab yang diajarkan..."
                    class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none">{{ old('material') }}</textarea>
                @error('material')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 uppercase tracking-wide mb-1.5">Aktivitas Pembelajaran *</label>
                <textarea name="activity" rows="3" required maxlength="1000"
                    placeholder="Ceramah, diskusi, praktikum, presentasi..."
                    class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none">{{ old('activity') }}</textarea>
                @error('activity')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 uppercase tracking-wide mb-1.5">Catatan Tambahan <span class="font-normal text-gray-400">(opsional)</span></label>
                <textarea name="notes" rows="2" maxlength="500"
                    placeholder="Kendala, observasi, dll..."
                    class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none">{{ old('notes') }}</textarea>
            </div>
        </div>

        {{-- ─── Foto Pembelajaran (Maks 2 Foto) --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 space-y-3 mt-3">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Foto Pembelajaran <span class="font-normal text-gray-400">(opsional, maks. 2 foto)</span></p>
                <span id="photo-count-badge" class="text-[11px] font-semibold text-blue-600 bg-blue-50 px-2 py-0.5 rounded-full">0 / 2</span>
            </div>
            <p class="text-xs text-gray-500">Lampirkan bukti foto kegiatan mengajar di kelas (JPG/PNG/WEBP, maks. 5 MB per foto). Foto juga bisa ditambahkan menyusul setelah jurnal disimpan.</p>
            <input type="file" name="photos[]" id="journal-photos-input" accept="image/*" multiple
                onchange="previewJournalPhotos(this, 2)"
                class="block w-full text-xs text-gray-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 cursor-pointer">
            @error('photos')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
            @error('photos.*')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
            <div id="journal-photos-preview" class="grid grid-cols-2 gap-3 empty:hidden"></div>
        </div>

        <script>
        function previewJournalPhotos(input, maxAllowed) {
            const preview = document.getElementById('journal-photos-preview');
            const badge = document.getElementById('photo-count-badge');
            preview.innerHTML = '';
            const files = Array.from(input.files || []);
            if (files.length > maxAllowed) {
                alert('Maksimal ' + maxAllowed + ' foto pembelajaran. Hanya ' + maxAllowed + ' foto pertama yang akan dipakai.');
                const dt = new DataTransfer();
                files.slice(0, maxAllowed).forEach(f => dt.items.add(f));
                input.files = dt.files;
            }
            const chosen = Array.from(input.files || []);
            if (badge) badge.textContent = chosen.length + ' / ' + maxAllowed;
            chosen.forEach((file, idx) => {
                const reader = new FileReader();
                reader.onload = (e) => {
                    const div = document.createElement('div');
                    div.className = 'relative rounded-xl overflow-hidden border border-gray-200 bg-gray-50 aspect-[4/3]';
                    div.innerHTML = `<img src="${e.target.result}" class="w-full h-full object-cover" alt="Foto ${idx+1}"><span class="absolute bottom-1.5 left-1.5 bg-black/60 text-white text-[10px] font-semibold px-2 py-0.5 rounded-full">Foto ${idx+1}</span>`;
                    preview.appendChild(div);
                };
                reader.readAsDataURL(file);
            });
        }
        </script>

        {{-- ─── Buttons --}}
        <div class="flex gap-3 mt-4 pb-8">
            <a href="{{ route('guru.journal.index') }}"
                class="flex-1 text-center px-4 py-3 rounded-xl border border-gray-200 text-sm font-medium text-gray-600 hover:bg-gray-50">
                Batal
            </a>
            <button type="submit"
                class="flex-1 flex items-center justify-center gap-2 px-4 py-3 rounded-xl bg-blue-600 text-white text-sm font-semibold hover:bg-blue-700">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                Simpan Jurnal
            </button>
        </div>

    </form>
</div>

<style>
.abs-btn-active-tidak_hadir, .abs-btn-active-alpa { background-color: #dc2626 !important; border-color: #dc2626 !important; color: #ffffff !important; }
.abs-btn-active-izin { background-color: #0284c7 !important; border-color: #0284c7 !important; color: #ffffff !important; }
.abs-btn-active-sakit { background-color: #9333ea !important; border-color: #9333ea !important; color: #ffffff !important; }
.abs-btn-active-dispensasi { background-color: #0d9488 !important; border-color: #0d9488 !important; color: #ffffff !important; }
</style>

<script>
const AJAX_URL = '{{ route("guru.journal.api.students") }}';
let _selectedPeriod = {{ old('period') ?: 'null' }};
let _periodCount    = 1;
let _absentMap      = {};  // { studentId: 'tidak_hadir'|'izin'|'sakit'|'dispensasi' }

const STATUS_ITEMS = [
    { st: 'tidak_hadir', label: 'A', title: 'Alpa / Tidak Hadir', activeClass: 'abs-btn-active-tidak_hadir' },
    { st: 'izin',        label: 'I', title: 'Izin',                activeClass: 'abs-btn-active-izin' },
    { st: 'sakit',       label: 'S', title: 'Sakit',               activeClass: 'abs-btn-active-sakit' },
    { st: 'dispensasi',  label: 'D', title: 'Dispensasi',          activeClass: 'abs-btn-active-dispensasi' }
];

function markAllPresent() {
    _absentMap = {};
    document.querySelectorAll('.absent-btn').forEach(b => {
        b.className = 'w-7 h-7 rounded-lg border text-xs font-bold transition-colors absent-btn bg-gray-50 border-gray-200 text-gray-400 hover:border-gray-400';
    });
    renderAbsentInputs();
}

function loadStudents(classId) {
    const wrap = document.getElementById('student-list-wrap');
    const dateInput = document.querySelector('input[name="date"]');
    const dateVal = dateInput ? dateInput.value : '';

    if (!classId) {
        wrap.innerHTML = '<p class="text-xs text-gray-400">Pilih kelas terlebih dahulu.</p>';
        _absentMap = {};
        renderAbsentInputs();
        return;
    }
    wrap.innerHTML = '<p class="text-xs text-gray-400">Memuat siswa & data absen pagi...</p>';
    _absentMap = {};

    fetch(AJAX_URL + '?class_id=' + classId + '&date=' + dateVal)
        .then(r => r.json())
        .then(students => {
            if (!students.length) {
                wrap.innerHTML = '<p class="text-xs text-gray-400">Tidak ada siswa di kelas ini.</p>';
                return;
            }
            let html = '<div class="space-y-1.5">';
            students.forEach(s => {
                const sug = s.suggested_status;
                if (sug && sug !== 'hadir') {
                    _absentMap[s.id] = (sug === 'alpa') ? 'tidak_hadir' : sug;
                }

                const morningBadgeBg = (s.morning_status && s.morning_status !== 'hadir') 
                    ? 'bg-amber-50 text-amber-700 border-amber-200 font-bold' 
                    : 'bg-gray-50 text-gray-400 border-gray-100';

                html += `
                <div class="flex items-center gap-2 py-1.5 border-b border-gray-50 last:border-0" data-student-id="${s.id}">
                    <div class="flex-1 min-w-0">
                        <span class="text-sm font-medium text-gray-700 break-words leading-tight block mb-0.5">${s.name}${s.nis ? ' <span class="text-gray-400 text-xs">('+s.nis+')</span>' : ''}</span>
                        <span class="text-[10px] px-1.5 py-0.5 rounded border ${morningBadgeBg} inline-block">
                            Pagi: ${s.morning_status_label}
                        </span>
                    </div>
                    <div class="flex gap-1 shrink-0">
                        ${STATUS_ITEMS.map(item => {
                            const isSelected = _absentMap[s.id] === item.st || (_absentMap[s.id] === 'tidak_hadir' && item.st === 'alpa');
                            return `<button type="button" onclick="toggleAbsent(${s.id},'${item.st}',this)"
                                data-status="${item.st}"
                                title="${item.title}"
                                class="w-7 h-7 rounded-lg border text-xs font-bold transition-colors absent-btn
                                    ${isSelected ? item.activeClass : 'bg-gray-50 border-gray-200 text-gray-400 hover:border-gray-400'}">
                                ${item.label}
                            </button>`;
                        }).join('')}
                    </div>
                </div>`;
            });
            html += '</div>';
            wrap.innerHTML = html;
            renderAbsentInputs();
        })
        .catch(() => {
            wrap.innerHTML = '<p class="text-xs text-red-500">Gagal memuat siswa.</p>';
        });
}

function toggleAbsent(studentId, status, btn) {
    const row = btn.closest('[data-student-id]');
    const btns = row.querySelectorAll('.absent-btn');
    const currentSaved = _absentMap[studentId];
    const isAlreadySelected = (currentSaved === status || (status === 'alpa' && currentSaved === 'tidak_hadir') || (status === 'tidak_hadir' && currentSaved === 'alpa'));

    if (isAlreadySelected) {
        delete _absentMap[studentId];
        btns.forEach(b => {
            b.className = 'w-7 h-7 rounded-lg border text-xs font-bold transition-colors absent-btn bg-gray-50 border-gray-200 text-gray-400 hover:border-gray-400';
        });
    } else {
        _absentMap[studentId] = (status === 'alpa') ? 'tidak_hadir' : status;
        btns.forEach(b => {
            const s = b.dataset.status;
            const item = STATUS_ITEMS.find(it => it.st === s);
            if (s === status && item) {
                b.className = `w-7 h-7 rounded-lg border text-xs font-bold transition-colors absent-btn ${item.activeClass}`;
            } else {
                b.className = 'w-7 h-7 rounded-lg border text-xs font-bold transition-colors absent-btn bg-gray-50 border-gray-200 text-gray-400 hover:border-gray-400';
            }
        });
    }
    renderAbsentInputs();
}

function renderAbsentInputs() {
    const container = document.getElementById('absent-hidden-inputs');
    const badge     = document.getElementById('absent-count-badge');
    container.innerHTML = '';
    const entries = Object.entries(_absentMap);
    entries.forEach(([sid, status], i) => {
        container.innerHTML += `
            <input type="hidden" name="absent_students[${i}][student_id]" value="${sid}">
            <input type="hidden" name="absent_students[${i}][status]" value="${status}">`;
    });
        container.innerHTML += `
            <input type="hidden" name="absent_students[${i}][student_id]" value="${sid}">
            <input type="hidden" name="absent_students[${i}][status]" value="${status}">`;
    });
    if (entries.length > 0) {
        badge.textContent = entries.length + ' siswa';
        badge.classList.remove('hidden');
    } else {
        badge.classList.add('hidden');
    }
}

const _todaySchedules = @json($todaySchedules);
const _prePeriod       = @json($prePeriod);

function getSelectedClassGrade() {
    const classSelect = document.getElementById('class-select');
    if (!classSelect || !classSelect.value) return '';
    const selectedOpt = classSelect.options[classSelect.selectedIndex];
    return selectedOpt ? (selectedOpt.dataset.grade || '') : '';
}

function onClassChange(classId) {
    loadStudents(classId);

    if (classId && _todaySchedules[classId]) {
        const sch = _todaySchedules[classId];
        const subjSelect = document.getElementById('subject-select');
        if (subjSelect && sch.subject_id) {
            subjSelect.value = sch.subject_id;
        }
    }

    const subjSelect = document.getElementById('subject-select');
    const classGrade = getSelectedClassGrade();
    filterTpBySubject(subjSelect ? subjSelect.value : '', classGrade);
}

function filterTpBySubject(subjectId, classGrade) {
    const tpSelect = document.getElementById('tp-select');
    if (!tpSelect) return;

    if (classGrade === undefined) {
        classGrade = getSelectedClassGrade();
    }

    const options = tpSelect.querySelectorAll('option[data-subject-id]');

    options.forEach(opt => {
        const optSubject = opt.dataset.subjectId;
        const optGrade   = opt.dataset.gradeLevel;
        const optIsOwn   = opt.dataset.isOwn === '1';

        const matchSubject = optIsOwn || !subjectId || optSubject === '' || optSubject === subjectId;
        const matchGrade   = !classGrade || optGrade === '' || optGrade === classGrade;

        const show = matchSubject && matchGrade;
        opt.style.display = show ? '' : 'none';
        opt.disabled = !show;
        opt.hidden = !show;
    });

    if (tpSelect.value) {
        const selected = tpSelect.querySelector('option[value="' + tpSelect.value + '"]');
        if (selected && (selected.style.display === 'none' || selected.disabled)) {
            tpSelect.value = '';
        }
    }
}

function selectPeriod(p) {
    _selectedPeriod = (_selectedPeriod === p) ? null : p;
    document.getElementById('period-input').value = _selectedPeriod || '';
    document.querySelectorAll('.period-btn').forEach(b => {
        const active = parseInt(b.dataset.period) === _selectedPeriod;
        b.classList.toggle('bg-blue-600', active);
        b.classList.toggle('border-blue-600', active);
        b.classList.toggle('text-white', active);
        b.classList.toggle('bg-gray-50', !active);
        b.classList.toggle('border-gray-200', !active);
        b.classList.toggle('text-gray-700', !active);
    });
    const wrap = document.getElementById('period-count-wrap');
    if (_selectedPeriod) {
        wrap.classList.remove('hidden');
        selectPeriodCount(1);
    } else {
        wrap.classList.add('hidden');
        document.getElementById('period-end-input').value = '';
        _periodCount = 1;
    }
    updatePeriodCountLabels();
}

function selectPeriodCount(c) {
    _periodCount = c;
    const end = _selectedPeriod ? _selectedPeriod + c - 1 : '';
    document.getElementById('period-end-input').value = end > 12 ? 12 : end;
    document.querySelectorAll('.period-count-btn').forEach(b => {
        const active = parseInt(b.dataset.count) === c;
        b.classList.toggle('bg-blue-600', active);
        b.classList.toggle('border-blue-600', active);
        b.classList.toggle('text-white', active);
        b.classList.toggle('bg-gray-50', !active);
        b.classList.toggle('border-gray-200', !active);
        b.classList.toggle('text-gray-700', !active);
    });
    updatePeriodCountLabels();
}

function updatePeriodCountLabels() {
    if (!_selectedPeriod) return;
    document.querySelectorAll('.period-count-btn').forEach(b => {
        const c   = parseInt(b.dataset.count);
        const end = _selectedPeriod + c - 1;
        b.textContent = c === 1
            ? 'Jam ' + _selectedPeriod
            : 'Jam ' + _selectedPeriod + '–' + Math.min(end, 12);
    });
}

// Auto-load students and pre-select period if class was pre-selected
document.addEventListener('DOMContentLoaded', () => {
    const sel = document.getElementById('class-select');
    if (sel && sel.value) {
        loadStudents(sel.value);
        if (_todaySchedules[sel.value] && !_selectedPeriod) {
            onClassChange(sel.value);
        }
    }
    if (_prePeriod && !_selectedPeriod) {
        selectPeriod(parseInt(_prePeriod));
    }

    // Filter TP saat subject berubah secara manual
    const subjSel = document.getElementById('subject-select');
    if (subjSel) {
        subjSel.addEventListener('change', () => {
            filterTpBySubject(subjSel.value);
        });
    }

    // Terapkan filter awal jika sudah ada subject terpilih (misal dari old() setelah error)
    const initSubject = document.getElementById('subject-select')?.value || '';
    filterTpBySubject(initSubject);
});
</script>
@endsection
