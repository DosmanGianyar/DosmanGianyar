import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../services/api_client.dart';
import '../../services/guru_service.dart';
import '../../theme/app_colors.dart';

class GuruClassActivityRecapScreen extends StatefulWidget {
  final int? initialClassId;
  final int? initialSubjectId;

  const GuruClassActivityRecapScreen({
    super.key,
    this.initialClassId,
    this.initialSubjectId,
  });

  @override
  State<GuruClassActivityRecapScreen> createState() =>
      _GuruClassActivityRecapScreenState();
}

class _GuruClassActivityRecapScreenState
    extends State<GuruClassActivityRecapScreen> {
  bool _loading = true;
  String? _error;

  List<Map<String, dynamic>> _classes = [];
  int? _selectedClassId;
  int? _selectedSubjectId;
  int? _selectedMonth; // null = semua bulan
  int _selectedYear = DateTime.now().year;

  // Konversi nilai opsional (default OFF — hanya tampil checklist ✓ & silang ✗)
  bool _showScore = false;
  int _baseScore = 75;
  int _activeWeight = 2;
  int _disruptiveWeight = 3;

  String _sortBy = 'name'; // name | active | disruptive
  String _periodLabel = '';
  String? _pdfUrl;
  Map<String, dynamic> _summary = {};
  List<Map<String, dynamic>> _students = [];

  static const _monthNames = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
  ];

  @override
  void initState() {
    super.initState();
    _selectedClassId = widget.initialClassId;
    _selectedSubjectId = widget.initialSubjectId;
    _init();
  }

  Future<void> _init() async {
    try {
      final clsData = await GuruService.getTeachingClasses();
      final homeroom = clsData['homeroom_class'] as Map<String, dynamic>?;
      final rawTeaching = (clsData['teaching_classes'] as List<dynamic>? ?? [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();

      final list = <Map<String, dynamic>>[];
      final seen = <String>{};
      if (homeroom != null && homeroom['id'] != null) {
        final key = '${homeroom['id']}_null';
        seen.add(key);
        list.add({
          'id': homeroom['id'] as int,
          'name': '${homeroom['name']} (Wali Kelas)',
          'subject_id': null,
        });
      }
      for (final c in rawTeaching) {
        final id = c['id'] as int?;
        if (id == null) continue;
        final sid = c['subject_id'] as int?;
        final key = '${id}_$sid';
        if (seen.add(key)) {
          final subj = (c['subject_name'] as String?) ?? '';
          list.add({
            'id': id,
            'name': subj.isNotEmpty && subj != '—' ? '${c['name']} — $subj' : '${c['name']}',
            'subject_id': sid,
          });
        }
      }

      if (mounted) {
        setState(() {
          _classes = list;
          if (_selectedClassId == null && list.isNotEmpty) {
            _selectedClassId = list.first['id'] as int;
            _selectedSubjectId = list.first['subject_id'] as int?;
          }
        });
      }
    } catch (_) {}
    await _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final data = await GuruService.getClassActivityRecap(
        classId: _selectedClassId,
        subjectId: _selectedSubjectId,
        month: _selectedMonth,
        year: _selectedYear,
        baseScore: _baseScore,
        activeWeight: _activeWeight,
        disruptiveWeight: _disruptiveWeight,
        withScore: _showScore,
      );
      if (!mounted) return;
      setState(() {
        _periodLabel = (data['period_label'] as String?) ?? '';
        _pdfUrl = data['pdf_url'] as String?;
        _summary = Map<String, dynamic>.from(data['summary'] as Map? ?? {});
        _students = (data['students'] as List<dynamic>? ?? [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
      });
    } catch (e) {
      if (mounted) setState(() => _error = ApiClient.extractError(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _downloadPdf() async {
    await _load(); // pastikan pdf_url memuat parameter with_score terbaru
    final url = _pdfUrl;
    if (url == null || url.isEmpty) return;
    final ok = await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
    if (!ok && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Tidak dapat membuka tautan PDF.'),
          backgroundColor: AppColors.red500,
        ),
      );
    }
  }

  List<Map<String, dynamic>> get _sortedStudents {
    final copy = List<Map<String, dynamic>>.from(_students);
    if (_sortBy == 'active') {
      copy.sort((a, b) => ((b['total_active'] as int?) ?? 0)
          .compareTo((a['total_active'] as int?) ?? 0));
    } else if (_sortBy == 'disruptive') {
      copy.sort((a, b) => ((b['total_disruptive'] as int?) ?? 0)
          .compareTo((a['total_disruptive'] as int?) ?? 0));
    } else {
      copy.sort((a, b) => ((a['name'] as String?) ?? '')
          .compareTo((b['name'] as String?) ?? ''));
    }
    return copy;
  }

  int _computeScore(int act, int dis) {
    final raw = _baseScore + (act * _activeWeight) - (dis * _disruptiveWeight);
    return raw.clamp(0, 100);
  }

  @override
  Widget build(BuildContext context) {
    final totalActive = (_summary['total_active'] as int?) ?? 0;
    final totalDisruptive = (_summary['total_disruptive'] as int?) ?? 0;
    final totalStudents = (_summary['total_students'] as int?) ?? 0;
    final visible = _sortedStudents;

    return Scaffold(
      backgroundColor: AppColors.slate100,
      appBar: AppBar(
        title: const Text(
          'Rekap Keaktifan Kelas (✓ / ✗)',
          style: TextStyle(fontSize: 15.5, fontWeight: FontWeight.w700),
        ),
        backgroundColor: AppColors.blue700,
        foregroundColor: Colors.white,
        elevation: 0,
        actions: [
          if (_pdfUrl != null && _pdfUrl!.isNotEmpty)
            IconButton(
              onPressed: _downloadPdf,
              tooltip: 'Cetak / Download PDF Rekap',
              icon: const Icon(Icons.picture_as_pdf_rounded),
            ),
          IconButton(
            onPressed: _load,
            tooltip: 'Muat Ulang',
            icon: const Icon(Icons.refresh_rounded),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(14),
          children: [
            // Filter Kelas & Bulan
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: AppColors.gray200),
              ),
              child: Column(
                children: [
                  if (_classes.isNotEmpty)
                    DropdownButtonFormField<String>(
                      initialValue: '${_selectedClassId}_$_selectedSubjectId',
                      isExpanded: true,
                      decoration: const InputDecoration(
                        labelText: 'Kelas & Mata Pelajaran',
                        isDense: true,
                        border: OutlineInputBorder(),
                      ),
                      items: _classes
                          .map((c) => DropdownMenuItem<String>(
                                value: '${c['id']}_${c['subject_id']}',
                                child: Text(
                                  '${c['name']}',
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(fontSize: 13),
                                ),
                              ))
                          .toList(),
                      onChanged: (val) {
                        if (val == null) return;
                        final parts = val.split('_');
                        setState(() {
                          _selectedClassId = int.tryParse(parts[0]);
                          _selectedSubjectId =
                              parts.length > 1 && parts[1] != 'null'
                                  ? int.tryParse(parts[1])
                                  : null;
                        });
                        _load();
                      },
                    ),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Expanded(
                        flex: 3,
                        child: DropdownButtonFormField<int?>(
                          initialValue: _selectedMonth,
                          isExpanded: true,
                          decoration: const InputDecoration(
                            labelText: 'Periode Bulan',
                            isDense: true,
                            border: OutlineInputBorder(),
                          ),
                          items: [
                            const DropdownMenuItem<int?>(
                              value: null,
                              child: Text('Semua Bulan (1 Tahun)',
                                  style: TextStyle(fontSize: 12.5)),
                            ),
                            ...List.generate(
                              12,
                              (i) => DropdownMenuItem<int?>(
                                value: i + 1,
                                child: Text(_monthNames[i],
                                    style: const TextStyle(fontSize: 12.5)),
                              ),
                            ),
                          ],
                          onChanged: (val) {
                            setState(() => _selectedMonth = val);
                            _load();
                          },
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        flex: 2,
                        child: DropdownButtonFormField<int>(
                          initialValue: _selectedYear,
                          isExpanded: true,
                          decoration: const InputDecoration(
                            labelText: 'Tahun',
                            isDense: true,
                            border: OutlineInputBorder(),
                          ),
                          items: List.generate(3, (i) {
                            final y = DateTime.now().year - i;
                            return DropdownMenuItem<int>(
                              value: y,
                              child: Text('$y', style: const TextStyle(fontSize: 12.5)),
                            );
                          }),
                          onChanged: (val) {
                            if (val != null) {
                              setState(() => _selectedYear = val);
                              _load();
                            }
                          },
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 10),

            // Ringkasan Total ✓ dan ✗
            Container(
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                gradient: AppColors.loginGradient,
                borderRadius: BorderRadius.circular(14),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (_periodLabel.isNotEmpty)
                    Text(
                      _periodLabel,
                      style: TextStyle(
                        color: Colors.white.withValues(alpha: 0.85),
                        fontSize: 11.5,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      _RecapStat(label: 'Siswa', value: '$totalStudents', color: Colors.white),
                      const SizedBox(width: 8),
                      _RecapStat(
                          label: 'Total Aktif (✓)',
                          value: '$totalActive',
                          color: const Color(0xFF86EFAC)),
                      const SizedBox(width: 8),
                      _RecapStat(
                          label: 'Total Silang (✗)',
                          value: '$totalDisruptive',
                          color: const Color(0xFFFCA5A5)),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 10),

            // Toggle Konversi Nilai Opsional
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: AppColors.gray200),
              ),
              child: Column(
                children: [
                  SwitchListTile(
                    contentPadding: EdgeInsets.zero,
                    dense: true,
                    title: const Text(
                      'Tampilkan Konversi Nilai (Opsional)',
                      style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
                    ),
                    subtitle: const Text(
                      'Nonaktifkan jika cukup melihat jumlah checklist ✓ & silang ✗',
                      style: TextStyle(fontSize: 11, color: AppColors.gray500),
                    ),
                    value: _showScore,
                    onChanged: (v) => setState(() => _showScore = v),
                  ),
                  if (_showScore) ...[
                    const Divider(height: 8),
                    Row(
                      children: [
                        _MiniStepper(
                          label: 'Dasar',
                          value: _baseScore,
                          onMinus: () => setState(() => _baseScore = (_baseScore - 5).clamp(0, 100)),
                          onPlus: () => setState(() => _baseScore = (_baseScore + 5).clamp(0, 100)),
                        ),
                        const SizedBox(width: 6),
                        _MiniStepper(
                          label: 'Bobot ✓',
                          value: _activeWeight,
                          prefix: '+',
                          onMinus: () => setState(() => _activeWeight = (_activeWeight - 1).clamp(0, 20)),
                          onPlus: () => setState(() => _activeWeight = (_activeWeight + 1).clamp(0, 20)),
                        ),
                        const SizedBox(width: 6),
                        _MiniStepper(
                          label: 'Bobot ✗',
                          value: _disruptiveWeight,
                          prefix: '-',
                          onMinus: () => setState(() => _disruptiveWeight = (_disruptiveWeight - 1).clamp(0, 20)),
                          onPlus: () => setState(() => _disruptiveWeight = (_disruptiveWeight + 1).clamp(0, 20)),
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                  ],
                ],
              ),
            ),
            const SizedBox(height: 10),

            // Sort chips
            Wrap(
              spacing: 8,
              children: [
                ChoiceChip(
                  label: const Text('Urut Abjad'),
                  selected: _sortBy == 'name',
                  onSelected: (_) => setState(() => _sortBy = 'name'),
                ),
                ChoiceChip(
                  label: const Text('Paling Aktif (✓)'),
                  selected: _sortBy == 'active',
                  onSelected: (_) => setState(() => _sortBy = 'active'),
                ),
                ChoiceChip(
                  label: const Text('Terbanyak Silang (✗)'),
                  selected: _sortBy == 'disruptive',
                  onSelected: (_) => setState(() => _sortBy = 'disruptive'),
                ),
              ],
            ),
            const SizedBox(height: 10),

            if (_loading)
              const Padding(
                padding: EdgeInsets.all(32),
                child: Center(child: CircularProgressIndicator()),
              )
            else if (_error != null)
              Center(
                child: Padding(
                  padding: const EdgeInsets.all(20),
                  child: Text(_error!, style: const TextStyle(color: AppColors.red500)),
                ),
              )
            else if (visible.isEmpty)
              Container(
                padding: const EdgeInsets.all(24),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(14),
                ),
                child: const Text(
                  'Belum ada data siswa pada kelas ini.',
                  textAlign: TextAlign.center,
                  style: TextStyle(fontSize: 12.5, color: AppColors.gray500),
                ),
              )
            else
              ...List.generate(visible.length, (idx) {
                final s = visible[idx];
                final act = (s['total_active'] as int?) ?? 0;
                final dis = (s['total_disruptive'] as int?) ?? 0;
                final score = _computeScore(act, dis);

                return Container(
                  margin: const EdgeInsets.only(bottom: 7),
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: AppColors.gray200),
                  ),
                  child: Row(
                    children: [
                      SizedBox(
                        width: 24,
                        child: Text(
                          '${idx + 1}.',
                          style: const TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w700,
                            color: AppColors.gray500,
                          ),
                        ),
                      ),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              (s['name'] as String?) ?? 'Siswa',
                              style: const TextStyle(
                                fontSize: 13,
                                fontWeight: FontWeight.w700,
                                color: AppColors.gray800,
                              ),
                            ),
                            Text(
                              'NIS: ${s['nis'] ?? '—'}',
                              style: const TextStyle(
                                fontSize: 11,
                                color: AppColors.gray500,
                              ),
                            ),
                          ],
                        ),
                      ),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                        decoration: BoxDecoration(
                          color: act > 0 ? AppColors.emerald50 : AppColors.gray100,
                          borderRadius: BorderRadius.circular(8),
                          border: Border.all(
                            color: act > 0 ? AppColors.emerald200 : AppColors.gray200,
                          ),
                        ),
                        child: Text(
                          '✓ $act',
                          style: TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w800,
                            color: act > 0 ? AppColors.emerald700 : AppColors.gray400,
                          ),
                        ),
                      ),
                      const SizedBox(width: 6),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                        decoration: BoxDecoration(
                          color: dis > 0 ? const Color(0xFFFEE2E2) : AppColors.gray100,
                          borderRadius: BorderRadius.circular(8),
                          border: Border.all(
                            color: dis > 0 ? const Color(0xFFFECACA) : AppColors.gray200,
                          ),
                        ),
                        child: Text(
                          '✗ $dis',
                          style: TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w800,
                            color: dis > 0 ? const Color(0xFFB91C1C) : AppColors.gray400,
                          ),
                        ),
                      ),
                      if (_showScore) ...[
                        const SizedBox(width: 6),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                          decoration: BoxDecoration(
                            color: AppColors.blue50,
                            borderRadius: BorderRadius.circular(8),
                            border: Border.all(color: AppColors.blue200),
                          ),
                          child: Text(
                            '$score',
                            style: const TextStyle(
                              fontSize: 12,
                              fontWeight: FontWeight.w800,
                              color: AppColors.blue700,
                            ),
                          ),
                        ),
                      ],
                    ],
                  ),
                );
              }),
          ],
        ),
      ),
    );
  }
}

