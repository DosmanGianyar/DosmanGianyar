import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';
import '../../models/guru_dashboard.dart';
import '../../models/user.dart';
import '../../providers/auth_provider.dart';
import '../../services/api_client.dart';
import '../../services/guru_service.dart';
import '../../theme/app_colors.dart';
import 'guru_absensi_harian_screen.dart';
import 'guru_conduct_screen.dart';
import 'guru_conduct_input_screen.dart';
import 'guru_qr_scanner_screen.dart';
import 'guru_input_nilai_screen.dart';
import 'guru_permit_screen.dart';
import 'guru_sarpras_screen.dart';
import 'guru_leger_screen.dart';
import 'guru_homeroom_extracurricular_screen.dart';
import 'guru_homeroom_competition_screen.dart';
import 'guru_homeroom_parent_login_screen.dart';
import 'guru_homeroom_consultation_screen.dart';
import '../kesiswaan/school_regulation_screen.dart';
import 'guru_teaching_session_screen.dart';
import 'guru_layanan_screen.dart';
import 'guru_gate_verification_screen.dart';
import 'guru_achievement_screen.dart';
import 'guru_extracurricular_screen.dart';
import '../humas/calendar_events_screen.dart';
import '../humas/gallery_list_screen.dart';
import '../../widgets/organization_honor_banner.dart';

class GuruHomeScreen extends StatefulWidget {
  const GuruHomeScreen({super.key});

  @override
  State<GuruHomeScreen> createState() => _GuruHomeScreenState();
}

