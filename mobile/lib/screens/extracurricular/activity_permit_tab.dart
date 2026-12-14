import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import '../../models/extracurricular.dart';
import '../../providers/extracurricular_provider.dart';
import '../../services/api_client.dart';
import '../../theme/app_colors.dart';

class ExtracurricularActivitiesTab extends StatefulWidget {
  const ExtracurricularActivitiesTab({super.key});

  @override
  State<ExtracurricularActivitiesTab> createState() =>
      _ExtracurricularActivitiesTabState();
}

class _ExtracurricularActivitiesTabState
    extends State<ExtracurricularActivitiesTab> {
  bool _loading = true;
  String? _error;
  List<Map<String, dynamic>> _activities = [];

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (!mounted) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.get('/extracurricular-activities');
      if (!mounted) return;
      setState(() {
        _activities = List<Map<String, dynamic>>.from(
          res['activities'] as List? ?? [],
        );
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = ApiClient.extractError(e);
        _loading = false;
      });
    }
  }

  Future<void> _openCreateSheet(List<MyExtracurricularItem> ketuaExtras) async {
    final created = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => _CreateActivityPermitSheet(ketuaExtras: ketuaExtras),
    );
    if (created == true) {
      _load();
    }
  }

  Future<void> _cancelActivity(int id) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Batalkan Pengajuan?'),
        content: const Text(
          'Pengajuan izin & jadwal kegiatan yang masih menunggu ini akan dihapus.',
        ),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Tidak'),
          ),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: AppColors.red600),
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Ya, Batalkan'),
          ),
        ],
      ),
    );
    if (ok != true) return;

    try {
      await ApiClient.delete('/extracurricular-activities/$id');
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Pengajuan kegiatan dibatalkan.'),
            backgroundColor: AppColors.emerald600,
          ),
        );
      }
      _load();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('Gagal: ${ApiClient.extractError(e)}'),
            backgroundColor: AppColors.red600,
          ),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final ketuaExtras = context
        .watch<ExtracurricularProvider>()
        .myExtras
        .where((e) => e.isKetua && e.isActive)
        .toList();

    return Scaffold(
      backgroundColor: Colors.transparent,
      floatingActionButton: ketuaExtras.isNotEmpty
          ? FloatingActionButton.extended(
              onPressed: () => _openCreateSheet(ketuaExtras),
              backgroundColor: AppColors.blue600,
              foregroundColor: Colors.white,
              icon: const Icon(Icons.event_note_rounded, size: 20),
              label: const Text(
                'Ajukan Izin Kegiatan',
                style: TextStyle(fontWeight: FontWeight.bold, fontSize: 12.5),
              ),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: _load,
        child: _loading
            ? const Center(child: CircularProgressIndicator())
            : _error != null
                ? Center(
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text(
                            _error!,
                            textAlign: TextAlign.center,
                            style: const TextStyle(color: AppColors.gray600),
                          ),
                          const SizedBox(height: 12),
                          FilledButton(
                            onPressed: _load,
                            child: const Text('Coba Lagi'),
                          ),
                        ],
                      ),
                    ),
                  )
                : _activities.isEmpty
                    ? ListView(
                        physics: const AlwaysScrollableScrollPhysics(),
                        padding: const EdgeInsets.all(24),
                        children: [
                          const SizedBox(height: 36),
                          const Icon(
                            Icons.event_note_rounded,
                            size: 52,
                            color: AppColors.gray300,
                          ),
                          const SizedBox(height: 12),
                          const Text(
                            'Belum Ada Jadwal / Izin Kegiatan',
                            textAlign: TextAlign.center,
                            style: TextStyle(
                              fontSize: 15,
                              fontWeight: FontWeight.bold,
                              color: AppColors.gray800,
                            ),
                          ),
                          const SizedBox(height: 6),
                          Text(
                            ketuaExtras.isNotEmpty
                                ? 'Sebagai Ketua Ekstra, Anda dapat mengajukan izin kegiatan (kemah, lomba, latihan gabungan, dll.) beserta catatan jadwalnya di sini.'
                                : 'Jadwal kegiatan ekstra yang telah disetujui (kemah, lomba, dll.) akan tampil di sini.',
                            textAlign: TextAlign.center,
                            style: const TextStyle(
                              fontSize: 12.5,
                              color: AppColors.gray500,
                              height: 1.4,
                            ),
                          ),
                          if (ketuaExtras.isNotEmpty) ...[
                            const SizedBox(height: 16),
                            Center(
                              child: FilledButton.icon(
                                onPressed: () => _openCreateSheet(ketuaExtras),
                                icon: const Icon(Icons.add_rounded, size: 18),
                                label: const Text('Ajukan Izin & Jadwal Kegiatan'),
                                style: FilledButton.styleFrom(
                                  backgroundColor: AppColors.blue600,
                                ),
                              ),
                            ),
                          ],
                        ],
                      )
                    : ListView.builder(
                        physics: const AlwaysScrollableScrollPhysics(),
                        padding: EdgeInsets.fromLTRB(
                          16,
                          16,
                          16,
                          ketuaExtras.isNotEmpty ? 88 : 24,
                        ),
                        itemCount: _activities.length,
                        itemBuilder: (_, i) {
                          final a = _activities[i];
                          final status = (a['status'] ?? 'pending').toString();
                          final Color badgeBg = switch (status) {
                            'approved' => AppColors.emerald50,
                            'rejected' => AppColors.red50,
                            _ => AppColors.amber50,
                          };
                          final Color badgeFg = switch (status) {
                            'approved' => AppColors.emerald700,
                            'rejected' => AppColors.red700,
                            _ => AppColors.amber700,
                          };
                          final startDate = (a['start_date'] ?? '').toString();
                          final endDate = (a['end_date'] ?? startDate).toString();
                          final dateLabel = startDate == endDate
                              ? startDate
                              : '$startDate s/d $endDate';
                          final startTime = (a['start_time'] ?? '').toString();
                          final endTime = (a['end_time'] ?? '').toString();
                          final timeLabel = startTime.isNotEmpty
                              ? (endTime.isNotEmpty ? '$startTime–$endTime' : startTime)
                              : '';
                          final canCancel = a['can_cancel'] == true;
                          final reviewNote = (a['review_note'] ?? '').toString().trim();

                          return Container(
                            margin: const EdgeInsets.only(bottom: 12),
                            decoration: BoxDecoration(
                              color: Colors.white,
                              borderRadius: BorderRadius.circular(14),
                              border: Border.all(color: AppColors.gray200),
                              boxShadow: AppShadow.sm,
                            ),
                            padding: const EdgeInsets.all(14),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  children: [
                                    Container(
                                      padding: const EdgeInsets.symmetric(
                                        horizontal: 8,
                                        vertical: 3,
                                      ),
                                      decoration: BoxDecoration(
                                        color: AppColors.blue50,
                                        borderRadius: BorderRadius.circular(8),
                                      ),
                                      child: Text(
                                        (a['extracurricular_name'] ?? 'Ekstra').toString(),
                                        style: const TextStyle(
                                          fontSize: 10.5,
                                          fontWeight: FontWeight.bold,
                                          color: AppColors.blue700,
                                        ),
                                      ),
                                    ),
                                    const SizedBox(width: 6),
                                    Expanded(
                                      child: Text(
                                        (a['activity_type_label'] ?? '').toString(),
                                        style: const TextStyle(
                                          fontSize: 10.5,
                                          color: AppColors.gray500,
                                          fontWeight: FontWeight.w600,
                                        ),
                                        overflow: TextOverflow.ellipsis,
                                      ),
                                    ),
                                    Container(
                                      padding: const EdgeInsets.symmetric(
                                        horizontal: 8,
                                        vertical: 3,
                                      ),
                                      decoration: BoxDecoration(
                                        color: badgeBg,
                                        borderRadius: BorderRadius.circular(10),
                                      ),
                                      child: Text(
                                        (a['status_label'] ?? status).toString(),
                                        style: TextStyle(
                                          fontSize: 10,
                                          fontWeight: FontWeight.bold,
                                          color: badgeFg,
                                        ),
                                      ),
                                    ),
                                  ],
                                ),
                                const SizedBox(height: 8),
                                Text(
                                  (a['title'] ?? '').toString(),
                                  style: const TextStyle(
                                    fontSize: 14.5,
                                    fontWeight: FontWeight.bold,
                                    color: AppColors.gray900,
                                  ),
                                ),
                                const SizedBox(height: 6),
                                Row(
                                  children: [
                                    const Icon(Icons.calendar_today_rounded, size: 13, color: AppColors.blue600),
                                    const SizedBox(width: 6),
                                    Expanded(
                                      child: Text(
                                        timeLabel.isNotEmpty ? '$dateLabel · $timeLabel WITA' : dateLabel,
                                        style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: AppColors.gray700),
                                      ),
                                    ),
                                  ],
                                ),
                                const SizedBox(height: 4),
                                Row(
                                  children: [
                                    const Icon(Icons.location_on_outlined, size: 14, color: AppColors.orange600),
                                    const SizedBox(width: 5),
                                    Expanded(
                                      child: Text(
                                        (a['location'] ?? '-').toString(),
                                        style: const TextStyle(fontSize: 11.5, color: AppColors.gray600),
                                      ),
                                    ),
                                  ],
                                ),
                                if (a['estimated_participants'] != null) ...[
                                  const SizedBox(height: 4),
                                  Row(
                                    children: [
                                      const Icon(Icons.groups_outlined, size: 14, color: AppColors.violet600),
                                      const SizedBox(width: 5),
                                      Text(
                                        'Perkiraan peserta: ${a['estimated_participants']} siswa',
                                        style: const TextStyle(fontSize: 11, color: AppColors.gray600),
                                      ),
                                    ],
                                  ),
                                ],
                                const SizedBox(height: 8),
                                Container(
                                  width: double.infinity,
                                  padding: const EdgeInsets.all(10),
                                  decoration: BoxDecoration(
                                    color: AppColors.gray50,
                                    borderRadius: BorderRadius.circular(10),
                                  ),
                                  child: Text(
                                    (a['description'] ?? '').toString(),
                                    style: const TextStyle(
                                      fontSize: 12,
                                      color: AppColors.gray700,
                                      height: 1.4,
                                    ),
                                  ),
                                ),
                                if (reviewNote.isNotEmpty) ...[
                                  const SizedBox(height: 8),
                                  Container(
                                    width: double.infinity,
                                    padding: const EdgeInsets.all(9),
                                    decoration: BoxDecoration(
                                      color: status == 'rejected' ? AppColors.red50 : AppColors.emerald50,
                                      borderRadius: BorderRadius.circular(8),
                                    ),
                                    child: Text(
                                      'Catatan Pembina/Admin: $reviewNote',
                                      style: TextStyle(
                                        fontSize: 11,
                                        fontWeight: FontWeight.w600,
                                        color: status == 'rejected' ? AppColors.red700 : AppColors.emerald700,
                                      ),
                                    ),
                                  ),
                                ],
                                if (canCancel) ...[
                                  const SizedBox(height: 8),
                                  Align(
                                    alignment: Alignment.centerRight,
                                    child: TextButton.icon(
                                      onPressed: () => _cancelActivity(a['id'] as int),
                                      icon: const Icon(Icons.delete_outline_rounded, size: 15),
                                      label: const Text('Batalkan Pengajuan', style: TextStyle(fontSize: 11.5)),
                                      style: TextButton.styleFrom(foregroundColor: AppColors.red600),
                                    ),
                                  ),
                                ],
                              ],
                            ),
                          );
                        },
                      ),
      ),
    );
  }
}

