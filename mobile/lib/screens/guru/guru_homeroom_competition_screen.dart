import 'package:flutter/material.dart';
import '../../services/api_client.dart';
import '../../theme/app_colors.dart';

class GuruHomeroomCompetitionScreen extends StatefulWidget {
  const GuruHomeroomCompetitionScreen({super.key});

  @override
  State<GuruHomeroomCompetitionScreen> createState() =>
      _GuruHomeroomCompetitionScreenState();
}

class _GuruHomeroomCompetitionScreenState
    extends State<GuruHomeroomCompetitionScreen> {
  bool _loading = true;
  String? _error;
  bool _hasClass = false;
  String _className = '';
  String _filter = 'all'; // all | achieved | not_achieved
  int _totalStudents = 0;
  int _achievedCount = 0;
  int _notAchievedCount = 0;
  double _percentage = 0;
  List<Map<String, dynamic>> _students = [];
  List<Map<String, dynamic>> _availableClasses = [];
  int? _selectedClassId;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final params = _selectedClassId != null
          ? {'class_id': _selectedClassId.toString()}
          : null;
      final body = await ApiClient.get('/guru/homeroom/competitions', params: params);
      final summary = (body['summary'] as Map?) ?? {};
      setState(() {
        _hasClass = body['has_class'] == true;
        _className = ((body['class'] as Map?)?['name'] ?? '').toString();
        _totalStudents = (summary['total_students'] ?? 0) as int;
        _achievedCount = (summary['achieved_count'] ?? 0) as int;
        _notAchievedCount = (summary['not_achieved_count'] ?? 0) as int;
        _percentage = ((summary['percentage'] ?? 0) as num).toDouble();
        _students = List<Map<String, dynamic>>.from(body['students'] ?? []);
        _availableClasses =
            List<Map<String, dynamic>>.from(body['available_classes'] ?? []);
      });
    } catch (e) {
      setState(() => _error = ApiClient.extractError(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final filtered = _students.where((s) {
      if (_filter == 'achieved') return s['achieved'] == true;
      if (_filter == 'not_achieved') return s['achieved'] != true;
      return true;
    }).toList();

    return Scaffold(
      backgroundColor: AppColors.slate100,
      appBar: AppBar(
        title: Text(
          _className.isNotEmpty
              ? '1 Siswa 1 Kompetisi • $_className'
              : '1 Siswa 1 Kompetisi',
          style: const TextStyle(color: Colors.white, fontSize: 15, fontWeight: FontWeight.w600),
        ),
        backgroundColor: const Color(0xFF0F2460),
        foregroundColor: Colors.white,
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(_error!, textAlign: TextAlign.center),
                      const SizedBox(height: 8),
                      ElevatedButton(onPressed: _load, child: const Text('Coba Lagi')),
                    ],
                  ),
                )
              : !_hasClass
                  ? const Center(
                      child: Padding(
                        padding: EdgeInsets.all(24),
                        child: Text(
                          'Anda belum ditetapkan sebagai Wali Kelas pada kelas mana pun.',
                          textAlign: TextAlign.center,
                        ),
                      ),
                    )
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView(
                        padding: const EdgeInsets.all(14),
                        children: [
                          if (_availableClasses.length > 1)
                            Padding(
                              padding: const EdgeInsets.only(bottom: 10),
                              child: DropdownButtonFormField<int>(
                                value: _selectedClassId ?? (_availableClasses.first['id'] as int),
                                decoration: InputDecoration(
                                  labelText: 'Pilih Kelas',
                                  filled: true,
                                  fillColor: Colors.white,
                                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
                                ),
                                items: _availableClasses
                                    .map((c) => DropdownMenuItem(
                                          value: c['id'] as int,
                                          child: Text(c['name'].toString()),
                                        ))
                                    .toList(),
                                onChanged: (v) {
                                  setState(() => _selectedClassId = v);
                                  _load();
                                },
                              ),
                            ),
                          Container(
                            padding: const EdgeInsets.all(14),
                            decoration: BoxDecoration(
                              color: Colors.white,
                              borderRadius: BorderRadius.circular(14),
                              border: Border.all(color: AppColors.gray200),
                            ),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  'Ketercapaian Kelas $_className: $_achievedCount / $_totalStudents Siswa (${_percentage.toStringAsFixed(1)}%)',
                                  style: const TextStyle(fontSize: 13, fontWeight: FontWeight.bold),
                                ),
                                const SizedBox(height: 8),
                                LinearProgressIndicator(
                                  value: _totalStudents > 0 ? _achievedCount / _totalStudents : 0,
                                  minHeight: 8,
                                  borderRadius: BorderRadius.circular(6),
                                  color: AppColors.emerald600,
                                  backgroundColor: AppColors.gray200,
                                ),
                                const SizedBox(height: 10),
                                Row(
                                  children: [
                                    _filterChip('all', 'Semua ($_totalStudents)'),
                                    const SizedBox(width: 6),
                                    _filterChip('achieved', 'Sudah ($_achievedCount)'),
                                    const SizedBox(width: 6),
                                    _filterChip('not_achieved', 'Belum ($_notAchievedCount)'),
                                  ],
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(height: 12),
                          ...filtered.map((s) {
                            final achieved = s['achieved'] == true;
                            final phone = (s['phone'] ?? '').toString();
                            final juara = (s['juara_count'] ?? 0) as int;
                            final part = (s['partisipasi_count'] ?? 0) as int;

                            return Card(
                              elevation: 0,
                              margin: const EdgeInsets.only(bottom: 8),
                              shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(12),
                                side: BorderSide(
                                  color: achieved ? const Color(0xFF6EE7B7) : const Color(0xFFFCD34D),
                                ),
                              ),
                              child: ListTile(
                                leading: CircleAvatar(
                                  backgroundColor: achieved ? const Color(0xFFD1FAE5) : const Color(0xFFFEF3C7),
                                  child: Icon(
                                    achieved ? Icons.check_circle_rounded : Icons.hourglass_bottom_rounded,
                                    color: achieved ? AppColors.emerald600 : AppColors.amber500,
                                    size: 20,
                                  ),
                                ),
                                title: Text(
                                  (s['name'] ?? '').toString(),
                                  style: const TextStyle(fontSize: 13, fontWeight: FontWeight.bold),
                                ),
                                subtitle: Text(
                                  achieved
                                      ? '🏆 $juara Juara • 🎯 $part Partisipasi${phone.isNotEmpty ? ' • $phone' : ''}'
                                      : 'Belum ada laporan${phone.isNotEmpty ? ' • WA: $phone' : ''}',
                                  style: const TextStyle(fontSize: 11.2, color: AppColors.gray600),
                                ),
                              ),
                            );
                          }),
                        ],
                      ),
                    ),
    );
  }

  Widget _filterChip(String value, String label) {
    final active = _filter == value;
    return ChoiceChip(
      label: Text(label, style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold, color: active ? Colors.white : AppColors.gray700)),
      selected: active,
      selectedColor: const Color(0xFF0F2460),
      onSelected: (_) => setState(() => _filter = value),
      visualDensity: VisualDensity.compact,
    );
  }
}
