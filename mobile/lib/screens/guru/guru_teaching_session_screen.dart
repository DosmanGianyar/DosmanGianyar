import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';
import '../../models/guru_models.dart';
import '../../providers/auth_provider.dart';
import '../../services/api_client.dart';
import '../../services/guru_service.dart';
import '../../theme/app_colors.dart';
import 'widgets/guru_widgets.dart';
import 'guru_tp_screen.dart';
import 'guru_class_activity_recap_screen.dart';

class GuruTeachingSessionScreen extends StatefulWidget {
  final int? initialClassId;
  final int? initialSubjectId;
  final int? initialPeriod;
  final List<int>? initialPeriods;

  const GuruTeachingSessionScreen({
    super.key,
    this.initialClassId,
    this.initialSubjectId,
    this.initialPeriod,
    this.initialPeriods,
  });

  @override
  State<GuruTeachingSessionScreen> createState() => _GuruTeachingSessionScreenState();
}

class _GuruTeachingSessionScreenState extends State<GuruTeachingSessionScreen>
    with SingleTickerProviderStateMixin {
  late final TabController _tabCtrl;

  @override
  void initState() {
    super.initState();
    _tabCtrl = TabController(length: 2, vsync: this);
  }

  @override
  void dispose() {
    _tabCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.slate100,
      appBar: AppBar(
        title: const Text('Jurnal & Absensi Mengajar'),
        actions: [
          TextButton.icon(
            onPressed: () => Navigator.push(
              context,
              MaterialPageRoute(
                builder: (_) => GuruClassActivityRecapScreen(
                  initialClassId: widget.initialClassId,
                  initialSubjectId: widget.initialSubjectId,
                ),
              ),
            ),
            icon: const Icon(Icons.fact_check_outlined, size: 18, color: Colors.white),
            label: const Text(
              'Rekap ✓/✗',
              style: TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700),
            ),
          ),
        ],
        bottom: TabBar(
          controller: _tabCtrl,
          tabs: const [
            Tab(text: 'Buat Jurnal & Absensi'),
            Tab(text: 'Riwayat'),
          ],
          labelColor: AppColors.blue600,
          indicatorColor: AppColors.blue600,
          unselectedLabelColor: AppColors.gray400,
        ),
      ),
      body: TabBarView(
        controller: _tabCtrl,
        children: [
          _CreateSessionTab(
            initialClassId: widget.initialClassId,
            initialSubjectId: widget.initialSubjectId,
            initialPeriod: widget.initialPeriod,
            initialPeriods: widget.initialPeriods,
            onSuccess: () => _tabCtrl.animateTo(1),
          ),
          const _HistoryTab(),
        ],
      ),
    );
  }
}

// ─── Tab: Buat Jurnal & Absensi (Terpadu) ───────────────────────────────────

class _CreateSessionTab extends StatefulWidget {
  final int? initialClassId;
  final int? initialSubjectId;
  final int? initialPeriod;
  final List<int>? initialPeriods;
  final VoidCallback? onSuccess;

  const _CreateSessionTab({
    this.initialClassId,
    this.initialSubjectId,
    this.initialPeriod,
    this.initialPeriods,
    this.onSuccess,
  });

  @override
  State<_CreateSessionTab> createState() => _CreateSessionTabState();
}

class _CreateSessionTabState extends State<_CreateSessionTab> {
  Map<String, dynamic>? _classesData;
  bool _loadingClasses = true;

  int?      _selectedClassId;
  int?      _selectedSubjectId;
  final Set<int> _selectedPeriods = {};

  List<Map<String, dynamic>> _occupiedPeriods = [];
  bool _loadingOccupied = false;

  // Form Jurnal Mengajar
  TujuanPembelajaran? _selectedTp;
  final _materiCtrl = TextEditingController();
  final _aktivCtrl  = TextEditingController();
  final _notesCtrl  = TextEditingController();
  final List<XFile> _selectedPhotos = [];
  final ImagePicker _photoPicker = ImagePicker();

  Future<void> _pickCreatePhoto(ImageSource source) async {
    if (_selectedPhotos.length >= 2) {
      _showSnack('Maksimal 2 foto pembelajaran per jurnal', AppColors.orange500);
      return;
    }
    try {
      final picked = await _photoPicker.pickImage(
        source: source,
        imageQuality: 80,
        maxWidth: 1600,
      );
      if (picked != null && mounted) {
        setState(() => _selectedPhotos.add(picked));
      }
    } catch (e) {
      if (mounted) _showSnack('Gagal mengambil foto: $e', AppColors.red500);
    }
  }

  List<SessionStudentRow> _students = [];
  bool _loadingStudents = false;

  final _dateCtrl = TextEditingController();
  DateTime _selectedDate = DateTime.now();

  bool _submitting = false;

  @override
  void initState() {
    super.initState();
    _dateCtrl.text = DateFormat('yyyy-MM-dd').format(_selectedDate);
    if (widget.initialClassId != null) {
      _selectedClassId = widget.initialClassId;
    }
    if (widget.initialSubjectId != null) {
      _selectedSubjectId = widget.initialSubjectId;
    }
    if (widget.initialPeriods != null && widget.initialPeriods!.isNotEmpty) {
      _selectedPeriods.addAll(widget.initialPeriods!);
    } else if (widget.initialPeriod != null) {
      _selectedPeriods.add(widget.initialPeriod!);
    }
    _loadClasses();
    if (_selectedClassId != null) {
      _loadStudents(_selectedClassId!);
      _loadOccupiedPeriods();
    }
  }

  @override
  void dispose() {
    _dateCtrl.dispose();
    _materiCtrl.dispose();
    _aktivCtrl.dispose();
    _notesCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadClasses() async {
    try {
      final data = await GuruService.getTeachingClasses();
      if (mounted) {
        setState(() {
          _classesData = data;
          _loadingClasses = false;
          if (_selectedClassId != null && _selectedSubjectId == null) {
            final teachingClasses = (_classesData?['teaching_classes'] as List<dynamic>? ?? [])
                .cast<Map<String, dynamic>>();
            final matching = teachingClasses.firstWhere(
              (c) => c['id'] == _selectedClassId,
              orElse: () => {},
            );
            if (matching.isNotEmpty && matching['subject_id'] != null) {
              _selectedSubjectId = matching['subject_id'] as int?;
            }
          }
        });
      }
    } catch (_) {
      if (mounted) setState(() => _loadingClasses = false);
    }
  }

  Future<void> _loadOccupiedPeriods() async {
    if (_selectedClassId == null) return;
    setState(() => _loadingOccupied = true);
    try {
      final occupied = await GuruService.getOccupiedPeriods(
        classId: _selectedClassId!,
        date: DateFormat('yyyy-MM-dd').format(_selectedDate),
      );
      if (mounted) {
        setState(() {
          _occupiedPeriods = occupied;
          _loadingOccupied = false;
          // Hapus pilihan jam yang sudah diisi oleh guru lain
          _selectedPeriods.removeWhere((p) {
            final occ = _occupiedPeriods.firstWhere((o) => o['period'] == p, orElse: () => {});
            return occ.isNotEmpty && occ['is_self'] == false;
          });
        });
      }
    } catch (_) {
      if (mounted) setState(() => _loadingOccupied = false);
    }
  }

  Future<void> _loadStudents(int classId) async {
    setState(() { _loadingStudents = true; _students = []; });
    try {
      final dateStr = DateFormat('yyyy-MM-dd').format(_selectedDate);
      final list = await GuruService.getSessionClassStudents(classId, date: dateStr);
      if (mounted) {
        setState(() {
          _students = list.map((s) {
            final mStatus = s.morningStatus;
            String initialStatus;
            if (mStatus == 'hadir' || mStatus == 'terlambat' || mStatus == 'lupa_absen') {
              initialStatus = 'hadir';
            } else if (mStatus == 'sakit') {
              initialStatus = 'sakit';
            } else if (mStatus == 'izin') {
              initialStatus = 'izin';
            } else if (mStatus == 'dispensasi') {
              initialStatus = 'dispensasi';
            } else {
              // 'belum_absen', 'alpa', or null -> Default to Alpha / tidak_hadir
              initialStatus = 'tidak_hadir';
            }

            return SessionStudentRow(
              studentId:          s.id,
              name:               s.name,
              nis:                s.nis,
              status:             initialStatus,
              morningStatus:      s.morningStatus,
              morningStatusLabel: s.morningStatusLabel,
              viaLupaAbsen:       s.viaLupaAbsen,
            );
          }).toList();
          _loadingStudents = false;
        });
      }
    } catch (_) {
      if (mounted) setState(() => _loadingStudents = false);
    }
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context:     context,
      initialDate: _selectedDate,
      firstDate:   DateTime.now().subtract(const Duration(days: 90)),
      lastDate:    DateTime.now(),
    );
    if (picked != null) {
      setState(() {
        _selectedDate = picked;
        _dateCtrl.text = DateFormat('yyyy-MM-dd').format(picked);
      });
      if (_selectedClassId != null) {
        _loadOccupiedPeriods();
        _loadStudents(_selectedClassId!);
      }
    }
  }

