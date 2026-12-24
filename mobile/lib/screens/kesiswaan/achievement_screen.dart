import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import '../../models/achievement.dart';
import '../../services/api_client.dart';
import '../../theme/app_colors.dart';

class AchievementScreen extends StatefulWidget {
  const AchievementScreen({super.key});

  @override
  State<AchievementScreen> createState() => _AchievementScreenState();
}

class _AchievementScreenState extends State<AchievementScreen> {
  AchievementStats? _stats;
  List<Achievement> _items = [];
  List<AchievementCategory> _categories = [];
  List<AchievementPembina> _pembinas = [];
  List<AchievementExtracurricular> _extracurriculars = [];
  List<AchievementEventOption> _events = [];
  String _studentPhone = '';
  bool _achievedOneComp = false;
  int _totalCompetitions = 0;
  bool _isLoading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final results = await Future.wait([
        ApiClient.get('/achievements'),
        ApiClient.get('/achievements/categories'),
      ]);
      final body = results[0];
      final catBody = results[1];
      final oneComp = (body['one_student_one_competition'] as Map?) ?? {};

      setState(() {
        _stats = AchievementStats.fromJson(body['stats'] as Map<String, dynamic>);
        _items = ((body['achievements'] as List?) ?? [])
            .map((e) => Achievement.fromJson(e as Map<String, dynamic>))
            .toList();
        _studentPhone = (body['student_phone'] ?? catBody['student_phone'] ?? '').toString();
        _achievedOneComp = oneComp['achieved'] == true;
        _totalCompetitions = (oneComp['total_competitions'] ?? _items.where((i) => !i.isRejected).length) as int;

        _categories = ((catBody['categories'] as List?) ?? [])
            .map((e) => AchievementCategory.fromJson(e as Map<String, dynamic>))
            .toList();
        _pembinas = ((catBody['pembinas'] as List?) ?? [])
            .map((e) => AchievementPembina.fromJson(e as Map<String, dynamic>))
            .toList();
        _extracurriculars = ((catBody['extracurriculars'] as List?) ?? [])
            .map((e) => AchievementExtracurricular.fromJson(e as Map<String, dynamic>))
            .toList();
        _events = ((catBody['events'] as List?) ?? [])
            .map((e) => AchievementEventOption.fromJson(e as Map<String, dynamic>))
            .toList();
      });
    } catch (e) {
      setState(() => _error = ApiClient.extractError(e));
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  void _openCreate() {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => _CreateWizardSheet(
        categories: _categories,
        pembinas: _pembinas,
        extracurriculars: _extracurriculars,
        events: _events,
        initialPhone: _studentPhone,
        onCreated: () {
          Navigator.pop(context);
          _load();
          if (mounted) {
            ScaffoldMessenger.of(context).showSnackBar(
              const SnackBar(
                content: Text('Laporan berhasil dikirim! Terima kasih sudah melapor.'),
                backgroundColor: AppColors.emerald600,
              ),
            );
          }
        },
      ),
    );
  }

  void _openSupplement(Achievement item) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => _SupplementSheet(
        item: item,
        defaultPhone: _studentPhone,
        onUpdated: () {
          Navigator.pop(context);
          _load();
          if (mounted) {
            ScaffoldMessenger.of(context).showSnackBar(
              const SnackBar(
                content: Text('Berkas / data berhasil dilengkapi dan dikirim ke admin.'),
                backgroundColor: AppColors.emerald600,
              ),
            );
          }
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.slate100,
      appBar: AppBar(
        title: const Text(
          'Pelaporan Prestasi & Kompetisi',
          style: TextStyle(color: Colors.white, fontWeight: FontWeight.w600, fontSize: 16),
        ),
        backgroundColor: const Color(0xFF0F2460),
        foregroundColor: Colors.white,
        elevation: 0,
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _isLoading ? null : _openCreate,
        backgroundColor: AppColors.yellow600,
        foregroundColor: Colors.white,
        icon: const Icon(Icons.add_rounded),
        label: const Text('Lapor Cepat', style: TextStyle(fontWeight: FontWeight.bold)),
      ),
      body: _isLoading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? _ErrorView(message: _error!, onRetry: _load)
              : RefreshIndicator(
                  onRefresh: _load,
                  child: CustomScrollView(
                    slivers: [
                      if (_stats != null)
                        SliverToBoxAdapter(child: _StatsBar(stats: _stats!)),
                      SliverToBoxAdapter(
                        child: _OneStudentOneCompBanner(
                          achieved: _achievedOneComp,
                          totalCompetitions: _totalCompetitions,
                          onTapReport: _openCreate,
                        ),
                      ),
                      const SliverToBoxAdapter(child: _QuickGuideCard()),
                      if (_items.isEmpty)
                        const SliverFillRemaining(
                          hasScrollBody: false,
                          child: Center(
                            child: Padding(
                              padding: EdgeInsets.all(24),
                              child: Column(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Icon(Icons.workspace_premium_rounded, size: 56, color: AppColors.gray300),
                                  SizedBox(height: 12),
                                  Text(
                                    'Belum ada laporan kompetisi / prestasi',
                                    style: TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: AppColors.gray600),
                                  ),
                                  SizedBox(height: 4),
                                  Text(
                                    'Tekan tombol "Lapor Cepat" di kanan bawah.\nIkut lomba sebagai peserta juga bisa dilaporkan!',
                                    textAlign: TextAlign.center,
                                    style: TextStyle(fontSize: 12, color: AppColors.gray400),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        )
                      else
                        SliverPadding(
                          padding: EdgeInsets.fromLTRB(16, 4, 16, 100 + MediaQuery.of(context).padding.bottom),
                          sliver: SliverList.separated(
                            itemCount: _items.length,
                            separatorBuilder: (_, __) => const SizedBox(height: 10),
                            itemBuilder: (_, i) => _AchievementCard(
                              item: _items[i],
                              onSupplement: _items[i].canSupplement ? () => _openSupplement(_items[i]) : null,
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
    );
  }
}

// ─── Header Stats & Banner ───────────────────────────────────────────────────

class _StatsBar extends StatelessWidget {
  final AchievementStats stats;
  const _StatsBar({required this.stats});

  @override
  Widget build(BuildContext context) {
    return Container(
      color: const Color(0xFF0F2460),
      padding: const EdgeInsets.fromLTRB(16, 2, 16, 16),
      child: Row(children: [
        Expanded(child: _StatChip(label: 'Proses', count: stats.pending, color: AppColors.yellow600)),
        const SizedBox(width: 8),
        Expanded(child: _StatChip(label: 'Disetujui', count: stats.approved, color: AppColors.emerald500)),
        const SizedBox(width: 8),
        Expanded(child: _StatChip(label: 'Susulan', count: stats.waitingDocs, color: Colors.orangeAccent)),
      ]),
    );
  }
}

class _StatChip extends StatelessWidget {
  final String label;
  final int count;
  final Color color;
  const _StatChip({required this.label, required this.count, required this.color});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 8),
      decoration: BoxDecoration(
        color: Colors.white.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: Colors.white.withValues(alpha: 0.15)),
      ),
      child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
        Container(width: 7, height: 7, decoration: BoxDecoration(color: color, shape: BoxShape.circle)),
        const SizedBox(width: 5),
        Flexible(
          child: Text(
            '$label: $count',
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(color: Colors.white, fontSize: 11.5, fontWeight: FontWeight.w600),
          ),
        ),
      ]),
    );
  }
}

class _OneStudentOneCompBanner extends StatelessWidget {
  final bool achieved;
  final int totalCompetitions;
  final VoidCallback onTapReport;

  const _OneStudentOneCompBanner({
    required this.achieved,
    required this.totalCompetitions,
    required this.onTapReport,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.fromLTRB(16, 12, 16, 4),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: achieved ? const Color(0xFFECFDF5) : const Color(0xFFFFFBEB),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(
          color: achieved ? const Color(0xFF6EE7B7) : const Color(0xFFFCD34D),
        ),
      ),
      child: Row(
        children: [
          Container(
            width: 38,
            height: 38,
            decoration: BoxDecoration(
              color: achieved ? AppColors.emerald500 : AppColors.yellow600,
              borderRadius: BorderRadius.circular(10),
            ),
            child: Icon(
              achieved ? Icons.verified_rounded : Icons.flag_rounded,
              color: Colors.white,
              size: 20,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  achieved
                      ? 'Program 1 Siswa 1 Kompetisi Tercapai!'
                      : 'Target: Satu Siswa Satu Kompetisi',
                  style: TextStyle(
                    fontSize: 12.5,
                    fontWeight: FontWeight.bold,
                    color: achieved ? const Color(0xFF065F46) : const Color(0xFF92400E),
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  achieved
                      ? 'Kamu sudah memiliki $totalCompetitions laporan kompetisi/prestasi aktif.'
                      : 'Belum punya juara? Tetap laporkan sebagai Peserta lomba dengan 1 foto kegiatan!',
                  style: TextStyle(
                    fontSize: 11,
                    color: achieved ? const Color(0xFF047857) : const Color(0xFFB45309),
                  ),
                ),
              ],
            ),
          ),
          if (!achieved) ...[
            const SizedBox(width: 8),
            TextButton(
              onPressed: onTapReport,
              style: TextButton.styleFrom(
                backgroundColor: AppColors.yellow600,
                foregroundColor: Colors.white,
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                minimumSize: Size.zero,
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
              ),
              child: const Text('Lapor', style: TextStyle(fontSize: 11, fontWeight: FontWeight.bold)),
            ),
          ],
        ],
      ),
    );
  }
}

