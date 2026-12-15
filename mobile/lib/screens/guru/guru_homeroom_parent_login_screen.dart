import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../services/api_client.dart';
import '../../services/guru_service.dart';
import '../../theme/app_colors.dart';

class GuruHomeroomParentLoginScreen extends StatefulWidget {
  const GuruHomeroomParentLoginScreen({super.key});

  @override
  State<GuruHomeroomParentLoginScreen> createState() =>
      _GuruHomeroomParentLoginScreenState();
}

class _GuruHomeroomParentLoginScreenState
    extends State<GuruHomeroomParentLoginScreen> {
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

  String _filter = 'all'; // all | logged_in | not_logged_in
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
      final data = await GuruService.getHomeroomParentLogins(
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
      final hasLoggedIn = s['has_logged_in'] == true;
      if (_filter == 'logged_in' && !hasLoggedIn) return false;
      if (_filter == 'not_logged_in' && hasLoggedIn) return false;

      if (q.isEmpty) return true;
      final name = (s['name'] as String? ?? '').toLowerCase();
      final nis = (s['nis'] as String? ?? '').toLowerCase();
      final parentName = (s['parent_name'] as String? ?? '').toLowerCase();
      final parentPhone = (s['parent_phone'] as String? ?? '').toLowerCase();
      return name.contains(q) ||
          nis.contains(q) ||
          parentName.contains(q) ||
          parentPhone.contains(q);
    }).toList();
  }

  @override
  Widget build(BuildContext context) {
    final total = (_summary['total_students'] as int?) ?? 0;
    final loggedIn = (_summary['logged_in_count'] as int?) ?? 0;
    final notLoggedIn = ((_summary['not_logged_in_count'] as int?) ?? 0) +
        ((_summary['no_account_count'] as int?) ?? 0);
    final visible = _filteredStudents;

    return Scaffold(
      backgroundColor: AppColors.slate100,
      appBar: AppBar(
        title: Text(
          _className.isNotEmpty
              ? 'Login Ortu Kelas $_className'
              : 'Status Login Akun Ortu',
          style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
        ),
        backgroundColor: AppColors.blue700,
        foregroundColor: Colors.white,
        elevation: 0,
        actions: [
          if (_hasClass && _pdfUrl != null && _pdfUrl!.isNotEmpty)
            IconButton(
              onPressed: _downloadPdf,
              tooltip: 'Download Rekap PDF (Opsional)',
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
                            const Icon(Icons.family_restroom_rounded,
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
                                    _StatTile(
                                      label: 'Total Siswa',
                                      value: '$total',
                                      color: Colors.white,
                                    ),
                                    const SizedBox(width: 8),
                                    _StatTile(
                                      label: 'Sudah Login',
                                      value: '$loggedIn',
                                      color: const Color(0xFF86EFAC),
                                    ),
                                    const SizedBox(width: 8),
                                    _StatTile(
                                      label: 'Belum Login',
                                      value: '$notLoggedIn',
                                      color: const Color(0xFFFCA5A5),
                                    ),
                                  ],
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(height: 12),

                          // Pencarian
                          TextField(
                            controller: _searchCtrl,
                            onChanged: (v) => setState(() => _search = v),
                            decoration: InputDecoration(
                              hintText: 'Cari nama siswa, nama orang tua, atau NIS...',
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
                                label: Text('Sudah Login ($loggedIn)'),
                                selected: _filter == 'logged_in',
                                onSelected: (_) =>
                                    setState(() => _filter = 'logged_in'),
                              ),
                              ChoiceChip(
                                label: Text('Belum Login ($notLoggedIn)'),
                                selected: _filter == 'not_logged_in',
                                onSelected: (_) =>
                                    setState(() => _filter = 'not_logged_in'),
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
                                'Tidak ada data yang cocok dengan filter.',
                                textAlign: TextAlign.center,
                                style: TextStyle(
                                    fontSize: 12.5, color: AppColors.gray500),
                              ),
                            )
                          else
                            ...List.generate(visible.length, (idx) {
                              final s = visible[idx];
                              final statusKey = (s['status_key'] as String?) ?? 'not_logged_in';
                              final statusLabel = (s['status_label'] as String?) ?? 'Belum Login';
                              final isLogged = statusKey == 'logged_in';
                              final isNoAccount = statusKey == 'no_account';
                              final lastLoginHuman = (s['last_login_human'] as String?) ?? '';
                              final parentName = (s['parent_name'] as String?) ?? '—';
                              final parentRelation =
                                  (s['parent_relation_label'] as String?) ?? 'Orang Tua';
                              final parentPhone = (s['parent_phone'] as String?) ?? '—';

                              final badgeBg = isLogged
                                  ? AppColors.emerald50
                                  : isNoAccount
                                      ? AppColors.gray100
                                      : const Color(0xFFFEE2E2);
                              final badgeBorder = isLogged
                                  ? AppColors.emerald200
                                  : isNoAccount
                                      ? AppColors.gray200
                                      : const Color(0xFFFECACA);
                              final badgeFg = isLogged
                                  ? AppColors.emerald700
                                  : isNoAccount
                                      ? AppColors.gray600
                                      : const Color(0xFFB91C1C);

                              return Container(
                                margin: const EdgeInsets.only(bottom: 8),
                                padding: const EdgeInsets.all(12),
                                decoration: BoxDecoration(
                                  color: Colors.white,
                                  borderRadius: BorderRadius.circular(14),
                                  border: Border.all(
                                    color: isLogged
                                        ? AppColors.emerald200
                                        : AppColors.gray200,
                                  ),
                                ),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        CircleAvatar(
                                          radius: 14,
                                          backgroundColor: badgeBg,
                                          child: Text(
                                            '${idx + 1}',
                                            style: TextStyle(
                                              fontSize: 11,
                                              fontWeight: FontWeight.w800,
                                              color: badgeFg,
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
                                              horizontal: 9, vertical: 4),
                                          decoration: BoxDecoration(
                                            color: badgeBg,
                                            borderRadius: BorderRadius.circular(99),
                                            border: Border.all(color: badgeBorder),
                                          ),
                                          child: Row(
                                            mainAxisSize: MainAxisSize.min,
                                            children: [
                                              Icon(
                                                isLogged
                                                    ? Icons.check_circle_rounded
                                                    : isNoAccount
                                                        ? Icons.person_off_outlined
                                                        : Icons.schedule_rounded,
                                                size: 12,
                                                color: badgeFg,
                                              ),
                                              const SizedBox(width: 4),
                                              Text(
                                                statusLabel,
                                                style: TextStyle(
                                                  fontSize: 10.5,
                                                  fontWeight: FontWeight.w700,
                                                  color: badgeFg,
                                                ),
                                              ),
                                            ],
                                          ),
                                        ),
                                      ],
                                    ),
                                    const SizedBox(height: 8),
                                    Container(
                                      width: double.infinity,
                                      padding: const EdgeInsets.symmetric(
                                          horizontal: 10, vertical: 7),
                                      decoration: BoxDecoration(
                                        color: AppColors.slate100,
                                        borderRadius: BorderRadius.circular(10),
                                      ),
                                      child: Column(
                                        crossAxisAlignment:
                                            CrossAxisAlignment.start,
                                        children: [
                                          Row(
                                            children: [
                                              Container(
                                                padding:
                                                    const EdgeInsets.symmetric(
                                                        horizontal: 6,
                                                        vertical: 1.5),
                                                decoration: BoxDecoration(
                                                  color: AppColors.blue50,
                                                  borderRadius:
                                                      BorderRadius.circular(6),
                                                  border: Border.all(
                                                      color: AppColors.blue200),
                                                ),
                                                child: Text(
                                                  parentRelation,
                                                  style: const TextStyle(
                                                    fontSize: 10,
                                                    fontWeight: FontWeight.w700,
                                                    color: AppColors.blue700,
                                                  ),
                                                ),
                                              ),
                                              const SizedBox(width: 6),
                                              Expanded(
                                                child: Text(
                                                  parentName,
                                                  style: const TextStyle(
                                                    fontSize: 12.5,
                                                    fontWeight: FontWeight.w600,
                                                    color: AppColors.gray800,
                                                  ),
                                                ),
                                              ),
                                            ],
                                          ),
                                          if (parentPhone != '—' ||
                                              lastLoginHuman.isNotEmpty) ...[
                                            const SizedBox(height: 4),
                                            Wrap(
                                              spacing: 10,
                                              runSpacing: 2,
                                              children: [
                                                if (parentPhone != '—')
                                                  Text(
                                                    'HP: $parentPhone',
                                                    style: const TextStyle(
                                                      fontSize: 11,
                                                      color: AppColors.gray600,
                                                    ),
                                                  ),
                                                if (lastLoginHuman.isNotEmpty)
                                                  Text(
                                                    'Aktivitas: $lastLoginHuman',
                                                    style: const TextStyle(
                                                      fontSize: 11,
                                                      color: AppColors.emerald700,
                                                      fontWeight: FontWeight.w600,
                                                    ),
                                                  ),
                                              ],
                                            ),
                                          ],
                                        ],
                                      ),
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

class _StatTile extends StatelessWidget {
  final String label;
  final String value;
  final Color color;

  const _StatTile({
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