class _GuruHomeScreenState extends State<GuruHomeScreen> {
  GuruDashboard? _dashboard;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() { _loading = true; _error = null; });
    try {
      final dashFuture = GuruService.getDashboard();
      final meFuture = context.read<AuthProvider>().refreshMe();
      final data = await dashFuture;
      await meFuture;
      if (mounted) setState(() { _dashboard = data; _loading = false; });
    } catch (e) {
      if (mounted) setState(() { _error = e.toString(); _loading = false; });
    }
  }

  @override
  Widget build(BuildContext context) {
    final user      = context.watch<AuthProvider>().user;
    final fullName  = user?.name ?? 'Guru';

    return RefreshIndicator(
      onRefresh: _load,
      child: SingleChildScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 20, 16, 24),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            // ─── Header: Profil Guru Ringkas & Bersih (Tabler Top Accent) ───
            Container(
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: AppColors.gray200),
              ),
              clipBehavior: Clip.antiAlias,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Container(height: 3, color: const Color(0xFF206BC4)),
                  Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          crossAxisAlignment: CrossAxisAlignment.center,
                          children: [
                            Builder(
                              builder: (context) {
                                final photoUrl = user?.photoUrl;
                                final hasPhoto = photoUrl != null && photoUrl.trim().isNotEmpty;
                                return CircleAvatar(
                                  radius: 22,
                                  backgroundColor: const Color(0xFFEBF3FE),
                                  backgroundImage: hasPhoto ? NetworkImage(photoUrl) : null,
                                  child: !hasPhoto
                                      ? Text(
                                          user?.initials ?? 'G',
                                          style: const TextStyle(
                                            fontSize: 15,
                                            fontWeight: FontWeight.w700,
                                            color: Color(0xFF206BC4),
                                          ),
                                        )
                                      : null,
                                );
                              },
                            ),
                            const SizedBox(width: 12),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    DateFormat('EEEE, d MMMM y', 'id_ID').format(DateTime.now()),
                                    style: const TextStyle(
                                      fontSize: 11,
                                      color: AppColors.gray500,
                                      fontWeight: FontWeight.w500,
                                    ),
                                  ),
                                  const SizedBox(height: 2),
                                  Text(
                                    fullName,
                                    style: const TextStyle(
                                      fontSize: 16,
                                      fontWeight: FontWeight.w700,
                                      color: AppColors.gray900,
                                    ),
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                        _buildSubjectBadges(user),
                        if (user != null && user.organizations.isNotEmpty)
                          OrganizationInlineChips(
                            organizations: user.organizations,
                            isTeacher: true,
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),

            // ─── Kartu Eksklusif Pembina OSIS / MPK (Paling Depan) ────────
            if (user != null && user.organizations.isNotEmpty) ...[
              OrganizationHonorBanner(
                user: user,
                onTapOrganization: (org) => Navigator.push(
                  context,
                  MaterialPageRoute(
                    builder: (_) => GuruExtracurricularScreen(
                      initialExtracurricularId: org.extracurricularId,
                    ),
                  ),
                ),
                footerWidget: Row(
                  children: [
                    Expanded(
                      child: FilledButton.icon(
                        onPressed: () => Navigator.push(
                          context,
                          MaterialPageRoute(
                            builder: (_) => GuruExtracurricularScreen(
                              initialExtracurricularId:
                                  user.organizations.first.extracurricularId,
                            ),
                          ),
                        ),
                        icon: const Icon(Icons.fact_check_outlined, size: 15),
                        label: const Text(
                          'Kelola Organisasi',
                          style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700),
                        ),
                        style: FilledButton.styleFrom(
                          backgroundColor: const Color(0xFFD97706),
                          foregroundColor: const Color(0xFF071636),
                          padding: const EdgeInsets.symmetric(vertical: 8),
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(8),
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: OutlinedButton(
                        onPressed: () => _showPendingExtraMembersModal(context),
                        style: OutlinedButton.styleFrom(
                          foregroundColor: const Color(0xFFFDE68A),
                          side: const BorderSide(color: Color(0x80FDE68A)),
                          padding: const EdgeInsets.symmetric(vertical: 8),
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(8),
                          ),
                        ),
                        child: const Text(
                          'Persetujuan Anggota',
                          style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 14),
            ],

            // ─── Stat Cards / Loading / Error ────────────────────────────
            if (_loading)
              const Center(
                child: Padding(
                  padding: EdgeInsets.all(48),
                  child: CircularProgressIndicator(),
                ),
              )
            else if (_error != null)
              _buildError()
            else if (_dashboard != null) ...[
              _buildPiketAndScanRow(),
              _buildPembinaBanner(_dashboard!),
              _buildTodayScheduleCard(context, _dashboard!),
              _buildStatGrid(_dashboard!),
              const SizedBox(height: 16),
              if (_dashboard!.recentAlerts.isNotEmpty) ...[
                _buildAlertList(_dashboard!),
                const SizedBox(height: 20),
              ],
              _buildQuickActions(),
              const SizedBox(height: 20),
              _buildWeeklyJournals(_dashboard!),
            ],
          ],
        ),
      ),
    );
  }

  Widget _buildSubjectBadges(User? user) {
    List<String> subjects = [];
    if (_dashboard != null && _dashboard!.mySubjects.isNotEmpty) {
      subjects = _dashboard!.mySubjects;
    } else if (user != null) {
      if (user.subjects.isNotEmpty) {
        subjects = user.subjects.map((s) => s.name).toList();
      } else if (user.subject != null && user.subject!.isNotEmpty) {
        subjects = user.subject!.split(',').map((s) => s.trim()).where((s) => s.isNotEmpty).toList();
      }
    }

    if (subjects.isEmpty) return const SizedBox.shrink();

    return Padding(
      padding: const EdgeInsets.only(top: 10),
      child: Wrap(
        spacing: 6,
        runSpacing: 4,
        children: subjects.map((sub) => Container(
          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3.5),
          decoration: BoxDecoration(
            color: AppColors.slate100,
            borderRadius: BorderRadius.circular(6),
            border: Border.all(color: AppColors.gray200),
          ),
          child: Text(
            sub,
            style: const TextStyle(
              fontSize: 11,
              fontWeight: FontWeight.w600,
              color: AppColors.gray700,
            ),
          ),
        )).toList(),
      ),
    );
  }

  Widget _buildPiketAndScanRow() {
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Row(
        children: [
          Expanded(
            child: Material(
              color: Colors.white,
              borderRadius: BorderRadius.circular(12),
              child: InkWell(
                borderRadius: BorderRadius.circular(12),
                onTap: () {
                  Navigator.push(
                    context,
                    MaterialPageRoute(builder: (_) => const GuruGateVerificationScreen()),
                  );
                },
                child: Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: AppColors.gray200),
                  ),
                  child: Row(
                    children: [
                      Container(
                        width: 36,
                        height: 36,
                        decoration: BoxDecoration(
                          color: AppColors.amber50,
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: const Icon(Icons.fact_check_outlined, color: AppColors.amber700, size: 19),
                      ),
                      const SizedBox(width: 10),
                      const Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Piket Gerbang',
                              style: TextStyle(
                                fontSize: 12.5,
                                fontWeight: FontWeight.w700,
                                color: AppColors.gray900,
                              ),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                            SizedBox(height: 1),
                            Text(
                              'Verifikasi terlambat',
                              style: TextStyle(
                                fontSize: 10.5,
                                color: AppColors.gray500,
                              ),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Material(
              color: Colors.white,
              borderRadius: BorderRadius.circular(12),
              child: InkWell(
                borderRadius: BorderRadius.circular(12),
                onTap: _openDashboardScanDialog,
                child: Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: AppColors.gray200),
                  ),
                  child: Row(
                    children: [
                      Container(
                        width: 36,
                        height: 36,
                        decoration: BoxDecoration(
                          color: AppColors.blue50,
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: const Icon(Icons.qr_code_scanner_rounded, color: AppColors.blue600, size: 19),
                      ),
                      const SizedBox(width: 10),
                      const Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Scan Kartu',
                              style: TextStyle(
                                fontSize: 12.5,
                                fontWeight: FontWeight.w700,
                                color: AppColors.gray900,
                              ),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                            SizedBox(height: 1),
                            Text(
                              'Catat poin siswa',
                              style: TextStyle(
                                fontSize: 10.5,
                                color: AppColors.gray500,
                              ),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _openDashboardScanDialog() async {
    final code = await Navigator.push<String>(
      context,
      MaterialPageRoute(builder: (_) => const GuruQrScannerScreen()),
    );

    if (code == null || code.trim().isEmpty) return;

    if (mounted) {
      Navigator.push(
        context,
        MaterialPageRoute(
          builder: (_) => GuruConductInputScreen(initialCode: code.trim()),
        ),
      );
    }
  }

  Widget _buildPembinaBanner(GuruDashboard data) {
    final extraOnly = data.myExtracurriculars.where((e) => !e.isOrganisasi).toList();
    if (extraOnly.isEmpty) return const SizedBox.shrink();

    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.gray200),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(Icons.groups_2_outlined, size: 18, color: AppColors.blue600),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  'Pembina Ekstrakurikuler (${extraOnly.length})',
                  style: const TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w700,
                    color: AppColors.gray900,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Wrap(
            spacing: 6,
            runSpacing: 6,
            children: extraOnly.map((e) => GestureDetector(
              onTap: () => Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) => GuruExtracurricularScreen(initialExtracurricularId: e.id),
                ),
              ),
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                decoration: BoxDecoration(
                  color: AppColors.emerald50,
                  borderRadius: BorderRadius.circular(6),
                  border: Border.all(color: AppColors.emerald200),
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      '${e.name} (${e.membersCount})',
                      style: const TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w600,
                        color: AppColors.emerald700,
                      ),
                    ),
                    const SizedBox(width: 4),
                    const Icon(Icons.open_in_new_rounded, size: 11, color: AppColors.emerald600),
                  ],
                ),
              ),
            )).toList(),
          ),
          const SizedBox(height: 10),
          SizedBox(
            width: double.infinity,
            child: FilledButton.icon(
              onPressed: () => Navigator.push(
                context,
                MaterialPageRoute(builder: (_) => const GuruExtracurricularScreen()),
              ),
              icon: const Icon(Icons.fact_check_outlined, size: 16),
              label: const Text(
                'Jurnal & Absen Ekstra',
                style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
              ),
              style: FilledButton.styleFrom(
                backgroundColor: AppColors.emerald600,
                padding: const EdgeInsets.symmetric(vertical: 9),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
              ),
            ),
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const GuruAchievementScreen())),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: AppColors.gray800,
                    side: const BorderSide(color: AppColors.gray200),
                    padding: const EdgeInsets.symmetric(vertical: 8),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                  ),
                  child: const Text(
                    'Prestasi Binaan',
                    style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: OutlinedButton(
                  onPressed: () => _showPendingExtraMembersModal(context),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: AppColors.blue600,
                    side: const BorderSide(color: AppColors.blue200),
                    padding: const EdgeInsets.symmetric(vertical: 8),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                  ),
                  child: const Text(
                    'Persetujuan Anggota',
                    style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600),
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  // ─── Histori Jurnal Mengajar (Per Minggu) ───────────────────────────────────
  Widget _buildWeeklyJournals(GuruDashboard data) {
    if (data.weeklyJournals.isEmpty) {
      return Container(
        width: double.infinity,
        padding: const EdgeInsets.all(20),
        decoration: BoxDecoration(
          color: AppColors.white,
          borderRadius: BorderRadius.circular(AppRadius.xl),
          border: Border.all(color: AppColors.gray100),
          boxShadow: AppShadow.sm,
        ),
        child: const Center(
          child: Text(
            'Belum ada histori jurnal mengajar yang dibuat.',
            style: TextStyle(fontSize: 12, color: AppColors.gray400),
          ),
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Row(
          children: [
            Icon(Icons.history_edu_rounded, size: 18, color: AppColors.blue600),
            SizedBox(width: 8),
            Text(
              'Histori Jurnal Mengajar (Per Minggu)',
              style: TextStyle(
                fontSize: 14,
                fontWeight: FontWeight.w700,
                color: AppColors.gray800,
              ),
            ),
          ],
        ),
        const SizedBox(height: 10),
        ListView.separated(
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          itemCount: data.weeklyJournals.length,
          separatorBuilder: (_, __) => const SizedBox(height: 12),
          itemBuilder: (_, i) {
            final group = data.weeklyJournals[i];
            return Container(
              decoration: BoxDecoration(
                color: AppColors.white,
                borderRadius: BorderRadius.circular(AppRadius.xl),
                border: Border.all(color: AppColors.gray100),
                boxShadow: AppShadow.sm,
              ),
              clipBehavior: Clip.antiAlias,
              child: ExpansionTile(
                initiallyExpanded: i == 0,
                tilePadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
                childrenPadding: const EdgeInsets.all(12),
                backgroundColor: AppColors.white,
                collapsedBackgroundColor: AppColors.white,
                shape: const Border(),
                collapsedShape: const Border(),
                title: Row(
                  children: [
                    Container(
                      width: 8, height: 8,
                      decoration: const BoxDecoration(
                        color: AppColors.blue600,
                        shape: BoxShape.circle,
                      ),
                    ),
                    const SizedBox(width: 8),
                    Text(
                      'Minggu (${group.weekRange})',
                      style: const TextStyle(fontSize: 13, fontWeight: FontWeight.bold, color: AppColors.gray800),
                    ),
                  ],
                ),
                trailing: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                  decoration: BoxDecoration(
                    color: AppColors.blue50,
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: Text(
                    '${group.count} jurnal',
                    style: const TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: AppColors.blue600),
                  ),
                ),
                children: group.journals.map((j) {
                  return Container(
                    margin: const EdgeInsets.only(bottom: 8),
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: AppColors.gray50,
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(color: AppColors.gray200),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Text(
                              j.dateFormatted,
                              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.gray800),
                            ),
                            const Spacer(),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                              decoration: BoxDecoration(
                                color: AppColors.blue100,
                                borderRadius: BorderRadius.circular(4),
                              ),
                              child: Text(
                                '${j.className} • Jam ${j.period}',
                                style: const TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: AppColors.blue800),
                              ),
                            ),
                          ],
                        ),
                        if (j.tpCode != null || j.tpDescription != null) ...[
                          const SizedBox(height: 6),
                          Container(
                            width: double.infinity,
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                            decoration: BoxDecoration(
                              color: AppColors.indigo700.withValues(alpha: 0.08),
                              borderRadius: BorderRadius.circular(6),
                            ),
                            child: Text(
                              'TP: ${j.tpCode != null ? "[${j.tpCode}] " : ""}${j.tpDescription ?? ""}',
                              style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: AppColors.indigo700),
                            ),
                          ),
                        ],
                        const SizedBox(height: 6),
                        Text('Materi: ${j.material}', style: const TextStyle(fontSize: 11, color: AppColors.gray800)),
                        Text('Aktivitas: ${j.activity}', style: const TextStyle(fontSize: 11, color: AppColors.gray600)),
                        if (j.notes != null && j.notes!.isNotEmpty)
                          Text('Catatan: ${j.notes}', style: const TextStyle(fontSize: 11, fontStyle: FontStyle.italic, color: AppColors.gray500)),
                        if (j.absentStudents.isNotEmpty) ...[
                          const SizedBox(height: 6),
                          Wrap(
                            spacing: 4,
                            children: j.absentStudents.map((abs) => Container(
                              padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                              decoration: BoxDecoration(
                                color: AppColors.red50,
                                borderRadius: BorderRadius.circular(4),
                                border: Border.all(color: AppColors.red100),
                              ),
                              child: Text(
                                '${abs['student_name']} (${abs['status']?.toUpperCase()})',
                                style: const TextStyle(fontSize: 10, color: AppColors.red500, fontWeight: FontWeight.w600),
                              ),
                            )).toList(),
                          ),
                        ],
                      ],
                    ),
                  );
                }).toList(),
              ),
            );
          },
        ),
      ],
    );
  }

  // ─── Stat Cards ─────────────────────────────────────────────────────────────
  Widget _buildStatGrid(GuruDashboard data) {
    final journalCount = data.totalJournals;
    final isHomeroom = data.isHomeroom;

    return Row(
      children: [
        if (isHomeroom) ...[
          Expanded(
            child: _StatCard(
              label:     'Total Siswa',
              value:     data.totalStudents.toString(),
              subtitle:  'Siswa Perwalian >',
              icon:      Icons.groups_rounded,
              iconColor: AppColors.blue600,
              iconBg:    AppColors.blue100,
              onTap: () {
                Navigator.push(
                  context,
                  MaterialPageRoute(
                    builder: (_) => GuruAbsensiHarianScreen(
                      classes: const [],
                      initialClassId: data.homeroomClassId,
                    ),
                  ),
                );
              },
            ),
          ),
          const SizedBox(width: 12),
        ],
        Expanded(
          child: _StatCard(
            label:     'Jurnal Saya',
            value:     journalCount.toString(),
            subtitle:  'Histori Mengajar >',
            icon:      Icons.menu_book_rounded,
            iconColor: AppColors.emerald600,
            iconBg:    const Color(0xFFECFDF5),
            onTap: () {
              Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) => const GuruTeachingSessionScreen(),
                ),
              );
            },
          ),
        ),
      ],
    );
  }

  // ─── Quick Action Grid ────────────────────────────────────────────────────────

  // ─── Quick Action Grid ────────────────────────────────────────────────────────
  Widget _buildQuickActions() {
    final menuItems = [
      {
        'title': 'Sesi Mengajar',
        'subtitle': 'Absensi & Jurnal',
        'icon': Icons.timer_outlined,
        'color': AppColors.blue600,
        'bg': AppColors.blue50,
        'onTap': () => Navigator.push(context, MaterialPageRoute(builder: (_) => const GuruTeachingSessionScreen())),
      },
      {
        'title': 'Input Nilai',
        'subtitle': 'Penilaian Siswa',
        'icon': Icons.assignment_turned_in_rounded,
        'color': AppColors.emerald600,
        'bg': const Color(0xFFECFDF5),
        'onTap': () => Navigator.push(context, MaterialPageRoute(builder: (_) => const GuruInputNilaiScreen())),
      },
      {
        'title': 'Kedisiplinan',
        'subtitle': 'Poin Pelanggaran',
        'icon': Icons.warning_amber_rounded,
        'color': AppColors.orange600,
        'bg': AppColors.orange50,
        'onTap': () => Navigator.push(context, MaterialPageRoute(builder: (_) => const GuruConductScreen(classes: []))),
      },
      {
        'title': 'Persetujuan Izin',
        'subtitle': 'Izin / Dispensasi',
        'icon': Icons.mark_email_unread_rounded,
        'color': AppColors.teal600,
        'bg': const Color(0xFFCCFBF1),
        'onTap': () => Navigator.push(context, MaterialPageRoute(builder: (_) => const GuruPermitScreen())),
      },
      {
        'title': 'Sarana Prasarana',
        'subtitle': 'Peminjaman Asset',
        'icon': Icons.inventory_2_rounded,
        'color': const Color(0xFF4F46E5),
        'bg': const Color(0xFFEEF2FF),
        'onTap': () => Navigator.push(context, MaterialPageRoute(builder: (_) => const GuruSarprasScreen())),
      },
      {
        'title': 'Tata Tertib',
        'subtitle': 'Aturan & Sanksi',
        'icon': Icons.balance_rounded,
        'color': const Color(0xFF7C3AED),
        'bg': const Color(0xFFF5F3FF),
        'onTap': () => Navigator.push(context, MaterialPageRoute(builder: (_) => const SchoolRegulationScreen())),
      },
      {
        'title': 'Layanan & Direktori',
        'subtitle': 'Wali Kelas, Ekstra, Piket',
        'icon': Icons.business_center_rounded,
        'color': AppColors.indigo600,
        'bg': const Color(0xFFE0E7FF),
        'onTap': () => Navigator.push(context, MaterialPageRoute(builder: (_) => const GuruLayananScreen())),
      },
      {
        'title': 'Konsultasi BK',
        'subtitle': 'Bimbingan Siswa',
        'icon': Icons.record_voice_over_rounded,
        'color': const Color(0xFF0284C7),
        'bg': const Color(0xFFE0F2FE),
        'onTap': () => Navigator.push(context, MaterialPageRoute(builder: (_) => const GuruHomeroomConsultationScreen())),
      },
      {
        'title': 'Galeri Kegiatan',
        'subtitle': 'Upload Foto (Maks 10)',
        'icon': Icons.photo_library_rounded,
        'color': const Color(0xFFDB2777),
        'bg': const Color(0xFFFCE7F3),
        'onTap': () => Navigator.push(context, MaterialPageRoute(builder: (_) => const GalleryListScreen())),
      },
      {
        'title': 'Kalender Kegiatan',
        'subtitle': 'Agenda & Notifikasi',
        'icon': Icons.calendar_month_rounded,
        'color': const Color(0xFF2563EB),
        'bg': const Color(0xFFDBEAFE),
        'onTap': () => Navigator.push(context, MaterialPageRoute(builder: (_) => const CalendarEventsScreen())),
      },
      {
        'title': 'Laporan Wali Kelas',
        'subtitle': 'Leger & Ranking PDF',
        'icon': Icons.leaderboard_rounded,
        'color': const Color(0xFF059669),
        'bg': const Color(0xFFD1FAE5),
        'onTap': () => Navigator.push(context, MaterialPageRoute(builder: (_) => const GuruLegerScreen())),
      },
      {
        'title': 'Ekstra Kelas Wali',
        'subtitle': 'Siswa & Pilihan Ekstra',
        'icon': Icons.groups_2_rounded,
        'color': const Color(0xFF2563EB),
        'bg': const Color(0xFFDBEAFE),
        'onTap': () => Navigator.push(context, MaterialPageRoute(builder: (_) => const GuruHomeroomExtracurricularScreen())),
      },
      {
        'title': 'Login Ortu Kelas',
        'subtitle': 'Pantau Akun Orang Tua',
        'icon': Icons.family_restroom_rounded,
        'color': const Color(0xFF7C3AED),
        'bg': const Color(0xFFEDE9FE),
        'onTap': () => Navigator.push(context, MaterialPageRoute(builder: (_) => const GuruHomeroomParentLoginScreen())),
      },
      {
        'title': '1 Siswa 1 Kompetisi',
        'subtitle': 'Progres Lomba Kelas',
        'icon': Icons.flag_rounded,
        'color': const Color(0xFFD97706),
        'bg': const Color(0xFFFEF3C7),
        'onTap': () => Navigator.push(context, MaterialPageRoute(builder: (_) => const GuruHomeroomCompetitionScreen())),
      },
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text(
          'Menu Utama Guru',
          style: TextStyle(fontSize: 14, fontWeight: FontWeight.w700, color: AppColors.gray800),
        ),
        const SizedBox(height: 10),
        GridView.builder(
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: 2,
            childAspectRatio: 2.3,
            crossAxisSpacing: 10,
            mainAxisSpacing: 10,
          ),
          itemCount: menuItems.length,
          itemBuilder: (context, i) {
            final item = menuItems[i];
            final color = item['color'] as Color;
            final bg = item['bg'] as Color;
            return GestureDetector(
              onTap: item['onTap'] as VoidCallback,
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                decoration: BoxDecoration(
                  color: AppColors.white,
                  borderRadius: BorderRadius.circular(AppRadius.xl),
                  border: Border.all(color: AppColors.gray100),
                  boxShadow: AppShadow.sm,
                ),
                child: Row(
                  children: [
                    Container(
                      width: 36,
                      height: 38,
                      decoration: BoxDecoration(
                        color: bg,
                        borderRadius: BorderRadius.circular(10),
                      ),
                      child: Icon(item['icon'] as IconData, color: color, size: 20),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            item['title'] as String,
                            style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: AppColors.gray800),
                            maxLines: 1, overflow: TextOverflow.ellipsis,
                          ),
                          const SizedBox(height: 2),
                          Text(
                            item['subtitle'] as String,
                            style: const TextStyle(fontSize: 10, color: AppColors.gray400),
                            maxLines: 1, overflow: TextOverflow.ellipsis,
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            );
          },
        ),
      ],
    );
  }

  // ─── Alert List ──────────────────────────────────────────────────────────────
  Widget _buildAlertList(GuruDashboard data) {
    final hasAlerts = data.recentAlerts.isNotEmpty;
    return Container(
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: AppColors.white,
        borderRadius: BorderRadius.circular(AppRadius.xl2),
        border: Border.all(color: AppColors.gray100),
        boxShadow: AppShadow.sm,
      ),
      child: Column(
        children: [
          // Header
          Container(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
            decoration: BoxDecoration(
              color: hasAlerts ? AppColors.orange50 : AppColors.gray50,
            ),
            child: Row(
              children: [
                Icon(
                  Icons.warning_amber_rounded,
                  size: 16,
                  color: hasAlerts ? AppColors.orange600 : AppColors.gray400,
                ),
                const SizedBox(width: 8),
                Text(
                  'Siswa Catatan Negatif Terbanyak',
                  style: TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                    color: hasAlerts ? const Color(0xFF9A3412) : AppColors.gray500,
                  ),
                ),
              ],
            ),
          ),
          const Divider(height: 1, color: AppColors.gray100),

          // Content
          if (!hasAlerts)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 24),
              child: Center(
                child: Text(
                  'Tidak ada alert poin kritis',
                  style: TextStyle(fontSize: 13, color: AppColors.gray400),
                ),
              ),
            )
          else
            ...data.recentAlerts.asMap().entries.map((e) {
              final isLast  = e.key == data.recentAlerts.length - 1;
              final alert   = e.value;
              return Container(
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                decoration: BoxDecoration(
                  border: isLast
                      ? null
                      : const Border(bottom: BorderSide(color: AppColors.gray100, width: 0.5)),
                ),
                child: Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            alert.name,
                            style: const TextStyle(
                              fontSize: 13,
                              fontWeight: FontWeight.w600,
                              color: AppColors.gray800,
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            alert.schoolClass,
                            style: const TextStyle(fontSize: 11, color: AppColors.gray500),
                          ),
                        ],
                      ),
                    ),
                    Row(
                      children: [
                        Text(
                          '${alert.pelanggaranCount}',
                          style: const TextStyle(
                            fontSize: 18,
                            fontWeight: FontWeight.w800,
                            color: AppColors.red500,
                          ),
                        ),
                        const SizedBox(width: 4),
                        const Text(
                          'catatan negatif',
                          style: TextStyle(fontSize: 11, color: AppColors.gray400),
                        ),
                      ],
                    ),
                  ],
                ),
              );
            }),
        ],
      ),
    );
  }

  Widget _buildError() {
    return Center(
      child: Column(
        children: [
          const SizedBox(height: 48),
          const Icon(Icons.cloud_off_rounded, size: 48, color: AppColors.gray400),
          const SizedBox(height: 12),
          const Text('Gagal memuat data', style: TextStyle(fontSize: 14, color: AppColors.gray600)),
          const SizedBox(height: 8),
          TextButton(onPressed: _load, child: const Text('Coba Lagi')),
        ],
      ),
    );
  }

  // ─── Jadwal Mengajar Guru (Hari Ini & Perminggu) ─────────────────────────
  Widget _buildTodayScheduleCard(BuildContext context, GuruDashboard data) {
    return Container(
      margin: const EdgeInsets.only(bottom: 16),
      decoration: BoxDecoration(
        color: AppColors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.gray200),
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Header Card
          Material(
            color: AppColors.slate100.withValues(alpha: 0.7),
            child: InkWell(
              onTap: () => _showWeeklyScheduleModal(context, data),
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
                decoration: const BoxDecoration(
                  border: Border(bottom: BorderSide(color: AppColors.gray200)),
                ),
                child: Row(
                  children: [
                    const Icon(Icons.calendar_today_outlined, color: AppColors.gray700, size: 16),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        'Jadwal Mengajar (${data.todayDayName})',
                        style: const TextStyle(
                          fontSize: 13,
                          fontWeight: FontWeight.w700,
                          color: AppColors.gray900,
                        ),
                      ),
                    ),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(6),
                        border: Border.all(color: AppColors.gray200),
                      ),
                      child: const Row(
                        children: [
                          Text('Perminggu', style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.w600, color: AppColors.gray700)),
                          SizedBox(width: 2),
                          Icon(Icons.chevron_right_rounded, size: 14, color: AppColors.gray500),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),

          // Body Content
          Padding(
            padding: const EdgeInsets.all(12),
            child: data.todaySchedules.isNotEmpty
                ? Column(
                    children: data.todaySchedules.map((sch) {
                      return InkWell(
                        onTap: () {
                          Navigator.push(
                            context,
                            MaterialPageRoute(
                              builder: (_) => GuruTeachingSessionScreen(
                                initialClassId: sch.classId,
                                initialSubjectId: sch.subjectId,
                                initialPeriod: sch.period,
                                initialPeriods: sch.periods.isNotEmpty ? sch.periods : [sch.period],
                              ),
                            ),
                          );
                        },
                        borderRadius: BorderRadius.circular(10),
                        child: Container(
                          margin: const EdgeInsets.only(bottom: 8),
                          padding: const EdgeInsets.all(12),
                          decoration: BoxDecoration(
                            color: Colors.white,
                            borderRadius: BorderRadius.circular(10),
                            border: Border.all(color: AppColors.gray200),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  Wrap(
                                    spacing: 4,
                                    runSpacing: 4,
                                    children: (sch.periods.isNotEmpty ? sch.periods : [sch.period]).map((p) => Container(
                                      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 3),
                                      decoration: BoxDecoration(
                                        color: AppColors.blue50,
                                        borderRadius: BorderRadius.circular(6),
                                        border: Border.all(color: AppColors.blue200),
                                      ),
                                      child: Text(
                                        'Jam $p',
                                        style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: AppColors.blue700),
                                      ),
                                    )).toList(),
                                  ),
                                  Text(
                                    '${sch.startTime} - ${sch.endTime}',
                                    style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: AppColors.gray600),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 8),
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  Text(
                                    'Kelas ${sch.className}',
                                    style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w700, color: AppColors.gray900),
                                  ),
                                  if (sch.room != null && sch.room!.isNotEmpty)
                                    Container(
                                      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                                      decoration: BoxDecoration(
                                        color: AppColors.slate100,
                                        borderRadius: BorderRadius.circular(4),
                                      ),
                                      child: Text(
                                        sch.room!,
                                        style: const TextStyle(fontSize: 10.5, fontWeight: FontWeight.w600, color: AppColors.gray600),
                                      ),
                                    ),
                                ],
                              ),
                              const SizedBox(height: 3),
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  Expanded(
                                    child: Text(
                                      sch.subjectName,
                                      style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w500, color: AppColors.gray600),
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                    ),
                                  ),
                                  const Row(
                                    children: [
                                      Text(
                                        'Isi Jurnal',
                                        style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: AppColors.blue600),
                                      ),
                                      SizedBox(width: 2),
                                      Icon(Icons.arrow_forward_ios_rounded, size: 10, color: AppColors.blue600),
                                    ],
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      );
                    }).toList(),
                  )
                : Padding(
                    padding: const EdgeInsets.symmetric(vertical: 8),
                    child: Center(
                      child: Column(
                        children: [
                          Text(
                            'Tidak ada jadwal mengajar pada hari ${data.todayDayName}.',
                            style: const TextStyle(fontSize: 12, color: AppColors.gray500),
                          ),
                          const SizedBox(height: 4),
                          GestureDetector(
                            onTap: () => _showWeeklyScheduleModal(context, data),
                            child: const Text(
                              'Lihat Jadwal Perminggu →',
                              style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: AppColors.blue600),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
          ),
        ],
      ),
    );
  }

  void _showWeeklyScheduleModal(BuildContext context, GuruDashboard data) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(16)),
      ),
      builder: (ctx) {
        final days = [
          {'day': 1, 'name': 'Senin'},
          {'day': 2, 'name': 'Selasa'},
          {'day': 3, 'name': 'Rabu'},
          {'day': 4, 'name': 'Kamis'},
          {'day': 5, 'name': 'Jumat'},
          {'day': 6, 'name': 'Sabtu'},
        ];

        final todayWeekday = DateTime.now().weekday;
        final initialIndex = (todayWeekday >= 1 && todayWeekday <= 6) ? todayWeekday - 1 : 0;

        return DefaultTabController(
          length: 6,
          initialIndex: initialIndex,
          child: SizedBox(
            height: MediaQuery.of(ctx).size.height * 0.82,
            child: Column(
              children: [
                // Modal Header
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                  decoration: const BoxDecoration(
                    color: Colors.white,
                    border: Border(bottom: BorderSide(color: AppColors.gray200)),
                    borderRadius: BorderRadius.vertical(top: Radius.circular(16)),
                  ),
                  child: Row(
                    children: [
                      const Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Jadwal Mengajar Perminggu',
                              style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: AppColors.gray900),
                            ),
                            Text(
                              'Senin - Sabtu',
                              style: TextStyle(fontSize: 11, color: AppColors.gray500),
                            ),
                          ],
                        ),
                      ),
                      IconButton(
                        onPressed: () => Navigator.pop(ctx),
                        icon: const Icon(Icons.close_rounded, color: AppColors.gray600, size: 20),
                        padding: EdgeInsets.zero,
                        constraints: const BoxConstraints(),
                      ),
                    ],
                  ),
                ),

                // Tab Bar
                Container(
                  color: AppColors.gray50,
                  child: TabBar(
                    isScrollable: true,
                    labelColor: AppColors.blue600,
                    unselectedLabelColor: AppColors.gray500,
                    indicatorColor: AppColors.blue600,
                    indicatorWeight: 2.5,
                    labelStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
                    tabs: days.map((d) {
                      final dayNum = d['day'] as int;
                      final dName  = d['name'] as String;
                      final grp = data.weeklySchedules.firstWhere(
                        (g) => g.day == dayNum,
                        orElse: () => WeeklyScheduleGroup(day: dayNum, dayName: dName, count: 0, schedules: const []),
                      );
                      return Tab(
                        child: Row(
                          children: [
                            Text(dName),
                            if (grp.count > 0) ...[
                              const SizedBox(width: 4),
                              Container(
                                padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1.5),
                                decoration: BoxDecoration(
                                  color: AppColors.blue50,
                                  borderRadius: BorderRadius.circular(6),
                                ),
                                child: Text(
                                  '${grp.count}',
                                  style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w700, color: AppColors.blue700),
                                ),
                              ),
                            ],
                          ],
                        ),
                      );
                    }).toList(),
                  ),
                ),

                // Tab Content
                Expanded(
                  child: TabBarView(
                    children: days.map((d) {
                      final dayNum = d['day'] as int;
                      final dName  = d['name'] as String;
                      final grp = data.weeklySchedules.firstWhere(
                        (g) => g.day == dayNum,
                        orElse: () => WeeklyScheduleGroup(day: dayNum, dayName: dName, count: 0, schedules: const []),
                      );

                      if (grp.schedules.isEmpty) {
                        return Center(
                          child: Text(
                            'Tidak ada jadwal mengajar pada hari $dName.',
                            style: const TextStyle(fontSize: 13, color: AppColors.gray500),
                          ),
                        );
                      }

                      return ListView.separated(
                        padding: const EdgeInsets.all(16),
                        itemCount: grp.schedules.length,
                        separatorBuilder: (_, __) => const SizedBox(height: 10),
                        itemBuilder: (_, idx) {
                          final sch = grp.schedules[idx];
                          return InkWell(
                            onTap: () {
                              Navigator.pop(ctx);
                              Navigator.push(
                                context,
                                MaterialPageRoute(
                                  builder: (_) => GuruTeachingSessionScreen(
                                    initialClassId: sch.classId,
                                    initialSubjectId: sch.subjectId,
                                    initialPeriod: sch.period,
                                    initialPeriods: sch.periods.isNotEmpty ? sch.periods : [sch.period],
                                  ),
                                ),
                              );
                            },
                            borderRadius: BorderRadius.circular(12),
                            child: Container(
                              padding: const EdgeInsets.all(12),
                              decoration: BoxDecoration(
                                color: AppColors.white,
                                borderRadius: BorderRadius.circular(12),
                                border: Border.all(color: AppColors.gray200),
                              ),
                              child: Row(
                                children: [
                                  Container(
                                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                                    decoration: BoxDecoration(
                                      color: AppColors.blue50,
                                      borderRadius: BorderRadius.circular(8),
                                      border: Border.all(color: AppColors.blue200),
                                    ),
                                    child: Column(
                                      children: [
                                        const Text('Jam', style: TextStyle(fontSize: 9, color: AppColors.blue700, fontWeight: FontWeight.w600)),
                                        Text(
                                          '${sch.period}',
                                          style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: AppColors.blue800),
                                        ),
                                      ],
                                    ),
                                  ),
                                  const SizedBox(width: 12),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          sch.subjectName,
                                          style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700, color: AppColors.gray900),
                                        ),
                                        const SizedBox(height: 2),
                                        Text(
                                          'Kelas ${sch.className}${sch.room != null ? ' · Ruang ${sch.room}' : ''}',
                                          style: const TextStyle(fontSize: 12, color: AppColors.gray600),
                                        ),
                                        const SizedBox(height: 2),
                                        Text(
                                          '${sch.startTime} - ${sch.endTime}',
                                          style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: AppColors.gray500),
                                        ),
                                      ],
                                    ),
                                  ),
                                  const Icon(Icons.arrow_forward_ios_rounded, size: 13, color: AppColors.gray400),
                                ],
                              ),
                            ),
                          );
                        },
                      );
                    }).toList(),
                  ),
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}