class _QuickGuideCard extends StatelessWidget {
  const _QuickGuideCard();

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.fromLTRB(16, 6, 16, 10),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.gray200),
      ),
      child: const ExpansionTile(
        tilePadding: EdgeInsets.symmetric(horizontal: 14, vertical: 2),
        childrenPadding: EdgeInsets.fromLTRB(14, 0, 14, 12),
        leading: Icon(Icons.info_outline_rounded, color: Color(0xFF0F2460), size: 20),
        title: Text(
          'Syarat Singkat Kurasi Puspresnas & Piagam',
          style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.gray800),
        ),
        children: [
          _GuideRow(icon: Icons.check_circle_outline, color: AppColors.emerald600, text: 'Minimal Juara tingkat Kabupaten/Kota (bukan peserta / seminar).'),
          SizedBox(height: 5),
          _GuideRow(icon: Icons.document_scanner_outlined, color: AppColors.blue600, text: 'Scan/foto Piagam asli harus jelas, terang, dan tidak terpotong.'),
          SizedBox(height: 5),
          _GuideRow(icon: Icons.schedule_rounded, color: Colors.orange, text: 'Piagam belum dibagikan? Tetap lapor sekarang & aktifkan "Piagam Menyusul".'),
          SizedBox(height: 5),
          _GuideRow(icon: Icons.link_rounded, color: AppColors.purple700, text: 'Sertakan link pengumuman/IG penyelenggara bila ada agar lolos kurasi lebih cepat.'),
        ],
      ),
    );
  }
}

class _GuideRow extends StatelessWidget {
  final IconData icon;
  final Color color;
  final String text;
  const _GuideRow({required this.icon, required this.color, required this.text});

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Icon(icon, size: 15, color: color),
        const SizedBox(width: 8),
        Expanded(child: Text(text, style: const TextStyle(fontSize: 11.2, color: AppColors.gray600))),
      ],
    );
  }
}

// ─── Achievement Card ────────────────────────────────────────────────────────

class _AchievementCard extends StatelessWidget {
  final Achievement item;
  final VoidCallback? onSupplement;
  const _AchievementCard({required this.item, this.onSupplement});

  String _statusLabel() {
    if (item.isApproved) return 'Disetujui';
    if (item.isRejected) return 'Ditolak';
    if (item.isRevision) return 'Perlu Dilengkapi';
    return 'Menunggu Verifikasi';
  }

  @override
  Widget build(BuildContext context) {
    final alertNote = (item.curationNote != null && item.curationNote!.trim().isNotEmpty)
        ? item.curationNote!.trim()
        : (item.lastRemindedNote != null && item.lastRemindedNote!.trim().isNotEmpty
            ? item.lastRemindedNote!.trim()
            : null);

    return Card(
      elevation: 0,
      color: Colors.white,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(14),
        side: BorderSide(
          color: item.isRevision
              ? Colors.orange.shade300
              : (item.certificatePending ? Colors.amber.shade300 : AppColors.gray200),
        ),
      ),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Text(
                    item.title,
                    style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.bold, color: AppColors.gray800),
                  ),
                ),
                const SizedBox(width: 8),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                  decoration: BoxDecoration(
                    color: item.statusBg,
                    borderRadius: BorderRadius.circular(20),
                  ),
                  child: Text(
                    _statusLabel(),
                    style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.bold, color: item.statusColor),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 6,
              runSpacing: 5,
              children: [
                _MiniBadge(
                  text: item.isParticipation ? '🎯 Partisipasi' : '🏆 Juara',
                  bg: item.isParticipation ? const Color(0xFFEDE9FE) : const Color(0xFFFEF3C7),
                  fg: item.isParticipation ? const Color(0xFF5B21B6) : const Color(0xFF92400E),
                ),
                _MiniBadge(text: item.levelLabel, bg: item.levelBg, fg: item.levelColor),
                if (item.isCurated)
                  const _MiniBadge(
                    text: '⭐ Terkurasi Puspresnas',
                    bg: Color(0xFFD1FAE5),
                    fg: Color(0xFF065F46),
                  ),
                if (item.certificatePending)
                  const _MiniBadge(
                    text: '⏳ Piagam Menyusul',
                    bg: Color(0xFFFFEDD5),
                    fg: Color(0xFF9A3412),
                  ),
                if (item.publishToWeb && item.isApproved)
                  const _MiniBadge(
                    text: '🌐 Tayang Web',
                    bg: Color(0xFFE0F2FE),
                    fg: Color(0xFF0369A1),
                  ),
              ],
            ),
            const SizedBox(height: 8),
            Text(
              '${item.achievementDate}${item.rank != null && item.rank!.isNotEmpty ? ' • ${item.rank}' : ''}${item.pembinaName != null ? ' • Pembina: ${item.pembinaName}' : ''}',
              style: const TextStyle(fontSize: 11.2, color: AppColors.gray500),
            ),
            if (alertNote != null) ...[
              const SizedBox(height: 10),
              Container(
                width: double.infinity,
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(
                  color: const Color(0xFFFFF7ED),
                  borderRadius: BorderRadius.circular(10),
                  border: Border.all(color: const Color(0xFFFDBA74)),
                ),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Icon(Icons.campaign_rounded, size: 16, color: Color(0xFFC2410C)),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text(
                            'Pesan Admin Prestasi:',
                            style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.bold, color: Color(0xFF9A3412)),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            alertNote,
                            style: const TextStyle(fontSize: 11, color: Color(0xFF7C2D12)),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ],
            if (onSupplement != null) ...[
              const SizedBox(height: 10),
              SizedBox(
                width: double.infinity,
                child: OutlinedButton.icon(
                  onPressed: onSupplement,
                  icon: const Icon(Icons.upload_file_rounded, size: 16),
                  label: Text(
                    item.certificatePending
                        ? 'Upload Piagam Susulan / Lengkapi Data'
                        : 'Lengkapi / Perbaiki Berkas',
                    style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold),
                  ),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: const Color(0xFF0F2460),
                    side: const BorderSide(color: Color(0xFF0F2460)),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                    padding: const EdgeInsets.symmetric(vertical: 9),
                  ),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _MiniBadge extends StatelessWidget {
  final String text;
  final Color bg;
  final Color fg;
  const _MiniBadge({required this.text, required this.bg, required this.fg});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 3),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(6)),
      child: Text(text, style: TextStyle(fontSize: 10.2, fontWeight: FontWeight.w700, color: fg)),
    );
  }
}