  Future<void> _pickTp() async {
    final result = await showModalBottomSheet<TujuanPembelajaran>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => TpPickerSheet(
        currentTpId: _selectedTp?.id,
        subjectId: _selectedSubjectId,
      ),
    );
    if (result != null && mounted) setState(() => _selectedTp = result);
  }

  Future<void> _submit() async {
    if (_selectedClassId == null) {
      _showSnack('Pilih kelas terlebih dahulu', AppColors.orange500); return;
    }
    if (_selectedPeriods.isEmpty) {
      _showSnack('Pilih minimal satu jam ke-berapa', AppColors.orange500); return;
    }
    if (_materiCtrl.text.trim().isEmpty) {
      _showSnack('Isi materi pembelajaran', AppColors.orange500); return;
    }
    if (_aktivCtrl.text.trim().isEmpty) {
      _showSnack('Isi aktivitas pembelajaran', AppColors.orange500); return;
    }
    if (_students.isEmpty) {
      _showSnack('Tidak ada siswa pada kelas ini', AppColors.orange500); return;
    }

    setState(() => _submitting = true);
    try {
      final sortedPeriods = _selectedPeriods.toList()..sort();
      final dateStr = DateFormat('yyyy-MM-dd').format(_selectedDate);

      // 1. Simpan Absensi Sesi Mengajar
      await GuruService.createTeachingSession(
        classId:     _selectedClassId!,
        subjectId:   _selectedSubjectId,
        date:        dateStr,
        periods:     sortedPeriods,
        attendances: _students.map((s) => {
          'student_id':       s.studentId,
          'status':           s.status,
          'active_marks':     s.activeMarks,
          'disruptive_marks': s.disruptiveMarks,
        }).toList(),
      );

      // 2. Simpan Jurnal Mengajar (dengan daftar siswa tidak hadir)
      final absentList = _students
          .where((s) => s.status != 'hadir')
          .map((s) => <String, dynamic>{
            'student_id': s.studentId,
            'status':     s.status,
          })
          .toList();

      await GuruService.createJournal(
        classId:            _selectedClassId!,
        subjectId:          _selectedSubjectId,
        date:               dateStr,
        period:             sortedPeriods.first,
        periodEnd:          sortedPeriods.length > 1 ? sortedPeriods.last : null,
        tpId:               _selectedTp?.id,
        learningObjectives: _selectedTp != null ? '[${_selectedTp!.code ?? ''}] ${_selectedTp!.description}' : null,
        material:           _materiCtrl.text.trim(),
        activity:           _aktivCtrl.text.trim(),
        notes:              _notesCtrl.text.trim().isNotEmpty ? _notesCtrl.text.trim() : null,
        absentStudents:     absentList.isNotEmpty ? absentList : null,
        photoPaths:         _selectedPhotos.isNotEmpty ? _selectedPhotos.map((e) => e.path).toList() : null,
      );

      if (mounted) {
        _showSnack('Jurnal & Absensi Mengajar berhasil disimpan!', AppColors.emerald600);
        setState(() {
          _selectedPeriods.clear();
          _materiCtrl.clear();
          _aktivCtrl.clear();
          _notesCtrl.clear();
          _selectedPhotos.clear();
          _selectedTp = null;
        });
        _loadOccupiedPeriods();
        widget.onSuccess?.call();
      }
    } catch (e) {
      if (mounted) _showSnack(e.toString(), AppColors.red500);
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  void _showSnack(String msg, Color color) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(
      content: Text(msg),
      backgroundColor: color,
      behavior: SnackBarBehavior.floating,
    ));
  }

  @override
  Widget build(BuildContext context) {
    if (_loadingClasses) return const Center(child: CircularProgressIndicator());

    final teachingClasses = (_classesData?['teaching_classes'] as List<dynamic>? ?? [])
        .cast<Map<String, dynamic>>();
    final homeroom = _classesData?['homeroom_class'] as Map<String, dynamic>?;

    return SingleChildScrollView(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // ── Tanggal ────────────────────────────────────────────────
          _label('Tanggal'),
          const SizedBox(height: 8),
          GestureDetector(
            onTap: _pickDate,
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
              decoration: BoxDecoration(
                color: AppColors.white,
                borderRadius: BorderRadius.circular(10),
                border: Border.all(color: AppColors.gray200),
              ),
              child: Row(
                children: [
                  const Icon(Icons.calendar_today_rounded, size: 16, color: AppColors.gray400),
                  const SizedBox(width: 10),
                  Text(
                    DateFormat('EEEE, d MMMM y', 'id_ID').format(_selectedDate),
                    style: const TextStyle(fontSize: 13, color: AppColors.gray700),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 16),

          // ── Pilih Kelas (Dropdown) ──────────────────────────────────
          _label('Kelas'),
          const SizedBox(height: 8),
          _buildClassDropdown(homeroom, teachingClasses),
          const SizedBox(height: 16),

          // ── Pilih Jam (Multi-select) ────────────────────────────────
          Row(
            children: [
              _label('Jam Ke-'),
              if (_selectedPeriods.isNotEmpty) ...[
                const SizedBox(width: 8),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                  decoration: BoxDecoration(
                    color: AppColors.blue600,
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Text(
                    '${_selectedPeriods.length} jam dipilih',
                    style: const TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: Colors.white),
                  ),
                ),
              ],
            ],
          ),
          const SizedBox(height: 8),
          _buildPeriodGrid(),
          const SizedBox(height: 20),

          // ── Absensi Siswa (Daftar Siswa) ───────────────────────────
          if (_loadingStudents)
            const Center(child: Padding(padding: EdgeInsets.all(24), child: CircularProgressIndicator()))
          else if (_students.isNotEmpty) ...[
            Row(
              children: [
                _label('Absensi Siswa (${_students.length})'),
                const Spacer(),
                _QuickMarkButton(
                  label: 'Semua Hadir',
                  onTap: () => setState(() {
                    for (final s in _students) { s.status = 'hadir'; }
                  }),
                ),
              ],
            ),
            const SizedBox(height: 8),
            Container(
              decoration: BoxDecoration(
                color: AppColors.white,
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: AppColors.gray100),
              ),
              child: ListView.separated(
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                itemCount: _students.length,
                separatorBuilder: (_, __) => const Divider(height: 1, color: AppColors.gray100),
                itemBuilder: (_, i) => _StudentAttRow(
                  student: _students[i],
                  onStatusChanged: (s) => setState(() => _students[i].status = s),
                  onActiveChanged: (v) => setState(() => _students[i].activeMarks = v),
                  onDisruptiveChanged: (v) => setState(() => _students[i].disruptiveMarks = v),
                ),
              ),
            ),
            const SizedBox(height: 12),

            // Summary chips
            _buildSummaryBar(),
            const SizedBox(height: 20),
          ],

          // ── Jurnal Mengajar (Pembelajaran) ─────────────────────────
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: AppColors.white,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: AppColors.gray200),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Row(
                  children: [
                    Icon(Icons.edit_note_rounded, color: AppColors.blue600, size: 20),
                    SizedBox(width: 8),
                    Text(
                      'Detail Jurnal Mengajar',
                      style: TextStyle(fontSize: 14, fontWeight: FontWeight.bold, color: AppColors.gray800),
                    ),
                  ],
                ),
                const SizedBox(height: 12),

                // Tujuan Pembelajaran (TP)
                _label('Tujuan Pembelajaran (TP / Capaian)'),
                const SizedBox(height: 6),
                GestureDetector(
                  onTap: _pickTp,
                  child: Container(
                    width: double.infinity,
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                    decoration: BoxDecoration(
                      color: _selectedTp != null ? AppColors.blue50 : AppColors.gray50,
                      borderRadius: BorderRadius.circular(8),
                      border: Border.all(color: _selectedTp != null ? AppColors.blue200 : AppColors.gray200),
                    ),
                    child: _selectedTp != null
                        ? Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              if (_selectedTp!.code != null && _selectedTp!.code!.isNotEmpty)
                                Container(
                                  margin: const EdgeInsets.only(bottom: 4),
                                  padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                                  decoration: BoxDecoration(
                                    color: AppColors.blue200,
                                    borderRadius: BorderRadius.circular(4),
                                  ),
                                  child: Text(_selectedTp!.code!, style: const TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: AppColors.blue700)),
                                ),
                              Text(_selectedTp!.description, style: const TextStyle(fontSize: 12, color: AppColors.blue700)),
                            ],
                          )
                        : const Row(
                            children: [
                              Icon(Icons.checklist_rounded, size: 16, color: AppColors.gray400),
                              SizedBox(width: 8),
                              Text('Ketuk untuk memilih TP (opsional)', style: TextStyle(fontSize: 12, color: AppColors.gray400)),
                            ],
                          ),
                  ),
                ),
                const SizedBox(height: 12),

                // Materi Pembelajaran
                _label('Materi Pembelajaran *'),
                const SizedBox(height: 6),
                _buildTextField(_materiCtrl, 'Topik / bab / pembahasan yang diajarkan...'),
                const SizedBox(height: 12),

                // Aktivitas Pembelajaran
                _label('Aktivitas Pembelajaran *'),
                const SizedBox(height: 6),
                _buildTextField(_aktivCtrl, 'Metode, latihan soal, ceramah, praktikum...', maxLines: 2),
                const SizedBox(height: 12),

                // Catatan Tambahan
                _label('Catatan Tambahan (opsional)'),
                const SizedBox(height: 6),
                _buildTextField(_notesCtrl, 'Observasi kelas, kendala, dll...'),
              ],
            ),
          ),
          const SizedBox(height: 20),

          // Tombol Simpan
          if (_students.isNotEmpty) ...[
            // ── Foto Pembelajaran (Maks. 2 Foto, Opsional)
            Container(
              padding: const EdgeInsets.all(14),
              margin: const EdgeInsets.only(bottom: 14),
              decoration: BoxDecoration(
                color: AppColors.white,
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: AppColors.gray200),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      const Icon(Icons.photo_camera_rounded, size: 16, color: AppColors.blue600),
                      const SizedBox(width: 6),
                      const Expanded(
                        child: Text(
                          'Foto Pembelajaran (Opsional, Maks. 2)',
                          style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: AppColors.gray800),
                        ),
                      ),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                        decoration: BoxDecoration(
                          color: AppColors.blue50,
                          borderRadius: BorderRadius.circular(99),
                        ),
                        child: Text(
                          '${_selectedPhotos.length}/2',
                          style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: AppColors.blue600),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                  const Text(
                    'Lampirkan bukti foto kegiatan mengajar di kelas. Foto juga bisa ditambahkan menyusul di tab Riwayat.',
                    style: TextStyle(fontSize: 11.5, color: AppColors.gray500),
                  ),
                  if (_selectedPhotos.isNotEmpty) ...[
                    const SizedBox(height: 10),
                    Row(
                      children: List.generate(_selectedPhotos.length, (idx) {
                        final xfile = _selectedPhotos[idx];
                        return Expanded(
                          child: Padding(
                            padding: EdgeInsets.only(right: idx == 0 && _selectedPhotos.length == 2 ? 8 : 0),
                            child: Stack(
                              children: [
                                ClipRRect(
                                  borderRadius: BorderRadius.circular(10),
                                  child: Image.file(
                                    File(xfile.path),
                                    height: 110,
                                    width: double.infinity,
                                    fit: BoxFit.cover,
                                  ),
                                ),
                                Positioned(
                                  top: 6,
                                  right: 6,
                                  child: GestureDetector(
                                    onTap: () => setState(() => _selectedPhotos.removeAt(idx)),
                                    child: Container(
                                      padding: const EdgeInsets.all(4),
                                      decoration: const BoxDecoration(
                                        color: Colors.black54,
                                        shape: BoxShape.circle,
                                      ),
                                      child: const Icon(Icons.close_rounded, size: 14, color: Colors.white),
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          ),
                        );
                      }),
                    ),
                  ],
                  if (_selectedPhotos.length < 2) ...[
                    const SizedBox(height: 10),
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton.icon(
                            onPressed: _submitting ? null : () => _pickCreatePhoto(ImageSource.camera),
                            icon: const Icon(Icons.camera_alt_outlined, size: 16),
                            label: const Text('Kamera', style: TextStyle(fontSize: 12)),
                            style: OutlinedButton.styleFrom(
                              padding: const EdgeInsets.symmetric(vertical: 10),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: OutlinedButton.icon(
                            onPressed: _submitting ? null : () => _pickCreatePhoto(ImageSource.gallery),
                            icon: const Icon(Icons.photo_library_outlined, size: 16),
                            label: const Text('Galeri', style: TextStyle(fontSize: 12)),
                            style: OutlinedButton.styleFrom(
                              padding: const EdgeInsets.symmetric(vertical: 10),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ],
              ),
            ),
            SizedBox(
              width: double.infinity,
              child: FilledButton.icon(
                onPressed: _submitting ? null : _submit,
                icon: _submitting
                    ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                    : const Icon(Icons.save_rounded, size: 18),
                label: Text(_submitting ? 'Menyimpan...' : 'Simpan Jurnal & Absensi'),
                style: FilledButton.styleFrom(
                  backgroundColor: AppColors.blue600,
                  padding: const EdgeInsets.symmetric(vertical: 14),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                ),
              ),
            ),
            const SizedBox(height: 32),
          ],
        ],
      ),
    );
  }

  Widget _buildClassDropdown(
    Map<String, dynamic>? homeroom,
    List<Map<String, dynamic>> teachingClasses,
  ) {
    final allClasses = <Map<String, dynamic>>[];
    final seenIds = <int>{};

    if (homeroom != null && homeroom['id'] != null) {
      final hId = homeroom['id'] as int;
      seenIds.add(hId);
      allClasses.add({
        'id': hId,
        'name': '${homeroom['name']} (Wali Kelas)',
        'subject_id': null,
      });
    }

    for (final c in teachingClasses) {
      final id = c['id'] as int?;
      if (id != null && !seenIds.contains(id)) {
        seenIds.add(id);
        final name = c['name'] as String? ?? '—';
        final subj = c['subject_name'] as String? ?? '';
        allClasses.add({
          'id': id,
          'name': subj.isNotEmpty ? '$name — $subj' : name,
          'subject_id': c['subject_id'],
          'period': c['period'],
        });
      }
    }

    if (allClasses.isEmpty) {
      return const Text('Tidak ada data kelas.', style: TextStyle(color: AppColors.gray400, fontSize: 13));
    }

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
      decoration: BoxDecoration(
        color: AppColors.white,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: AppColors.gray200),
      ),
      child: DropdownButtonHideUnderline(
        child: DropdownButton<int>(
          isExpanded: true,
          value: _selectedClassId,
          hint: const Text('Pilih Kelas...', style: TextStyle(fontSize: 13, color: AppColors.gray400)),
          icon: const Icon(Icons.keyboard_arrow_down_rounded, color: AppColors.gray500),
          items: allClasses.map((c) {
            return DropdownMenuItem<int>(
              value: c['id'] as int,
              child: Text(
                c['name'] as String,
                style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: AppColors.gray800),
              ),
            );
          }).toList(),
          onChanged: (id) {
            if (id != null) {
              final selectedObj = allClasses.firstWhere((element) => element['id'] == id, orElse: () => {});
              setState(() {
                _selectedClassId   = id;
                _selectedSubjectId = selectedObj['subject_id'] as int?;
                _selectedPeriods.clear();
              });
              _loadStudents(id);
              _loadOccupiedPeriods();
            }
          },
        ),
      ),
    );
  }

  Widget _buildPeriodGrid() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (_loadingOccupied)
          const Padding(
            padding: EdgeInsets.only(bottom: 8),
            child: ClipRRect(
              borderRadius: BorderRadius.all(Radius.circular(2)),
              child: LinearProgressIndicator(minHeight: 2),
            ),
          ),
        Wrap(
          spacing: 8, runSpacing: 8,
          children: List.generate(10, (i) {
            final p = i + 1;
            final occ = _occupiedPeriods.firstWhere(
              (o) => o['period'] == p,
              orElse: () => {},
            );
            final isOccupiedByOther = occ.isNotEmpty && occ['is_self'] == false;
            final isOccupiedBySelf  = occ.isNotEmpty && occ['is_self'] == true;
            final isSelected        = _selectedPeriods.contains(p);

            Color bgColor = AppColors.white;
            Color borderColor = AppColors.gray200;
            Color textColor = AppColors.gray700;

            if (isOccupiedByOther) {
              bgColor = AppColors.gray100;
              borderColor = AppColors.gray200;
              textColor = AppColors.gray400;
            } else if (isSelected) {
              bgColor = AppColors.blue600;
              borderColor = AppColors.blue600;
              textColor = Colors.white;
            } else if (isOccupiedBySelf) {
              bgColor = AppColors.emerald500.withValues(alpha: 0.15);
              borderColor = AppColors.emerald500;
              textColor = AppColors.emerald600;
            }

            return GestureDetector(
              onTap: () {
                if (isOccupiedByOther) {
                  final teacherName = occ['teacher_name'] ?? 'Guru lain';
                  _showSnack('Jam ke-$p sudah diisi oleh $teacherName', AppColors.orange500);
                  return;
                }
                setState(() {
                  if (_selectedPeriods.contains(p)) {
                    _selectedPeriods.remove(p);
                  } else {
                    _selectedPeriods.add(p);
                  }
                });
              },
              child: Container(
                width: 44, height: 44,
                decoration: BoxDecoration(
                  color: bgColor,
                  borderRadius: BorderRadius.circular(10),
                  border: Border.all(color: borderColor, width: isSelected || isOccupiedBySelf ? 1.5 : 1),
                ),
                child: Center(
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Text(
                        '$p',
                        style: TextStyle(
                          fontSize: 13,
                          fontWeight: FontWeight.w700,
                          color: textColor,
                          decoration: isOccupiedByOther ? TextDecoration.lineThrough : null,
                        ),
                      ),
                      if (isOccupiedBySelf)
                        const Text(
                          'Anda',
                          style: TextStyle(fontSize: 8, fontWeight: FontWeight.bold, color: AppColors.emerald600),
                        ),
                    ],
                  ),
                ),
              ),
            );
          }),
        ),
        if (_occupiedPeriods.any((o) => o['is_self'] == false)) ...[
          const SizedBox(height: 8),
          const Text(
            'Keterangan jam terisi guru lain:',
            style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: AppColors.gray600),
          ),
          ..._occupiedPeriods.where((o) => o['is_self'] == false).map((o) => Padding(
            padding: const EdgeInsets.only(left: 4, top: 2),
            child: Text(
              '• Jam ${o['period']}: Diisi oleh ${o['teacher_name']} (${o['subject_name'] ?? ''})',
              style: const TextStyle(fontSize: 11, color: AppColors.orange600),
            ),
          )),
        ],
      ],
    );
  }

  Widget _buildSummaryBar() {
    final hadir  = _students.where((s) => s.status == 'hadir').length;
    final alpha  = _students.where((s) => s.status == 'tidak_hadir').length;
    final izin   = _students.where((s) => s.status == 'izin').length;
    final sakit  = _students.where((s) => s.status == 'sakit').length;
    final dispen = _students.where((s) => s.status == 'dispensasi').length;

    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        children: [
          _SumChip(label: 'Hadir',  count: hadir,  color: AppColors.green600),
          const SizedBox(width: 6),
          _SumChip(label: 'Alpha',  count: alpha,  color: AppColors.red500),
          const SizedBox(width: 6),
          _SumChip(label: 'Izin',   count: izin,   color: AppColors.sky600),
          const SizedBox(width: 6),
          _SumChip(label: 'Sakit',  count: sakit,  color: AppColors.purple500),
          const SizedBox(width: 6),
          _SumChip(label: 'Dispen', count: dispen, color: AppColors.teal600),
        ],
      ),
    );
  }

  Widget _label(String t) => Text(t,
    style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: AppColors.gray700));

  Widget _buildTextField(TextEditingController ctrl, String hint, {int maxLines = 1}) {
    return TextField(
      controller: ctrl,
      maxLines: maxLines,
      style: const TextStyle(fontSize: 13, color: AppColors.gray800),
      decoration: InputDecoration(
        hintText: hint,
        hintStyle: const TextStyle(color: AppColors.gray400, fontSize: 13),
        filled: true,
        fillColor: AppColors.gray50,
        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(8),
          borderSide: const BorderSide(color: AppColors.gray200),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(8),
          borderSide: const BorderSide(color: AppColors.gray200),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(8),
          borderSide: const BorderSide(color: AppColors.blue600, width: 1.5),
        ),
      ),
    );
  }
}