class _RecapStat extends StatelessWidget {
  final String label;
  final String value;
  final Color color;

  const _RecapStat({required this.label, required this.value, required this.color});

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 8),
        decoration: BoxDecoration(
          color: Colors.white.withValues(alpha: 0.14),
          borderRadius: BorderRadius.circular(10),
        ),
        child: Column(
          children: [
            Text(value,
                style: TextStyle(
                    color: color, fontSize: 17, fontWeight: FontWeight.w800)),
            Text(label,
                textAlign: TextAlign.center,
                style: TextStyle(
                    color: Colors.white.withValues(alpha: 0.85),
                    fontSize: 10,
                    fontWeight: FontWeight.w600)),
          ],
        ),
      ),
    );
  }
}

class _MiniStepper extends StatelessWidget {
  final String label;
  final int value;
  final String prefix;
  final VoidCallback onMinus;
  final VoidCallback onPlus;

  const _MiniStepper({
    required this.label,
    required this.value,
    this.prefix = '',
    required this.onMinus,
    required this.onPlus,
  });

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 4),
        decoration: BoxDecoration(
          color: AppColors.slate100,
          borderRadius: BorderRadius.circular(8),
        ),
        child: Column(
          children: [
            Text(label,
                style: const TextStyle(
                    fontSize: 10, fontWeight: FontWeight.w600, color: AppColors.gray600)),
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                InkWell(
                  onTap: onMinus,
                  child: const Padding(
                    padding: EdgeInsets.all(2),
                    child: Icon(Icons.remove_circle_outline, size: 16),
                  ),
                ),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 4),
                  child: Text('$prefix$value',
                      style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800)),
                ),
                InkWell(
                  onTap: onPlus,
                  child: const Padding(
                    padding: EdgeInsets.all(2),
                    child: Icon(Icons.add_circle_outline, size: 16),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