// ─── Wizard 3 Langkah Ringan ────────────────────────────────────────────────

class _CreateWizardSheet extends StatefulWidget {
  final List<AchievementCategory> categories;
  final List<AchievementPembina> pembinas;
  final List<AchievementExtracurricular> extracurriculars;
  final List<AchievementEventOption> events;
  final String initialPhone;
  final VoidCallback onCreated;

  const _CreateWizardSheet({
    required this.categories,
    required this.pembinas,
    required this.extracurriculars,
    required this.events,
    required this.initialPhone,
    required this.onCreated,
  });

  @override
  State<_CreateWizardSheet> createState() => _CreateWizardSheetState();
}

class _CreateWizardSheetState extends State<_CreateWizardSheet> {
  final _picker = ImagePicker();
  int _step = 0; // 0: Data Inti, 1: Foto & Piagam, 2: Cerita Web (Juara saja)

  // Jalur laporan
  String _reportType = 'juara'; // 'juara' | 'partisipasi'
  AchievementEventOption? _selectedEvent;

  // Step 1
  final _phoneCtrl = TextEditingController();
  final _titleCtrl = TextEditingController();
  final _organizerCtrl = TextEditingController();
  final _rankCtrl = TextEditingController();
  int? _categoryId;
  int? _extracurricularId;
  int? _pembinaId;
  String _fieldCategory = 'akademik';
  String _participationType = 'individu';
  String _level = 'kabupaten';
  DateTime? _date;
  final List<Map<String, dynamic>> _selectedTeamMembers = [];

  // Step 2
  final List<File> _photos = [];
  File? _certificate;
  bool _certificatePending = false;
  final _eventUrlCtrl = TextEditingController();

  // Step 3 (opsional untuk Juara -> narasi web)
  final _branchCtrl = TextEditingController();
  final _scaleCtrl = TextEditingController();
  final _quoteCtrl = TextEditingController();

  bool _isSaving = false;
  String? _formError;

  static const _fieldCategories = [
    ('akademik', 'Akademik'),
    ('sains_riset', 'Sains & Riset'),
    ('olahraga', 'Olahraga'),
    ('seni_budaya', 'Seni & Budaya'),
    ('bahasa_debat', 'Bahasa & Debat'),
    ('keagamaan', 'Keagamaan'),
    ('lainnya', 'Lainnya'),
  ];

  static const _levels = [
    ('sekolah', 'Sekolah / Internal'),
    ('kabupaten', 'Kabupaten / Kota'),
    ('provinsi', 'Provinsi'),
    ('nasional', 'Nasional'),
    ('internasional', 'Internasional'),
  ];

  @override
  void initState() {
    super.initState();
    _phoneCtrl.text = widget.initialPhone;
    if (widget.categories.isNotEmpty) {
      _categoryId = widget.categories.first.id;
    }
    _date = DateTime.now();
  }

  @override
  void dispose() {
    _phoneCtrl.dispose();
    _titleCtrl.dispose();
    _organizerCtrl.dispose();
    _rankCtrl.dispose();
    _eventUrlCtrl.dispose();
    _branchCtrl.dispose();
    _scaleCtrl.dispose();
    _quoteCtrl.dispose();
    super.dispose();
  }

  int get _totalSteps => _reportType == 'partisipasi' ? 2 : 3;