// ─── Tab: Riwayat ─────────────────────────────────────────────────────────────

class _HistoryTab extends StatefulWidget {
  const _HistoryTab();

  @override
  State<_HistoryTab> createState() => _HistoryTabState();
}

class _HistoryTabState extends State<_HistoryTab> {
  final List<TeachingSession> _sessions = [];
  int _page = 1;
  bool _loading = false;
  bool _hasMore = true;
  String? _error;
  final _scroll = ScrollController();

  int _filterMonth = DateTime.now().month;
  int _filterYear  = DateTime.now().year;

  @override
  void initState() {
    super.initState();
    _load(reset: true);
    _scroll.addListener(() {
      if (_scroll.position.pixels >= _scroll.position.maxScrollExtent - 200
          && !_loading && _hasMore) {
        _load();
      }
    });
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load({bool reset = false}) async {
    if (_loading) return;
    if (reset) { _page = 1; _hasMore = true; }
    setState(() { _loading = true; _error = null; });
    try {
      final result = await GuruService.getTeachingSessions(
        month: _filterMonth,
        year:  _filterYear,
        page:  _page,
      );
      if (mounted) {
        setState(() {
          if (reset) _sessions.clear();
          _sessions.addAll(result.data);
          _hasMore = result.meta.hasMore;
          _page++;
          _loading = false;
        });
      }
    } catch (e) {
      if (mounted) setState(() { _error = e.toString(); _loading = false; });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        _buildFilterBar(),
        Expanded(child: _buildBody()),
      ],
    );
  }