class _CreateActivityPermitSheet extends StatefulWidget {
  final List<MyExtracurricularItem> ketuaExtras;
  const _CreateActivityPermitSheet({required this.ketuaExtras});

  @override
  State<_CreateActivityPermitSheet> createState() =>
      _CreateActivityPermitSheetState();
}

class _CreateActivityPermitSheetState extends State<_CreateActivityPermitSheet> {
  static const _types = <Map<String, String>>[
    {'value': 'kemah', 'label': 'Kemah / Perkemahan'},
    {'value': 'lomba', 'label': 'Lomba / Kompetisi'},
    {'value': 'latihan_khusus', 'label': 'Latihan Khusus / Gabungan'},
    {'value': 'bakti_sosial', 'label': 'Bakti Sosial / Pengabdian'},
    {'value': 'pelantikan', 'label': 'Pelantikan / LDKS'},
    {'value': 'kegiatan', 'label': 'Kegiatan Lainnya'},
  ];

  late int _selectedExtraId;
  String _activityType = 'kemah';
  DateTime _startDate = DateTime.now().add(const Duration(days: 1));
  DateTime _endDate = DateTime.now().add(const Duration(days: 2));
  TimeOfDay _startTime = const TimeOfDay(hour: 7, minute: 30);
  TimeOfDay _endTime = const TimeOfDay(hour: 16, minute: 0);
  File? _proposalPhoto;
  bool _submitting = false;