  Future<void> _pickEventFromBank() async {
    final searchCtrl = TextEditingController();
    await showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => StatefulBuilder(
        builder: (context, setModal) {
          final q = searchCtrl.text.trim().toLowerCase();
          final filtered = widget.events
              .where((e) => q.isEmpty || e.name.toLowerCase().contains(q) || (e.organizer ?? '').toLowerCase().contains(q))
              .toList();

          return Container(
            height: MediaQuery.of(context).size.height * 0.72,
            padding: const EdgeInsets.all(16),
            decoration: const BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Pilih dari Bank Lomba', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                const SizedBox(height: 4),
                const Text('Pilih lomba yang sudah terdaftar agar data otomatis terisi.', style: TextStyle(fontSize: 11.5, color: AppColors.gray500)),
                const SizedBox(height: 10),
                TextField(
                  controller: searchCtrl,
                  onChanged: (_) => setModal(() {}),
                  decoration: InputDecoration(
                    hintText: 'Cari nama lomba / penyelenggara...',
                    prefixIcon: const Icon(Icons.search_rounded, size: 18),
                    filled: true,
                    fillColor: AppColors.gray50,
                    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12), borderSide: const BorderSide(color: AppColors.gray200)),
                  ),
                ),
                const SizedBox(height: 10),
                Expanded(
                  child: ListView(
                    children: [
                      ListTile(
                        leading: const Icon(Icons.edit_note_rounded, color: AppColors.yellow600),
                        title: const Text('Lomba Baru / Ketik Manual', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
                        subtitle: const Text('Gunakan jika lomba belum ada di daftar', style: TextStyle(fontSize: 11)),
                        onTap: () {
                          setState(() => _selectedEvent = null);
                          Navigator.pop(ctx);
                        },
                      ),
                      const Divider(height: 1),
                      ...filtered.map((ev) => ListTile(
                            leading: Icon(
                              ev.curationEligibility == 'curated_simt'
                                  ? Icons.verified_rounded
                                  : Icons.emoji_events_outlined,
                              color: ev.curationEligibility == 'curated_simt' ? AppColors.emerald600 : AppColors.blue600,
                            ),
                            title: Text(ev.name, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
                            subtitle: Text(
                              '${ev.organizer ?? 'Umum'} • ${ev.level.toUpperCase()} • ${ev.curationEligibilityLabel}',
                              style: const TextStyle(fontSize: 11, color: AppColors.gray500),
                            ),
                            onTap: () {
                              setState(() {
                                _selectedEvent = ev;
                                _titleCtrl.text = _reportType == 'partisipasi'
                                    ? 'Peserta ${ev.name}'
                                    : (_rankCtrl.text.trim().isNotEmpty ? '${_rankCtrl.text.trim()} ${ev.name}' : ev.name);
                                if (ev.organizer != null && ev.organizer!.isNotEmpty) {
                                  _organizerCtrl.text = ev.organizer!;
                                }
                                if (ev.fieldCategory != null && ev.fieldCategory!.isNotEmpty) {
                                  _fieldCategory = ev.fieldCategory!;
                                }
                                _level = ev.level;
                                if (ev.eventUrl != null && ev.eventUrl!.isNotEmpty) {
                                  _eventUrlCtrl.text = ev.eventUrl!;
                                }
                              });
                              Navigator.pop(ctx);
                            },
                          )),
                    ],
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }

  Future<void> _openTeamMemberPicker() async {
    final searchCtrl = TextEditingController();
    List<Map<String, dynamic>> searchResults = [];
    bool isLoading = false;

    await showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => StatefulBuilder(
        builder: (context, setModalState) {
          Future<void> performSearch(String q) async {
            setModalState(() => isLoading = true);
            try {
              final body = await ApiClient.get('/students/search', params: {'q': q});
              setModalState(() {
                searchResults = List<Map<String, dynamic>>.from(body['students'] ?? []);
                isLoading = false;
              });
            } catch (_) {
              setModalState(() => isLoading = false);
            }
          }

          if (searchResults.isEmpty && !isLoading && searchCtrl.text.isEmpty) {
            performSearch('');
          }

          return Container(
            height: MediaQuery.of(context).size.height * 0.7,
            padding: const EdgeInsets.all(16),
            decoration: const BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Pilih Anggota Tim', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                const SizedBox(height: 10),
                TextField(
                  controller: searchCtrl,
                  onChanged: performSearch,
                  decoration: InputDecoration(
                    hintText: 'Cari nama teman / kelas...',
                    prefixIcon: const Icon(Icons.search_rounded, size: 18),
                    filled: true,
                    fillColor: AppColors.gray50,
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(12), borderSide: const BorderSide(color: AppColors.gray200)),
                  ),
                ),
                const SizedBox(height: 10),
                Expanded(
                  child: isLoading
                      ? const Center(child: CircularProgressIndicator())
                      : ListView.builder(
                          itemCount: searchResults.length,
                          itemBuilder: (_, i) {
                            final s = searchResults[i];
                            final selected = _selectedTeamMembers.any((m) => m['id'] == s['id']);
                            return CheckboxListTile(
                              value: selected,
                              title: Text(s['name'] ?? '', style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
                              subtitle: Text('${s['class_name'] ?? ''} • NISN: ${s['nisn'] ?? '-'}', style: const TextStyle(fontSize: 11)),
                              onChanged: (checked) {
                                setState(() {
                                  if (checked == true && !selected) {
                                    _selectedTeamMembers.add(s);
                                  } else if (checked != true) {
                                    _selectedTeamMembers.removeWhere((m) => m['id'] == s['id']);
                                  }
                                });
                                setModalState(() {});
                              },
                            );
                          },
                        ),
                ),
                ElevatedButton(
                  onPressed: () => Navigator.pop(ctx),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF0F2460),
                    foregroundColor: Colors.white,
                    minimumSize: const Size.fromHeight(44),
                  ),
                  child: Text('Selesai (${_selectedTeamMembers.length} Anggota)'),
                ),
              ],
            ),
          );
        },
      ),
    );
  }

  Future<void> _pickPhotos() async {
    final remaining = 5 - _photos.length;
    if (remaining <= 0) return;
    final picked = await _picker.pickMultiImage(imageQuality: 85, maxWidth: 1600);
    if (picked.isNotEmpty) {
      setState(() {
        _photos.addAll(picked.take(remaining).map((x) => File(x.path)));
      });
    }
  }

