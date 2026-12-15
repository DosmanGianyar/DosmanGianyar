import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../services/api_client.dart';
import '../../services/guru_service.dart';
import '../../theme/app_colors.dart';

class GuruHomeroomExtracurricularScreen extends StatefulWidget {
  const GuruHomeroomExtracurricularScreen({super.key});

  @override
  State<GuruHomeroomExtracurricularScreen> createState() =>
      _GuruHomeroomExtracurricularScreenState();
}

class _GuruHomeroomExtracurricularScreenState
    extends State<GuruHomeroomExtracurricularScreen> {
  bool _loading = true;
  String? _error;
  bool _hasClass = false;
  String _emptyMessage = '';
  int? _selectedClassId;
  String _className = '';
  String _homeroomTeacher = '';
  String? _pdfUrl;
  List<Map<String, dynamic>> _availableClasses = [];
  Map<String, dynamic> _summary = {};
  List<Map<String, dynamic>> _students = [];

  String _filter = 'all'; // all | with | without
  String _search = '';
  final _searchCtrl = TextEditingController();

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _load({int? classId}) async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final data = await GuruService.getHomeroomExtracurriculars(
        classId: classId ?? _selectedClassId,
      );
      if (!mounted) return;
      final cls = data['class'] as Map<String, dynamic>?;
      setState(() {
        _hasClass = data['has_class'] == true;
        _emptyMessage = (data['message'] as String?) ??
            'Anda belum ditetapkan sebagai Wali Kelas.';
        _selectedClassId = cls?['id'] as int?;
        _className = (cls?['name'] as String?) ?? '';
        _homeroomTeacher = (data['homeroom_teacher'] as String?) ?? '';
        _pdfUrl = data['pdf_url'] as String?;
        _availableClasses = (data['available_classes'] as List<dynamic>? ?? [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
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
    final url = _pdfUrl;
    if (url == null || url.isEmpty) return;
    final uri = Uri.parse(url);
    final ok = await launchUrl(uri, mode: LaunchMode.externalApplication);
    if (!ok && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Tidak dapat membuka tautan PDF.'),
          backgroundColor: AppColors.red500,
        ),
      );
    }
  }

  List<Map<String, dynamic>> get _filteredStudents {
    final q = _search.trim().toLowerCase();
    return _students.where((s) {
      final totalExtras = (s['total_extras'] as int?) ?? 0;
      if (_filter == 'with' && totalExtras == 0) return false;
      if (_filter == 'without' && totalExtras > 0) return false;

      if (q.isEmpty) return true;
      final name = (s['name'] as String? ?? '').toLowerCase();
      final nis = (s['nis'] as String? ?? '').toLowerCase();
      final extras = (s['extracurriculars'] as List<dynamic>? ?? [])
          .whereType<Map>()
          .map((e) => (e['name'] as String? ?? '').toLowerCase())
          .join(' ');
      return name.contains(q) || nis.contains(q) || extras.contains(q);
    }).toList();
  }

  @override
  Widget build(BuildContext context) {
    final total = (_summary['total_students'] as int?) ?? 0;
    final withExtra = (_summary['students_with_extra'] as int?) ?? 0;
    final withoutExtra = (_summary['students_without_extra'] as int?) ?? 0;
    final visible = _filteredStudents;

    return Scaffold(
      backgroundColor: AppColors.slate100,
      appBar: AppBar(
        title: Text(
          _className.isNotEmpty
              ? 'Ekstrakurikuler Kelas $_className'
              : 'Ekstrakurikuler Kelas Wali',
          style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
        ),
        backgroundColor: AppColors.blue700,
        foregroundColor: Colors.white,
        elevation: 0,
        actions: [
          if (_hasClass && _pdfUrl != null && _pdfUrl!.isNotEmpty)
            IconButton(
              onPressed: _downloadPdf,
              tooltip: 'Download PDF Daftar Ekstra Siswa',
              icon: const Icon(Icons.picture_as_pdf_rounded),
            ),
          IconButton(
            onPressed: () => _load(),
            tooltip: 'Muat Ulang',
            icon: const Icon(Icons.refresh_rounded),
          ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Icon(Icons.error_outline_rounded,
                            size: 42, color: AppColors.red500),
                        const SizedBox(height: 10),
                        Text(_error!, textAlign: TextAlign.center),
                        const SizedBox(height: 12),
                        FilledButton(
                          onPressed: () => _load(),
                          child: const Text('Coba Lagi'),
                        ),
                      ],
                    ),
                  ),
                )
              : !_hasClass
                  ? Center(
                      child: Padding(
                        padding: const EdgeInsets.all(28),
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            const Icon(Icons.school_outlined,
                                size: 48, color: AppColors.gray400),
                            const SizedBox(height: 10),
                            Text(
                              _emptyMessage,
                              textAlign: TextAlign.center,
                              style: const TextStyle(
                                fontSize: 13.5,
                                color: AppColors.gray600,
                              ),
                            ),
                          ],
                        ),
                      ),
                    )
                  : RefreshIndicator(
                      onRefresh: () => _load(),
                      child: ListView(
                        padding: const EdgeInsets.all(14),
                        children: [
                          // Dropdown kelas jika admin/kesiswaan bisa lihat semua kelas
                          if (_availableClasses.length > 1) ...[
                            Container(
                              padding: const EdgeInsets.symmetric(
                                  horizontal: 12, vertical: 4),
                              decoration: BoxDecoration(
                                color: Colors.white,
                                borderRadius: BorderRadius.circular(12),
                                border: Border.all(color: AppColors.gray200),
                              ),
                              child: DropdownButtonHideUnderline(
                                child: DropdownButton<int>(
                                  isExpanded: true,
                                  value: _selectedClassId,
                                  items: _availableClasses
                                      .map((c) => DropdownMenuItem<int>(
                                            value: c['id'] as int,
                                            child: Text(
                                              'Kelas ${c['name']}',
                                              style: const TextStyle(
                                                fontSize: 13.5,
                                                fontWeight: FontWeight.w600,
                                              ),
                                            ),
                                          ))
                                      .toList(),
                                  onChanged: (val) {
                                    if (val != null) _load(classId: val);
                                  },
                                ),
                              ),
                            ),
                            const SizedBox(height: 10),
                          ],

                          // Ringkasan Statistik
                          Container(
                            padding: const EdgeInsets.all(14),
                            decoration: BoxDecoration(
                              gradient: AppColors.loginGradient,
                              borderRadius: BorderRadius.circular(16),
                            ),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  'Kelas $_className',
                                  style: const TextStyle(
                                    color: Colors.white,
                                    fontSize: 16,
                                    fontWeight: FontWeight.w800,
                                  ),
                                ),
                                if (_homeroomTeacher.isNotEmpty)
                                  Text(
                                    'Wali Kelas: $_homeroomTeacher',
                                    style: TextStyle(
                                      color: Colors.white.withValues(alpha: 0.85),
                                      fontSize: 12,
                                    ),
                                  ),
                                const SizedBox(height: 12),
                                Row(
                                  children: [
                                    _StatBox(
                                        label: 'Total Siswa',
                                        value: '$total',
                                        color: Colors.white),
                                    const SizedBox(width: 8),
                                    _StatBox(
                                        label: 'Sudah Pilih',
                                        value: '$withExtra',
                                        color: const Color(0xFF86EFAC)),
                                    const SizedBox(width: 8),
                                    _StatBox(
                                        label: 'Belum Pilih',
                                        value: '$withoutExtra',
                                        color: const Color(0xFFFDE68A)),
                                  ],
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(height: 12),

                          // Pencarian & Filter
                          TextField(
                            controller: _searchCtrl,
                            onChanged: (v) => setState(() => _search = v),
                            decoration: InputDecoration(
                              hintText: 'Cari nama siswa, NIS, atau nama ekstra...',
                              hintStyle: const TextStyle(fontSize: 12.5),
                              prefixIcon: const Icon(Icons.search_rounded, size: 20),
                              suffixIcon: _search.isNotEmpty
                                  ? IconButton(
                                      icon: const Icon(Icons.close_rounded, size: 18),
                                      onPressed: () {
                                        _searchCtrl.clear();
                                        setState(() => _search = '');
                                      },
                                    )
                                  : null,
                              filled: true,
                              fillColor: Colors.white,
                              contentPadding: const EdgeInsets.symmetric(
                                  horizontal: 12, vertical: 10),
                              border: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(12),
                                borderSide: const BorderSide(color: AppColors.gray200),
                              ),
                              enabledBorder: OutlineInputBorder(
                                borderRadius: BorderRadius.circular(12),
                                borderSide: const BorderSide(color: AppColors.gray200),
                              ),
                            ),
                          ),
                          const SizedBox(height: 10),

                          Wrap(
                            spacing: 8,
                            children: [
                              ChoiceChip(
                                label: Text('Semua ($total)'),
                                selected: _filter == 'all',
                                onSelected: (_) => setState(() => _filter = 'all'),
                              ),
                              ChoiceChip(
                                label: Text('Sudah Ikut ($withExtra)'),
                                selected: _filter == 'with',
                                onSelected: (_) => setState(() => _filter = 'with'),
                              ),
                              ChoiceChip(
                                label: Text('Belum Ikut ($withoutExtra)'),
                                selected: _filter == 'without',
                                onSelected: (_) => setState(() => _filter = 'without'),
                              ),
                            ],
                          ),
                          const SizedBox(height: 10),

                          if (visible.isEmpty)
                            Container(
                              padding: const EdgeInsets.all(24),
                              decoration: BoxDecoration(
                                color: Colors.white,
                                borderRadius: BorderRadius.circular(14),
                              ),
                              child: const Text(
                                'Tidak ada siswa yang cocok dengan filter.',
                                textAlign: TextAlign.center,
                                style: TextStyle(
                                    fontSize: 12.5, color: AppColors.gray500),
                              ),
                            )
                          else
                            ...List.generate(visible.length, (idx) {
                              final s = visible[idx];
                              final extras =
                                  (s['extracurriculars'] as List<dynamic>? ?? [])
                                      .whereType<Map>()
                                      .map((e) => Map<String, dynamic>.from(e))
                                      .toList();

                              return Container(
                                margin: const EdgeInsets.only(bottom: 8),
                                padding: const EdgeInsets.all(12),
                                decoration: BoxDecoration(
                                  color: Colors.white,
                                  borderRadius: BorderRadius.circular(14),
                                  border: Border.all(
                                    color: extras.isEmpty
                                        ? const Color(0xFFFDE68A)
                                        : AppColors.gray200,
                                  ),
                                ),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      children: [
                                        CircleAvatar(
                                          radius: 14,
                                          backgroundColor: extras.isEmpty
                                              ? const Color(0xFFFEF3C7)
                                              : AppColors.blue50,
                                          child: Text(
                                            '${idx + 1}',
                                            style: TextStyle(
                                              fontSize: 11,
                                              fontWeight: FontWeight.w800,
                                              color: extras.isEmpty
                                                  ? const Color(0xFFB45309)
                                                  : AppColors.blue700,
                                            ),
                                          ),
                                        ),
                                        const SizedBox(width: 10),
                                        Expanded(
                                          child: Column(
                                            crossAxisAlignment:
                                                CrossAxisAlignment.start,
                                            children: [
                                              Text(
                                                (s['name'] as String?) ?? 'Siswa',
                                                style: const TextStyle(
                                                  fontSize: 13.5,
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
                                          padding: const EdgeInsets.symmetric(
                                              horizontal: 8, vertical: 3),
                                          decoration: BoxDecoration(
                                            color: extras.isEmpty
                                                ? const Color(0xFFFEF3C7)
                                                : AppColors.emerald50,
                                            borderRadius: BorderRadius.circular(99),
                                          ),
                                          child: Text(
                                            extras.isEmpty
                                                ? 'Belum'
                                                : '${extras.length} Ekstra',
                                            style: TextStyle(
                                              fontSize: 10.5,
                                              fontWeight: FontWeight.w700,
                                              color: extras.isEmpty
                                                  ? const Color(0xFFB45309)
                                                  : AppColors.emerald700,
                                            ),
                                          ),
                                        ),
                                      ],
                                    ),
                                    const SizedBox(height: 8),
                                    if (extras.isEmpty)
                                      const Text(
                                        'Belum memilih ekstrakurikuler',
                                        style: TextStyle(
                                          fontSize: 11.5,
                                          fontStyle: FontStyle.italic,
                                          color: Color(0xFFB45309),
                                        ),
                                      )
                                    else
                                      Wrap(
                                        spacing: 6,
                                        runSpacing: 6,
                                        children: extras.map((ex) {
                                          final isPending =
                                              ex['status'] == 'pending_join';
                                          final isOrg = ex['is_org'] == true;
                                          return Container(
                                            padding: const EdgeInsets.symmetric(
                                                horizontal: 9, vertical: 4),
                                            decoration: BoxDecoration(
                                              color: isPending
                                                  ? const Color(0xFFFEF3C7)
                                                  : isOrg
                                                      ? const Color(0xFFEDE9FE)
                                                      : AppColors.blue50,
                                              borderRadius:
                                                  BorderRadius.circular(8),
                                              border: Border.all(
                                                color: isPending
                                                    ? const Color(0xFFFCD34D)
                                                    : isOrg
                                                        ? const Color(0xFFC4B5FD)
                                                        : AppColors.blue200,
                                              ),
                                            ),
                                            child: Text(
                                              isPending
                                                  ? '${ex['name']} (Menunggu)'
                                                  : '${ex['name']}',
                                              style: TextStyle(
                                                fontSize: 11.5,
                                                fontWeight: FontWeight.w600,
                                                color: isPending
                                                    ? const Color(0xFF92400E)
                                                    : isOrg
                                                        ? const Color(0xFF5B21B6)
                                                        : AppColors.blue700,
                                              ),
                                            ),
                                          );
                                        }).toList(),
                                      ),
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

class _StatBox extends StatelessWidget {
  final String label;
  final String value;
  final Color color;

  const _StatBox({
    required this.label,
    required this.value,
    required this.color,
  });

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 10),
        decoration: BoxDecoration(
          color: Colors.white.withValues(alpha: 0.14),
          borderRadius: BorderRadius.circular(10),
        ),
        child: Column(
          children: [
            Text(
              value,
              style: TextStyle(
                color: color,
                fontSize: 18,
                fontWeight: FontWeight.w800,
              ),
            ),
            Text(
              label,
              style: TextStyle(
                color: Colors.white.withValues(alpha: 0.85),
                fontSize: 10.5,
                fontWeight: FontWeight.w600,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