  Widget _buildFilterBar() {
    return Container(
      color: AppColors.white,
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 10),
      child: Row(
        children: [
          const Text('Bulan:', style: TextStyle(fontSize: 12, color: AppColors.gray500)),
          const SizedBox(width: 8),
          _MonthYearPicker(
            month: _filterMonth,
            year:  _filterYear,
            onChanged: (m, y) {
              setState(() { _filterMonth = m; _filterYear = y; });
              _load(reset: true);
            },
          ),
        ],
      ),
    );
  }

  Widget _buildBody() {
    if (_error != null && _sessions.isEmpty) return ErrorRetry(onRetry: () => _load(reset: true));
    if (!_loading && _sessions.isEmpty) {
      return const EmptyState(message: 'Belum ada sesi mengajar bulan ini', icon: Icons.class_outlined);
    }

    return RefreshIndicator(
      onRefresh: () => _load(reset: true),
      child: ListView.separated(
        controller: _scroll,
        padding: const EdgeInsets.all(16),
        itemCount: _sessions.length + (_loading ? 1 : 0),
        separatorBuilder: (_, __) => const SizedBox(height: 10),
        itemBuilder: (_, i) {
          if (i == _sessions.length) {
            return const Center(child: Padding(padding: EdgeInsets.all(12), child: CircularProgressIndicator()));
          }
          return _SessionCard(
            session: _sessions[i],
            onEdit: () => _openEditBottomSheet(_sessions[i]),
            onDelete: () => _confirmDeleteSession(_sessions[i]),
            onManagePhotos: () => _openPhotosBottomSheet(_sessions[i]),
          );
        },
      ),
    );
  }

  Future<void> _openPhotosBottomSheet(TeachingSession session) async {
    final picker = ImagePicker();
    List<Map<String, String>> currentPhotos = List<Map<String, String>>.from(session.photos);
    bool busy = false;

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheetState) {
          Future<void> addPhoto(ImageSource source) async {
            if (busy || currentPhotos.length >= 2) return;
            final picked = await picker.pickImage(
              source: source,
              imageQuality: 80,
              maxWidth: 1600,
            );
            if (picked == null) return;
            setSheetState(() => busy = true);
            try {
              final res = await GuruService.uploadTeachingSessionPhotos(session.id, [picked.path]);
              final updated = (res['photos'] as List<dynamic>? ?? [])
                  .whereType<Map>()
                  .map((e) => {'path': e['path']?.toString() ?? '', 'url': e['url']?.toString() ?? ''})
                  .where((e) => e['url']!.isNotEmpty)
                  .toList();
              setSheetState(() => currentPhotos = updated);
              _load(reset: true);
            } catch (e) {
              if (mounted) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text(ApiClient.extractError(e)), backgroundColor: AppColors.red500),
                );
              }
            } finally {
              setSheetState(() => busy = false);
            }
          }

          Future<void> removePhoto(String path) async {
            if (busy) return;
            setSheetState(() => busy = true);
            try {
              final res = await GuruService.deleteTeachingSessionPhoto(session.id, path);
              final updated = (res['photos'] as List<dynamic>? ?? [])
                  .whereType<Map>()
                  .map((e) => {'path': e['path']?.toString() ?? '', 'url': e['url']?.toString() ?? ''})
                  .where((e) => e['url']!.isNotEmpty)
                  .toList();
              setSheetState(() => currentPhotos = updated);
              _load(reset: true);
            } catch (e) {
              if (mounted) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text(ApiClient.extractError(e)), backgroundColor: AppColors.red500),
                );
              }
            } finally {
              setSheetState(() => busy = false);
            }
          }

          return Padding(
            padding: EdgeInsets.fromLTRB(16, 16, 16, MediaQuery.of(ctx).viewInsets.bottom + 24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    const Icon(Icons.photo_camera_rounded, color: AppColors.blue600, size: 20),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        'Foto Pembelajaran (${currentPhotos.length}/2)',
                        style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: AppColors.gray800),
                      ),
                    ),
                    IconButton(
                      icon: const Icon(Icons.close_rounded),
                      onPressed: () => Navigator.pop(ctx),
                    ),
                  ],
                ),
                Text(
                  '${session.className} • ${session.subjectName} (${session.displayPeriodLabel})',
                  style: const TextStyle(fontSize: 12, color: AppColors.gray500),
                ),
                const SizedBox(height: 14),
                if (busy)
                  const Padding(
                    padding: EdgeInsets.only(bottom: 12),
                    child: LinearProgressIndicator(minHeight: 3),
                  ),
                if (currentPhotos.isEmpty)
                  Container(
                    width: double.infinity,
                    padding: const EdgeInsets.all(20),
                    decoration: BoxDecoration(
                      color: AppColors.gray50,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: AppColors.gray200),
                    ),
                    child: const Text(
                      'Belum ada foto pembelajaran. Tambahkan maksimal 2 foto sebagai bukti kegiatan mengajar.',
                      textAlign: TextAlign.center,
                      style: TextStyle(fontSize: 12, color: AppColors.gray500),
                    ),
                  )
                else
                  Row(
                    children: List.generate(currentPhotos.length, (idx) {
                      final item = currentPhotos[idx];
                      return Expanded(
                        child: Padding(
                          padding: EdgeInsets.only(right: idx == 0 && currentPhotos.length == 2 ? 10 : 0),
                          child: Stack(
                            children: [
                              ClipRRect(
                                borderRadius: BorderRadius.circular(12),
                                child: Image.network(
                                  item['url']!,
                                  height: 130,
                                  width: double.infinity,
                                  fit: BoxFit.cover,
                                  errorBuilder: (_, __, ___) => Container(
                                    height: 130,
                                    color: AppColors.gray100,
                                    child: const Icon(Icons.broken_image_outlined, color: AppColors.gray400),
                                  ),
                                ),
                              ),
                              Positioned(
                                top: 6,
                                right: 6,
                                child: GestureDetector(
                                  onTap: busy ? null : () => removePhoto(item['path']!),
                                  child: Container(
                                    padding: const EdgeInsets.all(5),
                                    decoration: const BoxDecoration(
                                      color: Colors.red,
                                      shape: BoxShape.circle,
                                    ),
                                    child: const Icon(Icons.delete_outline_rounded, size: 15, color: Colors.white),
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                      );
                    }),
                  ),
                if (currentPhotos.length < 2) ...[
                  const SizedBox(height: 14),
                  Row(
                    children: [
                      Expanded(
                        child: FilledButton.icon(
                          onPressed: busy ? null : () => addPhoto(ImageSource.camera),
                          icon: const Icon(Icons.camera_alt_outlined, size: 16),
                          label: const Text('Ambil Kamera'),
                          style: FilledButton.styleFrom(backgroundColor: AppColors.blue600),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: OutlinedButton.icon(
                          onPressed: busy ? null : () => addPhoto(ImageSource.gallery),
                          icon: const Icon(Icons.photo_library_outlined, size: 16),
                          label: const Text('Pilih Galeri'),
                        ),
                      ),
                    ],
                  ),
                ],
              ],
            ),
          );
        },
      ),
    );
  }

  Future<void> _confirmDeleteSession(TeachingSession session) async {
    final confirm = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Hapus Jurnal Mengajar'),
        content: Text('Apakah Anda yakin ingin menghapus jurnal mengajar ${session.className} (${session.displayPeriodLabel})? Data absensi sesi ini akan dihapus.'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Batal'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(backgroundColor: AppColors.red500),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Hapus', style: TextStyle(color: Colors.white)),
          ),
        ],
      ),
    );

    if (confirm == true) {
      try {
        final msg = await GuruService.deleteTeachingSession(session.id);
        if (!mounted) return;
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(msg), backgroundColor: AppColors.emerald600),
        );
        _load(reset: true);
      } catch (e) {
        if (!mounted) return;
        final errMsg = ApiClient.extractErrorMessage(e);
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Gagal menghapus: $errMsg'), backgroundColor: AppColors.red500),
        );
      }
    }
  }

  void _openEditBottomSheet(TeachingSession session) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => _EditSessionBottomSheet(
        sessionId: session.id,
        onSuccess: () => _load(reset: true),
      ),
    );
  }
}