  Future<void> _pickCertificate() async {
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      builder: (ctx) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Icons.camera_alt_rounded),
              title: const Text('Foto Piagam dengan Kamera'),
              subtitle: const Text('Pastikan terang, rata, dan seluruh sudut piagam terlihat'),
              onTap: () => Navigator.pop(ctx, ImageSource.camera),
            ),
            ListTile(
              leading: const Icon(Icons.photo_library_rounded),
              title: const Text('Pilih dari Galeri HP'),
              onTap: () => Navigator.pop(ctx, ImageSource.gallery),
            ),
          ],
        ),
      ),
    );
    if (source == null) return;
    final x = await _picker.pickImage(source: source, imageQuality: 90, maxWidth: 2000);
    if (x != null) {
      setState(() {
        _certificate = File(x.path);
        _certificatePending = false;
      });
    }
  }

  bool _validateStep(int step) {
    setState(() => _formError = null);
    if (step == 0) {
      final phoneDigits = _phoneCtrl.text.replaceAll(RegExp(r'[^0-9]'), '');
      if (phoneDigits.length < 9 || phoneDigits.length > 15) {
        _formError = 'Nomor HP / WhatsApp aktif wajib diisi (minimal 9–15 digit).';
        return false;
      }
      if (_titleCtrl.text.trim().isEmpty) {
        _formError = 'Judul laporan / nama lomba wajib diisi.';
        return false;
      }
      if (_reportType == 'juara' && _rankCtrl.text.trim().isEmpty) {
        _formError = 'Isi peringkat/juara yang diraih (contoh: Juara 1 / Medali Emas).';
        return false;
      }
      if (_categoryId == null) {
        _formError = 'Pilih kategori lomba.';
        return false;
      }
      if (_pembinaId == null) {
        _formError = 'Pilih guru pembina / pendamping.';
        return false;
      }
      if (_date == null) {
        _formError = 'Pilih tanggal pelaksanaan lomba.';
        return false;
      }
    } else if (step == 1) {
      if (_photos.isEmpty) {
        _formError = 'Minimal 1 foto kegiatan / penyerahan piala wajib diunggah.';
        return false;
      }
      if (_reportType == 'juara' && !_certificatePending && _certificate == null) {
        _formError = 'Upload foto Piagam, atau aktifkan saklar "Piagam belum dibagikan (menyusul)".';
        return false;
      }
    }
    return true;
  }

  Future<void> _submit() async {
    if (!_validateStep(0)) {
      setState(() => _step = 0);
      return;
    }
    if (!_validateStep(1)) {
      setState(() => _step = 1);
      return;
    }

    setState(() {
      _isSaving = true;
      _formError = null;
    });

    try {
      final dateStr =
          '${_date!.year}-${_date!.month.toString().padLeft(2, '0')}-${_date!.day.toString().padLeft(2, '0')}';

      final map = <String, dynamic>{
        'report_type': _reportType,
        'student_phone': _phoneCtrl.text.trim(),
        if (_selectedEvent != null) 'achievement_event_id': _selectedEvent!.id.toString(),
        'title': _titleCtrl.text.trim(),
        'event_name': _selectedEvent?.name ?? _titleCtrl.text.trim(),
        if (_organizerCtrl.text.trim().isNotEmpty) 'organizer': _organizerCtrl.text.trim(),
        'category_id': _categoryId.toString(),
        if (_extracurricularId != null) 'extracurricular_id': _extracurricularId.toString(),
        'pembina_id': _pembinaId.toString(),
        'field_category': _fieldCategory,
        'participation_type': _participationType,
        'level': _level,
        'achievement_date': dateStr,
        'rank': _reportType == 'partisipasi' ? 'Peserta' : _rankCtrl.text.trim(),
        'certificate_pending': _certificatePending ? '1' : '0',
        if (_eventUrlCtrl.text.trim().isNotEmpty) 'event_url': _eventUrlCtrl.text.trim(),
        if (_branchCtrl.text.trim().isNotEmpty) 'story_branch': _branchCtrl.text.trim(),
        if (_scaleCtrl.text.trim().isNotEmpty) 'story_scale': _scaleCtrl.text.trim(),
        if (_quoteCtrl.text.trim().isNotEmpty) 'story_quote': _quoteCtrl.text.trim(),
        'photo': await MultipartFile.fromFile(_photos.first.path, filename: 'photo_1.jpg'),
        if (_certificate != null)
          'certificate': await MultipartFile.fromFile(_certificate!.path, filename: 'certificate.jpg'),
      };

      final formData = FormData.fromMap(map);
      for (var i = 0; i < _photos.length; i++) {
        formData.files.add(
          MapEntry(
            'photos[]',
            await MultipartFile.fromFile(_photos[i].path, filename: 'photo_${i + 1}.jpg'),
          ),
        );
      }
      if (_participationType == 'beregu' && _selectedTeamMembers.isNotEmpty) {
        for (var i = 0; i < _selectedTeamMembers.length; i++) {
          formData.fields.add(MapEntry('team_member_ids[$i]', _selectedTeamMembers[i]['id'].toString()));
        }
      }

      await ApiClient.postForm('/achievements', formData);
      widget.onCreated();
    } catch (e) {
      if (mounted) setState(() => _formError = ApiClient.extractError(e));
    } finally {
      if (mounted) setState(() => _isSaving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.of(context).viewInsets.bottom;
    final safeBot = MediaQuery.of(context).padding.bottom;

    return Container(
      height: MediaQuery.of(context).size.height * 0.92,
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 14, 14, 10),
            child: Column(
              children: [
                Container(
                  width: 40,
                  height: 4,
                  decoration: BoxDecoration(color: AppColors.gray200, borderRadius: BorderRadius.circular(2)),
                ),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            _step == 0
                                ? 'Langkah 1 dari $_totalSteps • Data Utama'
                                : _step == 1
                                    ? 'Langkah 2 dari $_totalSteps • Foto & Piagam'
                                    : 'Langkah 3 dari $_totalSteps • Cerita Website',
                            style: const TextStyle(fontSize: 15, fontWeight: FontWeight.bold, color: AppColors.gray800),
                          ),
                          const Text(
                            'Proses cepat < 1 menit, berkas kurasi diurus admin.',
                            style: TextStyle(fontSize: 11, color: AppColors.gray500),
                          ),
                        ],
                      ),
                    ),
                    IconButton(
                      onPressed: () => Navigator.pop(context),
                      icon: const Icon(Icons.close_rounded),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                LinearProgressIndicator(
                  value: (_step + 1) / _totalSteps,
                  backgroundColor: AppColors.gray100,
                  color: const Color(0xFF0F2460),
                  borderRadius: BorderRadius.circular(4),
                  minHeight: 5,
                ),
              ],
            ),
          ),
          const Divider(height: 1),
          Expanded(
            child: SingleChildScrollView(
              padding: EdgeInsets.fromLTRB(18, 14, 18, 16 + bottom),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (_formError != null)
                    Container(
                      margin: const EdgeInsets.only(bottom: 12),
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: AppColors.red50,
                        borderRadius: BorderRadius.circular(10),
                        border: Border.all(color: AppColors.red500.withValues(alpha: 0.4)),
                      ),
                      child: Text(_formError!, style: const TextStyle(fontSize: 12, color: AppColors.red500, fontWeight: FontWeight.w600)),
                    ),
                  if (_step == 0) _buildStep1(),
                  if (_step == 1) _buildStep2(),
                  if (_step == 2) _buildStep3(),
                ],
              ),
            ),
          ),
          Container(
            padding: EdgeInsets.fromLTRB(18, 10, 18, 12 + safeBot),
            decoration: const BoxDecoration(
              color: Colors.white,
              border: Border(top: BorderSide(color: AppColors.gray200)),
            ),
            child: Row(
              children: [
                if (_step > 0) ...[
                  Expanded(
                    child: OutlinedButton(
                      onPressed: _isSaving ? null : () => setState(() => _step -= 1),
                      style: OutlinedButton.styleFrom(
                        minimumSize: const Size.fromHeight(46),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                      child: const Text('Kembali'),
                    ),
                  ),
                  const SizedBox(width: 10),
                ],
                Expanded(
                  flex: 2,
                  child: ElevatedButton(
                    onPressed: _isSaving
                        ? null
                        : () {
                            if (_step < _totalSteps - 1) {
                              if (_validateStep(_step)) {
                                setState(() => _step += 1);
                              }
                            } else {
                              _submit();
                            }
                          },
                    style: ElevatedButton.styleFrom(
                      backgroundColor: const Color(0xFF0F2460),
                      foregroundColor: Colors.white,
                      minimumSize: const Size.fromHeight(46),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                    ),
                    child: _isSaving
                        ? const SizedBox(
                            height: 20,
                            width: 20,
                            child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                          )
                        : Text(
                            _step < _totalSteps - 1 ? 'Lanjut' : 'Kirim Laporan',
                            style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                          ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildStep1() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text('Pilih Jenis Laporan *', style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold)),
        const SizedBox(height: 8),
        Row(
          children: [
            Expanded(
              child: _TypeOptionCard(
                selected: _reportType == 'juara',
                title: '🏆 Meraih Juara',
                subtitle: 'Tayang web & cek kurasi',
                onTap: () => setState(() => _reportType = 'juara'),
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: _TypeOptionCard(
                selected: _reportType == 'partisipasi',
                title: '🎯 Peserta Lomba',
                subtitle: '1 Siswa 1 Kompetisi',
                onTap: () => setState(() => _reportType = 'partisipasi'),
              ),
            ),
          ],
        ),
        const SizedBox(height: 14),

        // WAJIB No HP Siswa
        const Text('No. HP / WhatsApp Aktif Siswa *', style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold)),
        const SizedBox(height: 3),
        const Text('Wajib aktif agar Admin mudah menghubungi jika berkas perlu dilengkapi.', style: TextStyle(fontSize: 11, color: AppColors.gray500)),
        const SizedBox(height: 6),
        TextField(
          controller: _phoneCtrl,
          keyboardType: TextInputType.phone,
          decoration: _inputDec('Contoh: 081234567890', icon: Icons.phone_android_rounded),
        ),
        const SizedBox(height: 14),

        // Bank Lomba
        if (widget.events.isNotEmpty) ...[
          const Text('Pilih dari Bank Lomba (Opsional)', style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold)),
          const SizedBox(height: 6),
          InkWell(
            onTap: _pickEventFromBank,
            borderRadius: BorderRadius.circular(12),
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
              decoration: BoxDecoration(
                color: AppColors.blue50,
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: AppColors.blue600.withValues(alpha: 0.35)),
              ),
              child: Row(
                children: [
                  const Icon(Icons.library_books_rounded, size: 18, color: AppColors.blue600),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      _selectedEvent?.name ?? 'Cari ajang resmi di Bank Lomba...',
                      style: TextStyle(
                        fontSize: 12.5,
                        fontWeight: _selectedEvent != null ? FontWeight.bold : FontWeight.w500,
                        color: const Color(0xFF0F2460),
                      ),
                    ),
                  ),
                  const Icon(Icons.arrow_drop_down_rounded, color: Color(0xFF0F2460)),
                ],
              ),
            ),
          ),
          if (_selectedEvent != null)
            Padding(
              padding: const EdgeInsets.only(top: 5),
              child: Text(
                'Status Kurasi Ajang: ${_selectedEvent!.curationEligibilityLabel}',
                style: TextStyle(
                  fontSize: 11,
                  fontWeight: FontWeight.bold,
                  color: _selectedEvent!.curationEligibility == 'curated_simt' ? AppColors.emerald600 : AppColors.amber500,
                ),
              ),
            ),
          const SizedBox(height: 14),
        ],

        if (_reportType == 'juara') ...[
          const Text('Peringkat / Juara *', style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold)),
          const SizedBox(height: 6),
          TextField(
            controller: _rankCtrl,
            decoration: _inputDec('Contoh: Juara 1 / Medali Emas / Harapan 1'),
          ),
          const SizedBox(height: 14),
        ],

        Text(
          _reportType == 'partisipasi' ? 'Nama Lomba yang Diikuti *' : 'Judul Capaian / Nama Lomba *',
          style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold),
        ),
        const SizedBox(height: 6),
        TextField(
          controller: _titleCtrl,
          decoration: _inputDec(
            _reportType == 'partisipasi'
                ? 'Contoh: Peserta Olimpiade Matematika Unud 2026'
                : 'Contoh: Juara 1 OSN Matematika Provinsi Bali 2026',
          ),
        ),
        const SizedBox(height: 14),

        const Text('Penyelenggara', style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold)),
        const SizedBox(height: 6),
        TextField(
          controller: _organizerCtrl,
          decoration: _inputDec('Contoh: BPTI / Universitas Udayana / Disdikpora'),
        ),
        const SizedBox(height: 14),

        Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Tingkat *', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 6),
                  DropdownButtonFormField<String>(
                    value: _level,
                    isExpanded: true,
                    items: _levels.map((e) => DropdownMenuItem(value: e.$1, child: Text(e.$2, style: const TextStyle(fontSize: 12)))).toList(),
                    onChanged: (v) => setState(() => _level = v ?? 'kabupaten'),
                    decoration: _inputDec(''),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Rumpun Bidang *', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 6),
                  DropdownButtonFormField<String>(
                    value: _fieldCategory,
                    isExpanded: true,
                    items: _fieldCategories.map((e) => DropdownMenuItem(value: e.$1, child: Text(e.$2, style: const TextStyle(fontSize: 12)))).toList(),
                    onChanged: (v) => setState(() => _fieldCategory = v ?? 'akademik'),
                    decoration: _inputDec(''),
                  ),
                ],
              ),
            ),
          ],
        ),
        const SizedBox(height: 14),

        Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Kategori *', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 6),
                  DropdownButtonFormField<int>(
                    value: _categoryId,
                    isExpanded: true,
                    items: widget.categories.map((c) => DropdownMenuItem(value: c.id, child: Text(c.name, style: const TextStyle(fontSize: 12)))).toList(),
                    onChanged: (v) => setState(() => _categoryId = v),
                    decoration: _inputDec(''),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Tanggal *', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 6),
                  InkWell(
                    onTap: () async {
                      final picked = await showDatePicker(
                        context: context,
                        initialDate: _date ?? DateTime.now(),
                        firstDate: DateTime(2020),
                        lastDate: DateTime.now(),
                      );
                      if (picked != null) setState(() => _date = picked);
                    },
                    child: Container(
                      height: 46,
                      padding: const EdgeInsets.symmetric(horizontal: 10),
                      decoration: BoxDecoration(
                        color: AppColors.gray50,
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(color: AppColors.gray200),
                      ),
                      child: Row(
                        children: [
                          const Icon(Icons.calendar_today_rounded, size: 15, color: AppColors.gray500),
                          const SizedBox(width: 6),
                          Text(
                            _date == null ? 'Pilih' : '${_date!.day}/${_date!.month}/${_date!.year}',
                            style: const TextStyle(fontSize: 12),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
        const SizedBox(height: 14),

        const Text('Ekstrakurikuler Terkait (Opsional)', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
        const SizedBox(height: 6),
        DropdownButtonFormField<int?>(
          value: _extracurricularId,
          isExpanded: true,
          items: [
            const DropdownMenuItem<int?>(value: null, child: Text('— Tidak / Umum —', style: TextStyle(fontSize: 12))),
            ...widget.extracurriculars.map((e) => DropdownMenuItem<int?>(value: e.id, child: Text(e.name, style: const TextStyle(fontSize: 12)))),
          ],
          onChanged: (v) {
            setState(() {
              _extracurricularId = v;
              if (v != null) {
                final extra = widget.extracurriculars.where((e) => e.id == v).firstOrNull;
                if (extra?.pembinaId != null) {
                  _pembinaId = extra!.pembinaId;
                }
              }
            });
          },
          decoration: _inputDec(''),
        ),
        const SizedBox(height: 14),

        const Text('Guru Pembina / Pendamping *', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
        const SizedBox(height: 6),
        DropdownButtonFormField<int>(
          value: _pembinaId,
          isExpanded: true,
          items: widget.pembinas
              .map((p) => DropdownMenuItem(value: p.id, child: Text(p.label, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12))))
              .toList(),
          onChanged: (v) => setState(() => _pembinaId = v),
          decoration: _inputDec('Pilih guru pembina...'),
        ),
        const SizedBox(height: 14),

        const Text('Keikutsertaan', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
        const SizedBox(height: 6),
        DropdownButtonFormField<String>(
          value: _participationType,
          items: const [
            DropdownMenuItem(value: 'individu', child: Text('Individu (Perorangan)', style: TextStyle(fontSize: 12))),
            DropdownMenuItem(value: 'beregu', child: Text('Beregu (Tim)', style: TextStyle(fontSize: 12))),
          ],
          onChanged: (v) => setState(() => _participationType = v ?? 'individu'),
          decoration: _inputDec(''),
        ),
        if (_participationType == 'beregu') ...[
          const SizedBox(height: 10),
          OutlinedButton.icon(
            onPressed: _openTeamMemberPicker,
            icon: const Icon(Icons.group_add_rounded, size: 18),
            label: Text('Tambah Anggota Tim (${_selectedTeamMembers.length} Terpilih)'),
          ),
          if (_selectedTeamMembers.isNotEmpty)
            Wrap(
              spacing: 6,
              runSpacing: 4,
              children: _selectedTeamMembers
                  .map((m) => Chip(
                        label: Text(m['name'] ?? '', style: const TextStyle(fontSize: 11)),
                        onDeleted: () => setState(() => _selectedTeamMembers.removeWhere((x) => x['id'] == m['id'])),
                      ))
                  .toList(),
            ),
        ],
      ],
    );
  }

  Widget _buildStep2() {
    final isCandidateCuration = _reportType == 'juara' && _level != 'sekolah';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text('Foto Kegiatan / Penyerahan Piala * (1–5 Foto)', style: TextStyle(fontSize: 13, fontWeight: FontWeight.bold)),
        const SizedBox(height: 4),
        const Text('Akan dipakai sebagai bukti kegiatan & tampilan Website Sekolah.', style: TextStyle(fontSize: 11, color: AppColors.gray500)),
        const SizedBox(height: 10),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            ..._photos.asMap().entries.map((entry) => Stack(
                  children: [
                    ClipRRect(
                      borderRadius: BorderRadius.circular(10),
                      child: Image.file(entry.value, width: 84, height: 84, fit: BoxFit.cover),
                    ),
                    Positioned(
                      right: 2,
                      top: 2,
                      child: GestureDetector(
                        onTap: () => setState(() => _photos.removeAt(entry.key)),
                        child: Container(
                          padding: const EdgeInsets.all(2),
                          decoration: const BoxDecoration(color: Colors.black54, shape: BoxShape.circle),
                          child: const Icon(Icons.close, size: 14, color: Colors.white),
                        ),
                      ),
                    ),
                  ],
                )),
            if (_photos.length < 5)
              InkWell(
                onTap: _pickPhotos,
                borderRadius: BorderRadius.circular(10),
                child: Container(
                  width: 84,
                  height: 84,
                  decoration: BoxDecoration(
                    color: AppColors.gray50,
                    borderRadius: BorderRadius.circular(10),
                    border: Border.all(color: AppColors.gray300, style: BorderStyle.solid),
                  ),
                  child: const Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Icon(Icons.add_a_photo_rounded, color: AppColors.gray500),
                      SizedBox(height: 4),
                      Text('Tambah', style: TextStyle(fontSize: 10.5, color: AppColors.gray600)),
                    ],
                  ),
                ),
              ),
          ],
        ),
        const SizedBox(height: 18),

        // Toggle Piagam Menyusul
        Container(
          decoration: BoxDecoration(
            color: _certificatePending ? const Color(0xFFFFF7ED) : AppColors.gray50,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: _certificatePending ? const Color(0xFFFDBA74) : AppColors.gray200),
          ),
          child: SwitchListTile(
            value: _certificatePending,
            onChanged: (v) => setState(() {
              _certificatePending = v;
              if (v) _certificate = null;
            }),
            title: const Text(
              'Piagam belum dibagikan (menyusul)',
              style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold),
            ),
            subtitle: const Text(
              'Tetap lapor hari ini! Nanti bisa diunggah susulan dari tombol Lengkapi Berkas.',
              style: TextStyle(fontSize: 11, color: AppColors.gray600),
            ),
          ),
        ),
        if (!_certificatePending) ...[
          const SizedBox(height: 12),
          Text(
            _reportType == 'juara' ? 'Foto / Scan Piagam / Sertifikat *' : 'Foto / Scan Sertifikat Peserta (Opsional)',
            style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold),
          ),
          const SizedBox(height: 6),
          InkWell(
            onTap: _pickCertificate,
            borderRadius: BorderRadius.circular(12),
            child: Container(
              width: double.infinity,
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(
                color: _certificate != null ? const Color(0xFFECFDF5) : AppColors.gray50,
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: _certificate != null ? AppColors.emerald500 : AppColors.gray300),
              ),
              child: Row(
                children: [
                  Icon(
                    _certificate != null ? Icons.check_circle_rounded : Icons.document_scanner_rounded,
                    color: _certificate != null ? AppColors.emerald600 : AppColors.gray500,
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      _certificate != null ? 'Piagam siap diunggah (ketuk untuk ganti)' : 'Ambil foto / pilih scan piagam yang jelas',
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: _certificate != null ? AppColors.emerald600 : AppColors.gray700,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
        const SizedBox(height: 18),

        Text(
          isCandidateCuration
              ? 'Link Pengumuman / IG / Web Lomba (Disarankan untuk Kurasi)'
              : 'Link Informasi Lomba (Opsional)',
          style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold),
        ),
        const SizedBox(height: 6),
        TextField(
          controller: _eventUrlCtrl,
          keyboardType: TextInputType.url,
          decoration: _inputDec('https://instagram.com/... atau website lomba', icon: Icons.link_rounded),
        ),
      ],
    );
  }

  Widget _buildStep3() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(
            color: AppColors.blue50,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: AppColors.blue600.withValues(alpha: 0.25)),
          ),
          child: const Text(
            'Opsional — Jawaban singkat di bawah otomatis dirangkai sistem menjadi berita prestasi yang rapi di Website SMAN 1 Gianyar!',
            style: TextStyle(fontSize: 11.5, color: Color(0xFF0F2460), fontWeight: FontWeight.w600),
          ),
        ),
        const SizedBox(height: 14),
        const Text('1. Cabang / Kategori Spesifik (Opsional)', style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold)),
        const SizedBox(height: 6),
        TextField(
          controller: _branchCtrl,
          decoration: _inputDec('Contoh: Tunggal Putra U-17 / Karya Tulis Lingkungan'),
        ),
        const SizedBox(height: 14),
        const Text('2. Perkiraan Jumlah Peserta / Sekolah (Opsional)', style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold)),
        const SizedBox(height: 6),
        TextField(
          controller: _scaleCtrl,
          decoration: _inputDec('Contoh: 120 peserta dari 45 SMA se-Bali'),
        ),
        const SizedBox(height: 14),
        const Text('3. Kesan Singkat 1–2 Kalimat (Opsional)', style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold)),
        const SizedBox(height: 6),
        TextField(
          controller: _quoteCtrl,
          maxLines: 3,
          decoration: _inputDec('Contoh: Sangat bersyukur atas bimbingan pembina dan dukungan teman-teman.'),
        ),
      ],
    );
  }

  InputDecoration _inputDec(String hint, {IconData? icon}) => InputDecoration(
        hintText: hint,
        hintStyle: const TextStyle(fontSize: 12, color: AppColors.gray400),
        prefixIcon: icon != null ? Icon(icon, size: 18, color: AppColors.gray500) : null,
        filled: true,
        fillColor: AppColors.gray50,
        contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 11),
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12), borderSide: const BorderSide(color: AppColors.gray200)),
        enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(12), borderSide: const BorderSide(color: AppColors.gray200)),
      );
}