// ─── Stat Card ───────────────────────────────────────────────────────────────

class _StatCard extends StatelessWidget {
  final String       label;
  final String       value;
  final String       subtitle;
  final IconData     icon;
  final Color        iconColor;
  final Color        iconBg;
  final bool         highlight;
  final VoidCallback? onTap;

  const _StatCard({
    required this.label,
    required this.value,
    required this.subtitle,
    required this.icon,
    required this.iconColor,
    required this.iconBg,
    this.onTap,
  }) : highlight = false;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppRadius.xl),
        child: Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            color: highlight ? AppColors.orange50 : AppColors.white,
            borderRadius: BorderRadius.circular(AppRadius.xl),
            border: Border.all(
              color: highlight
                  ? AppColors.orange500.withValues(alpha: 0.4)
                  : AppColors.gray100,
            ),
            boxShadow: AppShadow.sm,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Flexible(
                    child: Text(
                      label,
                      style: const TextStyle(
                        fontSize: 11,
                        fontWeight: FontWeight.w500,
                        color: AppColors.gray500,
                      ),
                    ),
                  ),
                  Container(
                    width: 32,
                    height: 32,
                    decoration: BoxDecoration(
                      color: iconBg,
                      borderRadius: BorderRadius.circular(8),
                    ),
                    child: Icon(icon, color: iconColor, size: 16),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Text(
                value,
                style: const TextStyle(
                  fontSize: 26,
                  fontWeight: FontWeight.w800,
                  color: AppColors.gray800,
                ),
              ),
              const SizedBox(height: 2),
              Text(
                subtitle,
                style: TextStyle(fontSize: 11, color: iconColor),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

void _showPendingExtraMembersModal(BuildContext context) {
  showModalBottomSheet(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    builder: (ctx) => const _PendingExtraMembersSheet(),
  );
}

class _PendingExtraMembersSheet extends StatefulWidget {
  const _PendingExtraMembersSheet();

  @override
  State<_PendingExtraMembersSheet> createState() => _PendingExtraMembersSheetState();
}

class _PendingExtraMembersSheetState extends State<_PendingExtraMembersSheet> {
  bool _loading = true;
  String? _error;
  List<dynamic> _items = [];

  @override
  void initState() {
    super.initState();
    _fetch();
  }

  Future<void> _fetch() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.get('/guru/extracurriculars/pending-members');
      if (mounted) {
        setState(() {
          _items = res['pending_members'] ?? [];
          _loading = false;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _error = ApiClient.extractError(e);
          _loading = false;
        });
      }
    }
  }

  Future<void> _process(int id, bool approve) async {
    final endpoint = approve ? '/approve' : '/reject';
    try {
      final res = await ApiClient.post('/guru/extracurriculars/members/$id$endpoint');
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(res['message'] ?? 'Berhasil diproses.'),
            backgroundColor: approve ? AppColors.emerald600 : AppColors.rose600,
          ),
        );
        _fetch();
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(ApiClient.extractError(e)),
            backgroundColor: AppColors.rose600,
          ),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      constraints: BoxConstraints(
        maxHeight: MediaQuery.of(context).size.height * 0.8,
      ),
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      padding: EdgeInsets.fromLTRB(20, 16, 20, MediaQuery.of(context).viewInsets.bottom + 20),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Center(
            child: Container(
              width: 36, height: 4,
              decoration: BoxDecoration(color: AppColors.gray300, borderRadius: BorderRadius.circular(2)),
            ),
          ),
          const SizedBox(height: 16),
          const Row(
            children: [
              Icon(Icons.how_to_reg_rounded, color: AppColors.blue800, size: 22),
              SizedBox(width: 8),
              Text(
                'Persetujuan Anggota Ekstra',
                style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: AppColors.gray900),
              ),
            ],
          ),
          const SizedBox(height: 16),
          if (_loading)
            const Padding(
              padding: EdgeInsets.all(32),
              child: Center(child: CircularProgressIndicator()),
            )
          else if (_error != null)
            Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Text(_error!, style: const TextStyle(color: AppColors.rose600, fontSize: 13), textAlign: TextAlign.center),
              ),
            )
          else if (_items.isEmpty)
            const Padding(
              padding: EdgeInsets.all(32),
              child: Center(
                child: Text(
                  'Tidak ada pengajuan pendaftaran/keluar ekstra yang menanti.',
                  style: TextStyle(color: AppColors.gray500, fontSize: 13),
                  textAlign: TextAlign.center,
                ),
              ),
            )
          else
            Flexible(
              child: ListView.separated(
                shrinkWrap: true,
                itemCount: _items.length,
                separatorBuilder: (_, __) => const SizedBox(height: 12),
                itemBuilder: (ctx, i) {
                  final item = _items[i];
                  final isJoin = item['status'] == 'pending_join' || item['status'] == 'pending';

                  return Container(
                    padding: const EdgeInsets.all(14),
                    decoration: BoxDecoration(
                      color: AppColors.gray50,
                      borderRadius: BorderRadius.circular(16),
                      border: Border.all(color: AppColors.gray200),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Expanded(
                              child: Text(
                                item['student_name'] ?? '—',
                                style: const TextStyle(fontSize: 14, fontWeight: FontWeight.bold, color: AppColors.gray900),
                              ),
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                              decoration: BoxDecoration(
                                color: isJoin ? AppColors.amber50 : AppColors.rose50,
                                borderRadius: BorderRadius.circular(8),
                                border: Border.all(color: isJoin ? AppColors.amber200 : AppColors.rose200),
                              ),
                              child: Text(
                                item['status_label'] ?? 'Pending',
                                style: TextStyle(
                                  fontSize: 10,
                                  fontWeight: FontWeight.bold,
                                  color: isJoin ? AppColors.amber800 : AppColors.rose800,
                                ),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 4),
                        Text(
                          'Kelas: ${item['class_name']} • Ekstra: ${item['extracurricular_name']}',
                          style: const TextStyle(fontSize: 12, color: AppColors.gray600),
                        ),
                        const SizedBox(height: 12),
                        Row(
                          children: [
                            Expanded(
                              child: OutlinedButton(
                                onPressed: () => _process(item['id'], false),
                                style: OutlinedButton.styleFrom(
                                  foregroundColor: AppColors.rose600,
                                  side: const BorderSide(color: AppColors.rose300),
                                  padding: const EdgeInsets.symmetric(vertical: 8),
                                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                ),
                                child: const Text('Tolak', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                              ),
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: ElevatedButton(
                                onPressed: () => _process(item['id'], true),
                                style: ElevatedButton.styleFrom(
                                  backgroundColor: AppColors.emerald600,
                                  foregroundColor: Colors.white,
                                  padding: const EdgeInsets.symmetric(vertical: 8),
                                  elevation: 0,
                                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                ),
                                child: const Text('Setujui', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                  );
                },
              ),
            ),
        ],
      ),
    );
  }
}