// ─── Session Card ─────────────────────────────────────────────────────────────

class _SessionCard extends StatelessWidget {
  final TeachingSession session;
  final VoidCallback onEdit;
  final VoidCallback onDelete;
  final VoidCallback onManagePhotos;

  const _SessionCard({
    required this.session,
    required this.onEdit,
    required this.onDelete,
    required this.onManagePhotos,
  });

  Future<void> _copyWaReport(BuildContext context) async {
    final user = Provider.of<AuthProvider>(context, listen: false).user;
    final teacherName = user?.name ?? 'Guru Pengajar';
    final dateStr = DateFormat('EEEE, d MMMM y', 'id_ID')
        .format(DateTime.tryParse(session.date) ?? DateTime.now());

    // Pastikan daftar siswa tidak hadir terisi, fetch jika data absensi sesi belum termuat
    List<SessionStudentRow> absences = session.absences;
    if (absences.isEmpty && session.absentCount > 0) {
      try {
        final detailed = await GuruService.getTeachingSession(session.id);
        if (detailed.absences.isNotEmpty) {
          absences = detailed.absences;
        }
      } catch (_) {
        // Fallback jika offline
      }
    }

    final buffer = StringBuffer();
    buffer.writeln('📚 *LAPORAN KEHADIRAN SISWA*');
    buffer.writeln('🏫 *SMA Negeri 1 Gianyar*\n');
    buffer.writeln('👤 *Guru Pengajar:* $teacherName');
    buffer.writeln('📅 *Hari/Tgl:* $dateStr');
    buffer.writeln('🏫 *Kelas:* ${session.className}');
    if (session.displayPeriodLabel.isNotEmpty) {
      buffer.writeln('⏰ *Jam Ke:* ${session.displayPeriodLabel}');
    }
    if (session.subjectName.isNotEmpty && session.subjectName != '—') {
      buffer.writeln('📖 *Mata Pelajaran:* ${session.subjectName}');
    }

    buffer.writeln('\n📊 *Ringkasan Kehadiran:*');
    if (session.total > 0) {
      buffer.writeln('• Total Siswa: ${session.total} Siswa');
      buffer.writeln('• Hadir: ${session.hadir} Siswa');
      buffer.writeln('• Tidak Hadir: ${session.absentCount} Siswa');
    } else {
      buffer.writeln('• Tidak Hadir: ${session.absentCount} Siswa');
    }

    buffer.writeln('\n❌ *Daftar Siswa Tidak Hadir:*');
    if (absences.isNotEmpty) {
      for (int i = 0; i < absences.length; i++) {
        final abs = absences[i];
        final name = abs.studentName.isNotEmpty ? abs.studentName : 'Siswa';
        final statusLabel = _formatStatusLabel(abs.status);
        final note = (abs.note != null && abs.note!.trim().isNotEmpty) ? ' - ${abs.note!.trim()}' : '';
        buffer.writeln('${i + 1}. $name ($statusLabel$note)');
      }
    } else if (session.absentCount > 0) {
      buffer.writeln('• ${session.absentCount} Siswa Tidak Hadir');
    } else {
      buffer.writeln('✅ Hadir Lengkap (NIHIL)');
    }

    if (session.notes != null && session.notes!.trim().isNotEmpty) {
      buffer.writeln('\n📝 *Catatan Khusus:*\n${session.notes!.trim()}');
    }

    buffer.writeln('\n--\n_Dikirim via SIMAK DOSMAN_');

    await Clipboard.setData(ClipboardData(text: buffer.toString()));
    if (!context.mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(
        content: Row(
          children: [
            Icon(Icons.check_circle_rounded, color: Colors.white, size: 18),
            SizedBox(width: 8),
            Text('Laporan WA berhasil disalin ke clipboard!'),
          ],
        ),
        backgroundColor: AppColors.emerald600,
        behavior: SnackBarBehavior.floating,
        duration: Duration(seconds: 3),
      ),
    );
  }