class _TypeOptionCard extends StatelessWidget {
  final bool selected;
  final String title;
  final String subtitle;
  final VoidCallback onTap;
  const _TypeOptionCard({required this.selected, required this.title, required this.subtitle, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(12),
      child: Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: selected ? const Color(0xFFEFF6FF) : AppColors.gray50,
          borderRadius: BorderRadius.circular(12),
          border: Border.all(
            color: selected ? const Color(0xFF0F2460) : AppColors.gray200,
            width: selected ? 1.8 : 1,
          ),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title, style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold, color: selected ? const Color(0xFF0F2460) : AppColors.gray800)),
            const SizedBox(height: 2),
            Text(subtitle, style: const TextStyle(fontSize: 10.5, color: AppColors.gray500)),
          ],
        ),
      ),
    );
  }
}

// ─── Bottom Sheet Lengkapi / Perbaiki Berkas Susulan ─────────────────────────

class _SupplementSheet extends StatefulWidget {
  final Achievement item;
  final String defaultPhone;
  final VoidCallback onUpdated;

  const _SupplementSheet({
    required this.item,
    required this.defaultPhone,
    required this.onUpdated,
  });

  @override
  State<_SupplementSheet> createState() => _SupplementSheetState();
}

class _SupplementSheetState extends State<_SupplementSheet> {
  final _picker = ImagePicker();
  late final TextEditingController _phoneCtrl;
  late final TextEditingController _urlCtrl;
  late final TextEditingController _quoteCtrl;
  File? _certificate;
  final List<File> _newPhotos = [];
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _phoneCtrl = TextEditingController(text: widget.item.studentPhone ?? widget.defaultPhone);
    _urlCtrl = TextEditingController(text: widget.item.eventUrl ?? '');
    _quoteCtrl = TextEditingController(text: widget.item.storyQuote ?? '');
  }

  @override
  void dispose() {
    _phoneCtrl.dispose();
    _urlCtrl.dispose();
    _quoteCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final map = <String, dynamic>{
        if (_phoneCtrl.text.trim().isNotEmpty) 'student_phone': _phoneCtrl.text.trim(),
        if (_urlCtrl.text.trim().isNotEmpty) 'event_url': _urlCtrl.text.trim(),
        if (_quoteCtrl.text.trim().isNotEmpty) 'story_quote': _quoteCtrl.text.trim(),
        if (_certificate != null)
          'certificate': await MultipartFile.fromFile(_certificate!.path, filename: 'certificate_susulan.jpg'),
      };
      final fd = FormData.fromMap(map);
      for (var i = 0; i < _newPhotos.length; i++) {
        fd.files.add(
          MapEntry(
            'photos[]',
            await MultipartFile.fromFile(_newPhotos[i].path, filename: 'photo_add_${i + 1}.jpg'),
          ),
        );
      }

      await ApiClient.postForm('/achievements/${widget.item.id}/supplement', fd);
      widget.onUpdated();
    } catch (e) {
      if (mounted) setState(() => _error = ApiClient.extractError(e));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.of(context).viewInsets.bottom;
    final safeBot = MediaQuery.of(context).padding.bottom;

    return Container(
      padding: EdgeInsets.fromLTRB(20, 16, 20, 16 + bottom + safeBot),
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Lengkapi / Perbaiki Berkas', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
            const SizedBox(height: 2),
            Text(widget.item.title, style: const TextStyle(fontSize: 12, color: AppColors.gray600)),
            if (_error != null) ...[
              const SizedBox(height: 10),
              Text(_error!, style: const TextStyle(fontSize: 12, color: AppColors.red500, fontWeight: FontWeight.w600)),
            ],
            const SizedBox(height: 14),
            OutlinedButton.icon(
              onPressed: () async {
                final x = await _picker.pickImage(source: ImageSource.gallery, imageQuality: 90, maxWidth: 2000);
                if (x != null) setState(() => _certificate = File(x.path));
              },
              icon: Icon(_certificate != null ? Icons.check_circle_rounded : Icons.upload_file_rounded),
              label: Text(_certificate != null ? 'Piagam Baru Dipilih' : 'Upload Foto / Scan Piagam'),
            ),
            const SizedBox(height: 8),
            OutlinedButton.icon(
              onPressed: () async {
                final list = await _picker.pickMultiImage(imageQuality: 85, maxWidth: 1600);
                if (list.isNotEmpty) {
                  setState(() => _newPhotos.addAll(list.take(5).map((x) => File(x.path))));
                }
              },
              icon: const Icon(Icons.add_a_photo_rounded),
              label: Text(_newPhotos.isNotEmpty ? 'Foto Tambahan (${_newPhotos.length})' : 'Tambah Foto Kegiatan'),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _phoneCtrl,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(labelText: 'No. HP / WhatsApp Siswa', border: OutlineInputBorder()),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _urlCtrl,
              keyboardType: TextInputType.url,
              decoration: const InputDecoration(labelText: 'Link Pengumuman / IG / Web Lomba', border: OutlineInputBorder()),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _quoteCtrl,
              maxLines: 2,
              decoration: const InputDecoration(labelText: 'Kesan Singkat (untuk Website)', border: OutlineInputBorder()),
            ),
            const SizedBox(height: 16),
            ElevatedButton(
              onPressed: _saving ? null : _submit,
              style: ElevatedButton.styleFrom(
                backgroundColor: const Color(0xFF0F2460),
                foregroundColor: Colors.white,
                minimumSize: const Size.fromHeight(46),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
              ),
              child: _saving
                  ? const SizedBox(height: 20, width: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                  : const Text('Simpan & Kirim Ulang', style: TextStyle(fontWeight: FontWeight.bold)),
            ),
          ],
        ),
      ),
    );
  }
}

class _ErrorView extends StatelessWidget {
  final String message;
  final VoidCallback onRetry;
  const _ErrorView({required this.message, required this.onRetry});

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.error_outline_rounded, size: 48, color: AppColors.red500),
            const SizedBox(height: 12),
            Text(message, textAlign: TextAlign.center, style: const TextStyle(fontSize: 13, color: AppColors.gray600)),
            const SizedBox(height: 12),
            ElevatedButton(onPressed: onRetry, child: const Text('Coba Lagi')),
          ],
        ),
      ),
    );
  }
}
