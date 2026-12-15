{{-- Partial: Mode Edit Kehadiran Khusus Tampilan Cetak (Client-Side Only — Data Asli Database Tidak Berubah) --}}
<style>
.btn-edit-mode {
    background: #f59e0b;
    color: #fff;
    padding: 8px 14px;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    border: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.btn-edit-mode:hover { background: #d97706; }
.btn-edit-mode.active { background: #0f766e; }

.edit-banner {
    display: none;
    max-width: 100%;
    margin: 0 auto 12px;
    padding: 10px 14px;
    border-radius: 8px;
    background: #fffbeb;
    border: 1.5px solid #f59e0b;
    font-family: system-ui, -apple-system, sans-serif;
    font-size: 12.5px;
    color: #78350f;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
}
.edit-banner.show { display: flex; }
.edit-banner-actions { display: flex; flex-wrap: wrap; gap: 6px; }
.edit-banner-btn {
    padding: 5px 11px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 700;
    border: 1px solid transparent;
    cursor: pointer;
}
.edit-banner-btn.green { background: #16a34a; color: #fff; }
.edit-banner-btn.green:hover { background: #15803d; }
.edit-banner-btn.slate { background: #fff; color: #334155; border-color: #cbd5e1; }
.edit-banner-btn.slate:hover { background: #f1f5f9; }
.edit-banner-btn.dark { background: #1e293b; color: #fff; }

.absen-entry { display: inline-block; margin-bottom: 2px; }
.absen-edit-controls {
    display: none;
    margin-left: 4px;
    font-family: system-ui, sans-serif;
}
body.print-edit-mode .absen-edit-controls { display: inline-flex; align-items: center; gap: 3px; }
.mini-edit-btn {
    font-size: 9.5px;
    font-weight: 700;
    padding: 1px 5px;
    border-radius: 4px;
    border: 1px solid #cbd5e1;
    background: #fff;
    color: #0f172a;
    cursor: pointer;
}
.mini-edit-btn.hadir { background: #dcfce7; border-color: #86efac; color: #166534; }
.mini-edit-btn.hadir:hover { background: #bbf7d0; }
.mini-edit-select {
    font-size: 9.5px;
    font-weight: 700;
    padding: 1px 2px;
    border-radius: 4px;
    border: 1px solid #cbd5e1;
    background: #fff;
    cursor: pointer;
}

body.print-edit-mode td[data-day-cell="1"] {
    cursor: pointer;
    outline: 1px dashed #94a3b8;
    transition: background-color 0.15s;
}
body.print-edit-mode td[data-day-cell="1"]:hover {
    background-color: #dbeafe !important;
}

/* Modal Konfirmasi Alpha */
.alpha-modal-backdrop {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.55);
    z-index: 9999;
    align-items: center;
    justify-content: center;
    padding: 16px;
    font-family: system-ui, -apple-system, sans-serif;
}
.alpha-modal-backdrop.show { display: flex; }
.alpha-modal {
    background: #fff;
    border-radius: 14px;
    max-width: 460px;
    width: 100%;
    padding: 20px 22px;
    box-shadow: 0 20px 45px rgba(15, 23, 42, 0.28);
    border: 1px solid #e2e8f0;
}
.alpha-modal h3 {
    margin: 0 0 8px;
    font-size: 16px;
    color: #991b1b;
    display: flex;
    align-items: center;
    gap: 8px;
}
.alpha-modal p {
    margin: 0 0 12px;
    font-size: 13px;
    color: #334155;
    line-height: 1.5;
}
.alpha-modal-note {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 8px 10px;
    font-size: 11.5px;
    color: #475569;
    margin-bottom: 16px;
}
.alpha-modal-actions {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.alpha-modal-btn {
    width: 100%;
    padding: 9px 14px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    border: 1px solid transparent;
    text-align: center;
}
.alpha-modal-btn.amber { background: #f59e0b; color: #fff; }
.alpha-modal-btn.amber:hover { background: #d97706; }
.alpha-modal-btn.green { background: #16a34a; color: #fff; }
.alpha-modal-btn.green:hover { background: #15803d; }
.alpha-modal-btn.blue  { background: #2563eb; color: #fff; }
.alpha-modal-btn.blue:hover  { background: #1d4ed8; }
.alpha-modal-btn.ghost { background: #fff; color: #475569; border-color: #cbd5e1; }
.alpha-modal-btn.ghost:hover { background: #f1f5f9; }

@media print {
    .edit-banner,
    .alpha-modal-backdrop,
    .absen-edit-controls,
    .btn-edit-mode {
        display: none !important;
    }
    body.print-edit-mode td[data-day-cell="1"] {
        outline: none !important;
    }
}
</style>

{{-- Banner Mode Edit (Hanya Layar) --}}
<div id="print-edit-banner" class="edit-banner no-print">
    <div>
        <strong>✏️ Mode Edit Kehadiran Cetak Aktif</strong> —
        <span>Perubahan <u>hanya untuk tampilan cetak saat ini</u>, data asli di database tidak berubah.</span>
    </div>
    <div class="edit-banner-actions">
        <button type="button" class="edit-banner-btn green" onclick="convertAllAlphaToHadir()">
            ✅ Ubah Semua Alpha (A) → Hadir
        </button>
        <button type="button" class="edit-banner-btn slate" onclick="window.location.reload()">
            ↺ Reset ke Data Asli
        </button>
        <button type="button" class="edit-banner-btn dark" onclick="togglePrintEditMode(false)">
            Selesai Edit
        </button>
    </div>
</div>

{{-- Modal Konfirmasi Sebelum Print Jika Masih Ada Alpha (A) --}}
<div id="alpha-confirm-modal" class="alpha-modal-backdrop no-print" role="dialog" aria-modal="true">
    <div class="alpha-modal">
        <h3>⚠️ Masih Terdapat <span id="alpha-modal-count">0</span> Catatan Alpha (A)</h3>
        <p>
            Pada daftar hadir yang akan dicetak masih ditemukan siswa berstatus <strong>Alpha (A)</strong>.
            Apakah Anda masih ingin mencetak dengan status Alpha tersebut, atau ingin memperbaiki daftar kehadiran terlebih dahulu?
        </p>
        <div class="alpha-modal-note">
            🔒 <strong>Catatan:</strong> Perbaikan kehadiran dari halaman cetak ini <strong>hanya mengubah tampilan cetakan saat ini saja</strong>. Data kehadiran nyata di database SIMAK tetap utuh dan tidak berubah.
        </div>
        <div class="alpha-modal-actions">
            <button type="button" class="alpha-modal-btn amber" onclick="closeAlphaModal(); togglePrintEditMode(true);">
                ✏️ Perbaiki Kehadiran Dulu (Mode Edit)
            </button>
            <button type="button" class="alpha-modal-btn green" onclick="convertAllAlphaToHadir(); closeAlphaModal(); doActualPrint();">
                ✅ Ubah Semua Alpha → Hadir &amp; Langsung Cetak
            </button>
            <button type="button" class="alpha-modal-btn blue" onclick="closeAlphaModal(); doActualPrint();">
                🖨️ Tetap Cetak (Dengan Alpha)
            </button>
            <button type="button" class="alpha-modal-btn ghost" onclick="closeAlphaModal();">
                Batal
            </button>
        </div>
    </div>
</div>

<script>
(function () {
    const MODE = @json($editorMode ?? 'journal'); // 'journal' | 'matrix'

    window.togglePrintEditMode = function (forceState) {
        const isActive = typeof forceState === 'boolean'
            ? forceState
            : !document.body.classList.contains('print-edit-mode');
        document.body.classList.toggle('print-edit-mode', isActive);
        const banner = document.getElementById('print-edit-banner');
        if (banner) banner.classList.toggle('show', isActive);
        const btn = document.getElementById('btn-toggle-edit-mode');
        if (btn) {
            btn.classList.toggle('active', isActive);
            btn.textContent = isActive ? '✅ Selesai Edit Kehadiran' : '✏️ Edit Kehadiran (Cetak Saja)';
        }
    };

    function countAlphaEntries() {
        if (MODE === 'matrix') {
            return document.querySelectorAll('td[data-day-cell="1"][data-status="A"]').length;
        }
        return document.querySelectorAll('.absen-entry[data-status="A"]').length;
    }

    window.handleSmartPrint = function () {
        const alphaCount = countAlphaEntries();
        if (alphaCount > 0) {
            const cntEl = document.getElementById('alpha-modal-count');
            if (cntEl) cntEl.textContent = String(alphaCount);
            const modal = document.getElementById('alpha-confirm-modal');
            if (modal) modal.classList.add('show');
            return;
        }
        window.doActualPrint();
    };

    window.closeAlphaModal = function () {
        const modal = document.getElementById('alpha-confirm-modal');
        if (modal) modal.classList.remove('show');
    };

    window.doActualPrint = function () {
        const wasEdit = document.body.classList.contains('print-edit-mode');
        if (wasEdit) document.body.classList.remove('print-edit-mode');
        setTimeout(function () {
            window.print();
            if (wasEdit) document.body.classList.add('print-edit-mode');
        }, 60);
    };

    // ── Mode 'journal' (print.blade.php & print_weekly.blade.php) ─────────
    function refreshJournalSummaryAndCell(cell) {
        if (cell) {
            const remaining = cell.querySelectorAll('.absen-entry').length;
            const emptyHint = cell.querySelector('.hadir-semua-hint');
            if (remaining === 0) {
                if (!emptyHint) {
                    const span = document.createElement('span');
                    span.className = 'hadir-semua-hint';
                    span.style.cssText = 'color:#666;font-style:italic';
                    span.textContent = 'Hadir semua';
                    cell.appendChild(span);
                }
            } else if (emptyHint) {
                emptyHint.remove();
            }
        }
        const totalEl = document.getElementById('print-total-absen');
        if (totalEl) {
            totalEl.textContent = String(document.querySelectorAll('.absen-entry').length);
        }
    }

    window.markAbsenceAsHadir = function (btn) {
        const entry = btn.closest('.absen-entry');
        if (!entry) return;
        const cell = entry.closest('td');
        const nextBr = entry.nextElementSibling;
        entry.remove();
        if (nextBr && nextBr.tagName === 'BR') nextBr.remove();
        refreshJournalSummaryAndCell(cell);
    };

    window.changeAbsenceStatus = function (selectEl) {
        const entry = selectEl.closest('.absen-entry');
        if (!entry) return;
        const newCode = selectEl.value;
        entry.setAttribute('data-status', newCode);
        const badge = entry.querySelector('.absen-badge');
        if (badge) {
            badge.textContent = newCode;
            badge.className = 'absen-badge ' + ({
                A: 'absen-a',
                I: 'absen-i',
                S: 'absen-s',
                D: 'absen-d',
            }[newCode] || '');
        }
    };

    // ── Mode 'matrix' (print_weekly_attendance.blade.php) ─────────────────
    const MATRIX_CYCLE = ['H', 'S', 'I', 'A', 'D'];

    function recalcMatrixRow(tr) {
        if (!tr) return;
        const counts = { S: 0, I: 0, A: 0, D: 0 };
        tr.querySelectorAll('td[data-day-cell="1"]').forEach(function (td) {
            const st = td.getAttribute('data-status');
            if (counts[st] !== undefined) counts[st]++;
        });
        ['S', 'I', 'A', 'D'].forEach(function (k) {
            const statCell = tr.querySelector('td[data-stat-col="' + k + '"]');
            if (statCell) statCell.textContent = counts[k] > 0 ? String(counts[k]) : '-';
        });
    }

    function setMatrixCellStatus(td, newSt) {
        td.setAttribute('data-status', newSt);
        const span = td.querySelector('.badge-st');
        if (span) {
            span.textContent = newSt;
            span.className = 'badge-st st-' + newSt;
        }
        recalcMatrixRow(td.closest('tr'));
    }

    window.onMatrixCellClick = function (td) {
        if (!document.body.classList.contains('print-edit-mode')) return;
        const cur = td.getAttribute('data-status') || '—';
        if (cur === 'L' || cur === '—') {
            setMatrixCellStatus(td, 'H');
            return;
        }
        const idx = MATRIX_CYCLE.indexOf(cur);
        const next = MATRIX_CYCLE[(idx + 1) % MATRIX_CYCLE.length];
        setMatrixCellStatus(td, next);
    };

    window.convertAllAlphaToHadir = function () {
        if (MODE === 'matrix') {
            document.querySelectorAll('td[data-day-cell="1"][data-status="A"]').forEach(function (td) {
                setMatrixCellStatus(td, 'H');
            });
            return;
        }
        const entries = Array.from(document.querySelectorAll('.absen-entry[data-status="A"]'));
        const touchedCells = new Set();
        entries.forEach(function (entry) {
            const cell = entry.closest('td');
            if (cell) touchedCells.add(cell);
            const nextBr = entry.nextElementSibling;
            entry.remove();
            if (nextBr && nextBr.tagName === 'BR') nextBr.remove();
        });
        touchedCells.forEach(function (cell) {
            refreshJournalSummaryAndCell(cell);
        });
    };
})();
</script>