  String _formatStatusLabel(String status) {
    switch (status.toLowerCase()) {
      case 'sakit': return 'Sakit';
      case 'izin': return 'Izin';
      case 'dispensasi':
      case 'dispen': return 'Dispensasi';
      case 'alpa':
      case 'tidak_hadir': return 'Alpa';
      default: return status.isNotEmpty ? '${status[0].toUpperCase()}${status.substring(1)}' : status;
    }
  }

  @override
  Widget build(BuildContext context) {
    final date = DateFormat('EEE, d MMM y', 'id_ID')
        .format(DateTime.tryParse(session.date) ?? DateTime.now());

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.white,
        borderRadius: BorderRadius.circular(AppRadius.xl),
        border: Border.all(color: AppColors.gray100),
        boxShadow: AppShadow.sm,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  color: AppColors.blue100,
                  borderRadius: BorderRadius.circular(6),
                ),
                child: Text(
                  session.displayPeriodLabel,
                  style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: AppColors.blue600),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  session.subjectName,
                  style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: AppColors.gray800),
                  overflow: TextOverflow.ellipsis,
                ),
              ),
              InkWell(
                onTap: () => _copyWaReport(context),
                borderRadius: BorderRadius.circular(6),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                  decoration: BoxDecoration(
                    color: AppColors.emerald600,
                    borderRadius: BorderRadius.circular(6),
                  ),
                  child: const Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(Icons.copy_rounded, size: 12, color: Colors.white),
                      SizedBox(width: 4),
                      Text(
                        'Salin WA',
                        style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: Colors.white),
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(width: 4),
              IconButton(
                icon: const Icon(Icons.edit_outlined, size: 18, color: AppColors.blue600),
                tooltip: 'Edit Jurnal',
                constraints: const BoxConstraints(),
                padding: const EdgeInsets.all(4),
                onPressed: onEdit,
              ),
              const SizedBox(width: 4),
              IconButton(
                icon: const Icon(Icons.delete_outline_rounded, size: 18, color: AppColors.red500),
                tooltip: 'Hapus Jurnal',
                constraints: const BoxConstraints(),
                padding: const EdgeInsets.all(4),
                onPressed: onDelete,
              ),
            ],
          ),
          const SizedBox(height: 6),
          Row(
            children: [
              const Icon(Icons.class_rounded, size: 12, color: AppColors.gray400),
              const SizedBox(width: 4),
              Text(session.className, style: const TextStyle(fontSize: 12, color: AppColors.gray500)),
              const SizedBox(width: 12),
              const Icon(Icons.calendar_today_rounded, size: 12, color: AppColors.gray400),
              const SizedBox(width: 4),
              Text(date, style: const TextStyle(fontSize: 12, color: AppColors.gray500)),
            ],
          ),
          const SizedBox(height: 10),
          Wrap(
            spacing: 6,
            runSpacing: 4,
            children: [
              _StatusPill(label: '${session.hadir} Hadir',              color: AppColors.green600,  bg: AppColors.green100),
              _StatusPill(label: '${session.alpha} Alpha',              color: AppColors.red500,    bg: AppColors.red100),
              if (session.izin > 0)
                _StatusPill(label: '${session.izin} Izin',              color: AppColors.sky600,    bg: AppColors.sky100),
              if (session.sakit > 0)
                _StatusPill(label: '${session.sakit} Sakit',            color: AppColors.purple500, bg: AppColors.violet100),
              if (session.dispen > 0)
                _StatusPill(label: '${session.dispen} Dispen',          color: AppColors.teal600,   bg: const Color(0xFFCCFBF1)),
              if (session.totalActiveMarks > 0)
                _StatusPill(label: '✓ ${session.totalActiveMarks} Aktif', color: AppColors.emerald700, bg: AppColors.emerald50),
              if (session.totalDisruptiveMarks > 0)
                _StatusPill(label: '✗ ${session.totalDisruptiveMarks} Silang', color: AppColors.red500, bg: AppColors.red100),
              _StatusPill(label: '${session.total} Siswa',              color: AppColors.gray600,   bg: AppColors.gray100),
            ],
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              if (session.photoUrls.isNotEmpty)
                ...session.photoUrls.take(2).map(
                  (url) => Padding(
                    padding: const EdgeInsets.only(right: 6),
                    child: GestureDetector(
                      onTap: onManagePhotos,
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(8),
                        child: Image.network(
                          url,
                          width: 48,
                          height: 36,
                          fit: BoxFit.cover,
                          errorBuilder: (_, __, ___) => Container(
                            width: 48,
                            height: 36,
                            color: AppColors.gray100,
                            child: const Icon(Icons.photo_outlined, size: 16, color: AppColors.gray400),
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
              const Spacer(),
              InkWell(
                onTap: onManagePhotos,
                borderRadius: BorderRadius.circular(8),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                  decoration: BoxDecoration(
                    color: session.photoUrls.length >= 2 ? AppColors.emerald50 : AppColors.blue50,
                    borderRadius: BorderRadius.circular(8),
                    border: Border.all(
                      color: session.photoUrls.length >= 2 ? AppColors.emerald200 : AppColors.blue200,
                    ),
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(
                        Icons.photo_camera_outlined,
                        size: 13,
                        color: session.photoUrls.length >= 2 ? AppColors.emerald700 : AppColors.blue600,
                      ),
                      const SizedBox(width: 4),
                      Text(
                        session.photoUrls.isEmpty
                            ? 'Tambah Foto (0/2)'
                            : 'Foto (${session.photoUrls.length}/2)',
                        style: TextStyle(
                          fontSize: 11,
                          fontWeight: FontWeight.w700,
                          color: session.photoUrls.length >= 2 ? AppColors.emerald700 : AppColors.blue600,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

// ─── Student Attendance Row ───────────────────────────────────────────────────

class _StudentAttRow extends StatelessWidget {
  final SessionStudentRow student;
  final void Function(String) onStatusChanged;
  final void Function(int)? onActiveChanged;
  final void Function(int)? onDisruptiveChanged;

  const _StudentAttRow({
    required this.student,
    required this.onStatusChanged,
    this.onActiveChanged,
    this.onDisruptiveChanged,
  });

  static const _statuses = [
    ('hadir',        'H',  AppColors.green600,  AppColors.green100),
    ('tidak_hadir',  'A',  AppColors.red500,    AppColors.red100),
    ('izin',         'I',  AppColors.sky600,    AppColors.sky100),
    ('sakit',        'S',  AppColors.purple500, AppColors.violet100),
    ('dispensasi',   'D',  AppColors.teal600,   Color(0xFFCCFBF1)),
  ];

  @override
  Widget build(BuildContext context) {
    final isLupaAbsen = student.viaLupaAbsen || student.morningStatus == 'lupa_absen';
    final isTerlambat = student.morningStatus == 'terlambat';
    final isBelumAbsen = student.morningStatus == null || student.morningStatus == 'belum_absen';
    final isHadirPagi = student.morningStatus == 'hadir';

    Color pillBg = AppColors.gray100;
    Color pillBorder = AppColors.gray200;
    Color pillText = AppColors.gray600;
    String pillLabel = 'Pagi: ${student.morningStatusLabel ?? (isBelumAbsen ? "Belum Absen Pagi" : student.morningStatus!)}';

    if (isLupaAbsen) {
      pillBg = const Color(0xFFF3E8FF);
      pillBorder = const Color(0xFFC084FC);
      pillText = const Color(0xFF7E22CE);
      pillLabel = 'Pagi: Lupa Absen';
    } else if (isTerlambat) {
      pillBg = const Color(0xFFFEF3C7);
      pillBorder = const Color(0xFFFCD34D);
      pillText = const Color(0xFFB45309);
      pillLabel = 'Pagi: Terlambat';
    } else if (isBelumAbsen) {
      pillBg = const Color(0xFFFEF2F2);
      pillBorder = const Color(0xFFFCA5A5);
      pillText = const Color(0xFFDC2626);
      pillLabel = 'Pagi: Belum Absen Pagi';
    } else if (isHadirPagi) {
      pillBg = const Color(0xFFD1FAE5);
      pillBorder = const Color(0xFF6EE7B7);
      pillText = const Color(0xFF047857);
      pillLabel = 'Pagi: Hadir';
    }

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  student.name,
                  style: const TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                    color: AppColors.gray800,
                    height: 1.25,
                  ),
                  maxLines: 3,
                  softWrap: true,
                  overflow: TextOverflow.ellipsis,
                ),
                const SizedBox(height: 3),
                Wrap(
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: 6,
                  runSpacing: 2,
                  children: [
                    if (student.nis != null)
                      Text(student.nis!, style: const TextStyle(fontSize: 11, color: AppColors.gray400)),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 1.5),
                      decoration: BoxDecoration(
                        color: pillBg,
                        borderRadius: BorderRadius.circular(4),
                        border: Border.all(color: pillBorder),
                      ),
                      child: Text(
                        pillLabel,
                        style: TextStyle(
                          fontSize: 10,
                          fontWeight: FontWeight.w600,
                          color: pillText,
                        ),
                      ),
                    ),
                    if (onActiveChanged != null)
                      GestureDetector(
                        onTap: () => onActiveChanged!((student.activeMarks + 1).clamp(0, 20)),
                        onLongPress: () => onActiveChanged!((student.activeMarks - 1).clamp(0, 20)),
                        child: Container(
                          padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                          decoration: BoxDecoration(
                            color: student.activeMarks > 0 ? AppColors.emerald50 : AppColors.gray50,
                            borderRadius: BorderRadius.circular(6),
                            border: Border.all(
                              color: student.activeMarks > 0 ? AppColors.emerald500 : AppColors.gray200,
                            ),
                          ),
                          child: Text(
                            student.activeMarks > 0 ? '✓${student.activeMarks}' : '✓',
                            style: TextStyle(
                              fontSize: 10.5,
                              fontWeight: FontWeight.w800,
                              color: student.activeMarks > 0 ? AppColors.emerald700 : AppColors.gray400,
                            ),
                          ),
                        ),
                      ),
                    if (onDisruptiveChanged != null)
                      GestureDetector(
                        onTap: () => onDisruptiveChanged!((student.disruptiveMarks + 1).clamp(0, 20)),
                        onLongPress: () => onDisruptiveChanged!((student.disruptiveMarks - 1).clamp(0, 20)),
                        child: Container(
                          padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                          decoration: BoxDecoration(
                            color: student.disruptiveMarks > 0 ? const Color(0xFFFEE2E2) : AppColors.gray50,
                            borderRadius: BorderRadius.circular(6),
                            border: Border.all(
                              color: student.disruptiveMarks > 0 ? AppColors.red500 : AppColors.gray200,
                            ),
                          ),
                          child: Text(
                            student.disruptiveMarks > 0 ? '✗${student.disruptiveMarks}' : '✗',
                            style: TextStyle(
                              fontSize: 10.5,
                              fontWeight: FontWeight.w800,
                              color: student.disruptiveMarks > 0 ? const Color(0xFFB91C1C) : AppColors.gray400,
                            ),
                          ),
                        ),
                      ),
                  ],
                ),
              ],
            ),
          ),
          const SizedBox(width: 8),
          Row(
            mainAxisSize: MainAxisSize.min,
            children: _statuses.map<Widget>((s) {
              final (status, label, defaultColor, _) = s;
              final selected = student.status == status;

              Color activeColor = defaultColor;
              if (status == 'hadir') {
                if (isLupaAbsen) {
                  activeColor = const Color(0xFF8B5CF6); // Ungu / Purple
                } else if (isTerlambat) {
                  activeColor = const Color(0xFFF59E0B); // Kuning / Amber
                } else {
                  activeColor = AppColors.green600; // Hijau / Green
                }
              }

              return Padding(
                padding: const EdgeInsets.only(left: 3),
                child: GestureDetector(
                  onTap: () => onStatusChanged(status),
                  child: Container(
                    width: 30, height: 30,
                    decoration: BoxDecoration(
                      color: selected ? activeColor : AppColors.gray50,
                      borderRadius: BorderRadius.circular(6),
                      border: Border.all(color: selected ? activeColor : AppColors.gray200),
                    ),
                    child: Center(
                      child: Text(
                        label,
                        style: TextStyle(
                          fontSize: 12,
                          fontWeight: FontWeight.w800,
                          color: selected ? Colors.white : AppColors.gray400,
                        ),
                      ),
                    ),
                  ),
                ),
              );
            }).toList(),
          ),
        ],
      ),
    );
  }
}