  final _titleCtrl = TextEditingController();
  final _locationCtrl = TextEditingController();
  final _participantsCtrl = TextEditingController();
  final _descCtrl = TextEditingController();
  final _picker = ImagePicker();

  @override
  void initState() {
    super.initState();
    _selectedExtraId = widget.ketuaExtras.first.id;
  }

  @override
  void dispose() {
    _titleCtrl.dispose();
    _locationCtrl.dispose();
    _participantsCtrl.dispose();
    _descCtrl.dispose();
    super.dispose();
  }

  String _fmtDate(DateTime d) =>
      '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  String _fmtTime(TimeOfDay t) =>
      '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';

  Future<void> _pickDate(bool isStart) async {
    final init = isStart ? _startDate : _endDate;
    final first = isStart ? DateTime.now() : _startDate;
    final picked = await showDatePicker(
      context: context,
      initialDate: init.isBefore(first) ? first : init,
      firstDate: first,
      lastDate: DateTime.now().add(const Duration(days: 365)),
    );
    if (picked == null || !mounted) return;
    setState(() {
      if (isStart) {
        _startDate = picked;
        if (_endDate.isBefore(_startDate)) _endDate = _startDate;
      } else {
        _endDate = picked;
      }
    });
  }

  Future<void> _pickTime(bool isStart) async {
    final picked = await showTimePicker(
      context: context,
      initialTime: isStart ? _startTime : _endTime,
    );
    if (picked == null || !mounted) return;
    setState(() {
      if (isStart) {
        _startTime = picked;
      } else {
        _endTime = picked;
      }
    });
  }