// ─── Helpers ─────────────────────────────────────────────────────────────────

class _SumChip extends StatelessWidget {
  final String label;
  final int count;
  final Color color;

  const _SumChip({required this.label, required this.count, required this.color});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text('$count', style: TextStyle(fontSize: 14, fontWeight: FontWeight.w800, color: color)),
          const SizedBox(width: 4),
          Text(label, style: TextStyle(fontSize: 11, color: color, fontWeight: FontWeight.w500)),
        ],
      ),
    );
  }
}

class _StatusPill extends StatelessWidget {
  final String label;
  final Color color;
  final Color bg;

  const _StatusPill({required this.label, required this.color, required this.bg});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(6)),
      child: Text(label, style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: color)),
    );
  }
}

class _QuickMarkButton extends StatelessWidget {
  final String label;
  final VoidCallback onTap;

  const _QuickMarkButton({required this.label, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
        decoration: BoxDecoration(
          color: AppColors.green100,
          borderRadius: BorderRadius.circular(8),
        ),
        child: Text(label, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: AppColors.green600)),
      ),
    );
  }
}

class _MonthYearPicker extends StatelessWidget {
  final int month;
  final int year;
  final void Function(int, int) onChanged;

  const _MonthYearPicker({required this.month, required this.year, required this.onChanged});

  static const _months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: () async {
        int m = month, y = year;
        await showDialog(
          context: context,
          builder: (_) => AlertDialog(
            title: const Text('Pilih Bulan', style: TextStyle(fontSize: 16)),
            content: StatefulBuilder(
              builder: (ctx, setSt) => Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      IconButton(
                        icon: const Icon(Icons.chevron_left),
                        onPressed: () => setSt(() => y--),
                      ),
                      Text('$y', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                      IconButton(
                        icon: const Icon(Icons.chevron_right),
                        onPressed: () => setSt(() => y++),
                      ),
                    ],
                  ),
                  GridView.count(
                    crossAxisCount: 4,
                    shrinkWrap: true,
                    childAspectRatio: 1.5,
                    children: List.generate(12, (i) => GestureDetector(
                      onTap: () {
                        setSt(() => m = i + 1);
                        Navigator.pop(ctx);
                        onChanged(m, y);
                      },
                      child: Container(
                        margin: const EdgeInsets.all(3),
                        decoration: BoxDecoration(
                          color: m == i + 1 ? AppColors.blue600 : AppColors.gray50,
                          borderRadius: BorderRadius.circular(6),
                        ),
                        child: Center(
                          child: Text(
                            _months[i],
                            style: TextStyle(
                              fontSize: 12,
                              fontWeight: FontWeight.w600,
                              color: m == i + 1 ? Colors.white : AppColors.gray700,
                            ),
                          ),
                        ),
                      ),
                    )),
                  ),
                ],
              ),
            ),
          ),
        );
      },
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
        decoration: BoxDecoration(
          color: AppColors.blue50,
          borderRadius: BorderRadius.circular(8),
          border: Border.all(color: AppColors.blue200),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              '${_months[month - 1]} $year',
              style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: AppColors.blue600),
            ),
            const SizedBox(width: 4),
            const Icon(Icons.expand_more_rounded, size: 16, color: AppColors.blue600),
          ],
        ),
      ),
    );
  }
}

// ─── Edit Session Bottom Sheet ────────────────────────────────────────────────

class _EditSessionBottomSheet extends StatefulWidget {
  final int sessionId;
  final VoidCallback onSuccess;

  const _EditSessionBottomSheet({
    required this.sessionId,
    required this.onSuccess,
  });

  @override
  State<_EditSessionBottomSheet> createState() => _EditSessionBottomSheetState();
}

class _EditSessionBottomSheetState extends State<_EditSessionBottomSheet> {
  bool _loading = true;
  bool _saving = false;
  String? _error;

  TeachingSession? _session;
  final _materiCtrl = TextEditingController();
  final _aktivCtrl  = TextEditingController();
  final _notesCtrl  = TextEditingController();
  List<SessionStudentRow> _students = [];

  @override
  void initState() {
    super.initState();
    _loadSessionDetail();
  }

  @override
  void dispose() {
    _materiCtrl.dispose();
    _aktivCtrl.dispose();
    _notesCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadSessionDetail() async {
    try {
      final session = await GuruService.getTeachingSession(widget.sessionId);
      if (!mounted) return;
      setState(() {
        _session = session;
        _materiCtrl.text = session.materi ?? '';
        _aktivCtrl.text  = session.aktivitas ?? '';
        _notesCtrl.text  = session.catatan ?? '';
        _students = session.students.map((att) => SessionStudentRow(
          studentId: att.studentId,
          name: att.name,
          nis: att.nis,
          status: att.status,
          note: att.note,
          morningStatus: att.morningStatus,
          morningStatusLabel: att.morningStatusLabel,
          viaLupaAbsen: att.viaLupaAbsen,
        )).toList();
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.toString();
        _loading = false;
      });
    }
  }

  Future<void> _save() async {
    setState(() => _saving = true);
    try {
      final attendancesPayload = _students.map((s) => {
        'student_id':       s.studentId,
        'status':           s.status,
        'active_marks':     s.activeMarks,
        'disruptive_marks': s.disruptiveMarks,
        if (s.note != null) 'note': s.note,
      }).toList();

      final msg = await GuruService.updateTeachingSession(
        widget.sessionId,
        materi: _materiCtrl.text.trim(),
        aktivitas: _aktivCtrl.text.trim(),
        catatan: _notesCtrl.text.trim(),
        attendances: attendancesPayload,
      );

      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(msg), backgroundColor: AppColors.emerald600),
      );
      Navigator.of(context).pop();
      widget.onSuccess();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Gagal menyimpan: $e'), backgroundColor: AppColors.red500),
      );
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final bottomInset = MediaQuery.of(context).viewInsets.bottom;
    return Container(
      height: MediaQuery.of(context).size.height * 0.85,
      padding: EdgeInsets.only(bottom: bottomInset),
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      child: Column(
        children: [
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
            decoration: const BoxDecoration(
              border: Border(bottom: BorderSide(color: AppColors.gray200)),
            ),
            child: Row(
              children: [
                const Icon(Icons.edit_note_rounded, color: AppColors.blue600, size: 24),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    _session != null
                        ? 'Edit Jurnal - ${_session!.className} (${_session!.displayPeriodLabel})'
                        : 'Edit Jurnal Mengajar',
                    style: const TextStyle(fontSize: 15, fontWeight: FontWeight.bold, color: AppColors.gray800),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                IconButton(
                  icon: const Icon(Icons.close_rounded, color: AppColors.gray500),
                  onPressed: () => Navigator.pop(context),
                ),
              ],
            ),
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _error != null
                    ? Center(child: Text('Gagal memuat data: $_error'))
                    : SingleChildScrollView(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                const Text('Absensi Siswa', style: TextStyle(fontSize: 14, fontWeight: FontWeight.bold, color: AppColors.gray800)),
                                const SizedBox(width: 6),
                                Text('(${_students.length} Siswa)', style: const TextStyle(fontSize: 12, color: AppColors.gray500)),
                                const Spacer(),
                                _QuickMarkButton(
                                  label: 'Semua Hadir',
                                  onTap: () => setState(() {
                                    for (final s in _students) { s.status = 'hadir'; }
                                  }),
                                ),
                              ],
                            ),
                            const SizedBox(height: 8),
                            ListView.separated(
                              shrinkWrap: true,
                              physics: const NeverScrollableScrollPhysics(),
                              itemCount: _students.length,
                              separatorBuilder: (_, __) => const Divider(height: 1),
                              itemBuilder: (_, i) {
                                final st = _students[i];
                                return _StudentAttRow(
                                  student: st,
                                  onStatusChanged: (newStatus) {
                                    setState(() => st.status = newStatus);
                                  },
                                  onActiveChanged: (v) {
                                    setState(() => st.activeMarks = v);
                                  },
                                  onDisruptiveChanged: (v) {
                                    setState(() => st.disruptiveMarks = v);
                                  },
                                );
                              },
                            ),
                            const SizedBox(height: 18),
                            const Text('Materi Pembelajaran', style: TextStyle(fontSize: 13, fontWeight: FontWeight.bold, color: AppColors.gray700)),
                            const SizedBox(height: 6),
                            TextField(
                              controller: _materiCtrl,
                              decoration: const InputDecoration(
                                hintText: 'Materi yang diajarkan',
                                border: OutlineInputBorder(),
                                contentPadding: EdgeInsets.all(10),
                              ),
                            ),
                            const SizedBox(height: 14),
                            const Text('Aktivitas Pembelajaran', style: TextStyle(fontSize: 13, fontWeight: FontWeight.bold, color: AppColors.gray700)),
                            const SizedBox(height: 6),
                            TextField(
                              controller: _aktivCtrl,
                              maxLines: 2,
                              decoration: const InputDecoration(
                                hintText: 'Aktivitas siswa',
                                border: OutlineInputBorder(),
                                contentPadding: EdgeInsets.all(10),
                              ),
                            ),
                            const SizedBox(height: 14),
                            const Text('Catatan Tambahan', style: TextStyle(fontSize: 13, fontWeight: FontWeight.bold, color: AppColors.gray700)),
                            const SizedBox(height: 6),
                            TextField(
                              controller: _notesCtrl,
                              maxLines: 2,
                              decoration: const InputDecoration(
                                hintText: 'Catatan guru',
                                border: OutlineInputBorder(),
                                contentPadding: EdgeInsets.all(10),
                              ),
                            ),
                          ],
                        ),
                      ),
          ),
          Container(
            padding: const EdgeInsets.all(16),
            decoration: const BoxDecoration(
              color: Colors.white,
              border: Border(top: BorderSide(color: AppColors.gray200)),
            ),
            child: SizedBox(
              width: double.infinity,
              height: 44,
              child: ElevatedButton(
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.blue600,
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                ),
                onPressed: _saving || _loading ? null : _save,
                child: _saving
                    ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2))
                    : const Text('Simpan Perubahan', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