  Future<void> _pickProposalPhoto(ImageSource source) async {
    final picked = await _picker.pickImage(
      source: source,
      imageQuality: 80,
      maxWidth: 1400,
    );
    if (picked != null && mounted) {
      setState(() => _proposalPhoto = File(picked.path));
    }
  }

  Future<void> _submit() async {
    if (_titleCtrl.text.trim().isEmpty) {
      _snack('Nama kegiatan wajib diisi', AppColors.orange600);
      return;
    }
    if (_locationCtrl.text.trim().isEmpty) {
      _snack('Lokasi kegiatan wajib diisi', AppColors.orange600);
      return;
    }
    if (_descCtrl.text.trim().isEmpty) {
      _snack('Catatan / rangkaian jadwal kegiatan wajib diisi', AppColors.orange600);
      return;
    }

    setState(() => _submitting = true);
    try {
      final participants = int.tryParse(_participantsCtrl.text.trim());
      final formMap = <String, dynamic>{
        'extracurricular_id': _selectedExtraId,
        'title': _titleCtrl.text.trim(),
        'activity_type': _activityType,
        'start_date': _fmtDate(_startDate),
        'end_date': _fmtDate(_endDate),
        'start_time': _fmtTime(_startTime),
        'end_time': _fmtTime(_endTime),
        'location': _locationCtrl.text.trim(),
        'description': _descCtrl.text.trim(),
        if (participants != null && participants > 0)
          'estimated_participants': participants,
      };
      if (_proposalPhoto != null) {
        formMap['proposal_file'] = await MultipartFile.fromFile(
          _proposalPhoto!.path,
          filename: 'izin_kegiatan_${DateTime.now().millisecondsSinceEpoch}.jpg',
        );
      }

      await ApiClient.postForm(
        '/extracurricular-activities',
        FormData.fromMap(formMap),
      );
      if (mounted) {
        _snack('Pengajuan izin & jadwal kegiatan berhasil dikirim!', AppColors.emerald600);
        Navigator.pop(context, true);
      }
    } catch (e) {
      if (mounted) {
        _snack('Gagal: ${ApiClient.extractError(e)}', AppColors.red600);
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  void _snack(String msg, Color color) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(msg), backgroundColor: color),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      constraints: BoxConstraints(
        maxHeight: MediaQuery.of(context).size.height * 0.92,
      ),
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      padding: EdgeInsets.fromLTRB(
        20,
        16,
        20,
        MediaQuery.of(context).viewInsets.bottom + 20,
      ),
      child: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Row(
              children: [
                const Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Ajukan Izin & Jadwal Kegiatan',
                        style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                      ),
                      Text(
                        'Khusus Ketua Ekstrakurikuler (Kemah, Lomba, Latihan, dll.)',
                        style: TextStyle(fontSize: 11, color: AppColors.gray500),
                      ),
                    ],
                  ),
                ),
                IconButton(
                  icon: const Icon(Icons.close),
                  onPressed: () => Navigator.pop(context),
                ),
              ],
            ),
            const SizedBox(height: 12),

            if (widget.ketuaExtras.length > 1) ...[
              const Text('Ekstrakurikuler', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.gray700)),
              const SizedBox(height: 6),
              DropdownButtonFormField<int>(
                initialValue: _selectedExtraId,
                decoration: InputDecoration(
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                  contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                ),
                items: widget.ketuaExtras
                    .map((e) => DropdownMenuItem(value: e.id, child: Text(e.name, style: const TextStyle(fontSize: 13))))
                    .toList(),
                onChanged: (v) {
                  if (v != null) setState(() => _selectedExtraId = v);
                },
              ),
              const SizedBox(height: 12),
            ],

            const Text('Jenis Kegiatan', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.gray700)),
            const SizedBox(height: 6),
            DropdownButtonFormField<String>(
              initialValue: _activityType,
              decoration: InputDecoration(
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
              ),
              items: _types
                  .map((t) => DropdownMenuItem(value: t['value'], child: Text(t['label']!, style: const TextStyle(fontSize: 13))))
                  .toList(),
              onChanged: (v) {
                if (v != null) setState(() => _activityType = v);
              },
            ),
            const SizedBox(height: 12),

            TextField(
              controller: _titleCtrl,
              textCapitalization: TextCapitalization.words,
              decoration: InputDecoration(
                labelText: 'Nama Kegiatan *',
                hintText: 'Contoh: Kemah Bhakti Pramuka 2026',
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
              ),
            ),
            const SizedBox(height: 12),

            Row(
              children: [
                Expanded(
                  child: InkWell(
                    onTap: () => _pickDate(true),
                    borderRadius: BorderRadius.circular(10),
                    child: InputDecorator(
                      decoration: InputDecoration(
                        labelText: 'Tgl Mulai *',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      ),
                      child: Text(_fmtDate(_startDate), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: InkWell(
                    onTap: () => _pickDate(false),
                    borderRadius: BorderRadius.circular(10),
                    child: InputDecorator(
                      decoration: InputDecoration(
                        labelText: 'Tgl Selesai *',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      ),
                      child: Text(_fmtDate(_endDate), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),

            Row(
              children: [
                Expanded(
                  child: InkWell(
                    onTap: () => _pickTime(true),
                    borderRadius: BorderRadius.circular(10),
                    child: InputDecorator(
                      decoration: InputDecoration(
                        labelText: 'Jam Mulai',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      ),
                      child: Text(_fmtTime(_startTime), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: InkWell(
                    onTap: () => _pickTime(false),
                    borderRadius: BorderRadius.circular(10),
                    child: InputDecorator(
                      decoration: InputDecoration(
                        labelText: 'Jam Selesai',
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      ),
                      child: Text(_fmtTime(_endTime), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 12),

            TextField(
              controller: _locationCtrl,
              decoration: InputDecoration(
                labelText: 'Lokasi Kegiatan *',
                hintText: 'Contoh: Bumi Perkemahan Bedugul / Lapangan Sekolah',
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
              ),
            ),
            const SizedBox(height: 12),

            TextField(
              controller: _participantsCtrl,
              keyboardType: TextInputType.number,
              decoration: InputDecoration(
                labelText: 'Perkiraan Jumlah Peserta (Opsional)',
                hintText: 'Contoh: 45',
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
              ),
            ),
            const SizedBox(height: 12),

            TextField(
              controller: _descCtrl,
              maxLines: 4,
              decoration: InputDecoration(
                labelText: 'Catatan & Rangkaian Jadwal Kegiatan *',
                hintText: 'Tuliskan tujuan kegiatan, agenda harian/rundown singkat, dan kebutuhan perijinan...',
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
              ),
            ),
            const SizedBox(height: 12),

            const Text(
              'Foto Surat Izin / Proposal (Opsional)',
              style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.gray700),
            ),
            const SizedBox(height: 6),
            if (_proposalPhoto != null) ...[
              Stack(
                children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(10),
                    child: Image.file(
                      _proposalPhoto!,
                      height: 130,
                      width: double.infinity,
                      fit: BoxFit.cover,
                    ),
                  ),
                  Positioned(
                    right: 6,
                    top: 6,
                    child: IconButton(
                      onPressed: () => setState(() => _proposalPhoto = null),
                      style: IconButton.styleFrom(
                        backgroundColor: Colors.black54,
                        foregroundColor: Colors.white,
                      ),
                      icon: const Icon(Icons.close, size: 16),
                    ),
                  ),
                ],
              ),
            ] else
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: () => _pickProposalPhoto(ImageSource.camera),
                      icon: const Icon(Icons.camera_alt_rounded, size: 16),
                      label: const Text('Foto Surat', style: TextStyle(fontSize: 12)),
                      style: OutlinedButton.styleFrom(
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: () => _pickProposalPhoto(ImageSource.gallery),
                      icon: const Icon(Icons.photo_library_outlined, size: 16),
                      label: const Text('Dari Galeri', style: TextStyle(fontSize: 12)),
                      style: OutlinedButton.styleFrom(
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                      ),
                    ),
                  ),
                ],
              ),
            const SizedBox(height: 18),

            SizedBox(
              width: double.infinity,
              child: ElevatedButton.icon(
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.blue600,
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(vertical: 13),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                ),
                onPressed: _submitting ? null : _submit,
                icon: _submitting
                    ? const SizedBox(
                        width: 16,
                        height: 16,
                        child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                      )
                    : const Icon(Icons.send_rounded, size: 18),
                label: Text(
                  _submitting ? 'Mengirim...' : 'KIRIM AJUAN IZIN & JADWAL',
                  style: const TextStyle(fontWeight: FontWeight.bold),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
