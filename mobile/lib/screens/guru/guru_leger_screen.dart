import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../services/api_client.dart';
import '../../theme/app_colors.dart';

class GuruLegerScreen extends StatefulWidget {
  const GuruLegerScreen({super.key});

  @override
  State<GuruLegerScreen> createState() => _GuruLegerScreenState();
}

class _GuruLegerScreenState extends State<GuruLegerScreen> {
  bool _loading = true;
  bool _loadingDetail = false;
  String _webUploadUrl = 'https://sims.sman1-gianyar.sch.id/guru/laporan-wali-kelas';
  List<Map<String, dynamic>> _legers = [];
  Map<String, dynamic>? _activeLeger;
  List<Map<String, dynamic>> _rankings = [];
  String? _pdfUrl;

  @override
  void initState() {
    super.initState();
    _loadList();
  }

  Future<void> _loadList() async {
    if (!mounted) return;
    setState(() => _loading = true);
    try {
      final res = await ApiClient.get('/guru/leger');
      final list = List<Map<String, dynamic>>.from(res['legers'] as List? ?? []);
      if (!mounted) return;
      setState(() {
        _webUploadUrl = (res['web_upload_url'] ?? _webUploadUrl).toString();
        _legers = list;
        _loading = false;
      });
      if (list.isNotEmpty) {
        await _loadDetail(list.first['id'] as int);
      } else {
        setState(() {
          _activeLeger = null;
          _rankings = [];
          _pdfUrl = null;
        });
      }
    } catch (_) {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _loadDetail(int legerId) async {
    if (!mounted) return;
    setState(() => _loadingDetail = true);
    try {
      final res = await ApiClient.get('/guru/leger/$legerId');
      if (!mounted) return;
      setState(() {
        _activeLeger = Map<String, dynamic>.from(res['leger'] as Map? ?? {});
        _rankings = List<Map<String, dynamic>>.from(res['rankings'] as List? ?? []);
        _pdfUrl = res['pdf_url']?.toString();
        _loadingDetail = false;
      });
    } catch (_) {
      if (mounted) setState(() => _loadingDetail = false);
    }
  }

  Future<void> _openUrl(String url) async {
    final uri = Uri.tryParse(url);
    if (uri == null) return;
    if (!await launchUrl(uri, mode: LaunchMode.externalApplication)) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Tidak dapat membuka tautan')),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final tiedRows = _rankings.where((r) => r['is_tied'] == true).toList();

    return Scaffold(
      backgroundColor: AppColors.slate100,
      appBar: AppBar(
        title: const Text(
          'Laporan Wali Kelas (Leger)',
          style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
        ),
        backgroundColor: Colors.white,
        foregroundColor: AppColors.slate900,
        elevation: 0,
      ),
      body: RefreshIndicator(
        onRefresh: _loadList,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 32),
          children: [
            // Banner Upload Leger Excel e-Rapor
            Container(
              decoration: BoxDecoration(
                gradient: const LinearGradient(
                  colors: [Color(0xFF0F2460), Color(0xFF1D4ED8)],
                  begin: Alignment.topLeft,
                  end: Alignment.bottomRight,
                ),
                borderRadius: BorderRadius.circular(16),
              ),
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Row(
                    children: [
                      Icon(Icons.leaderboard_rounded, color: Color(0xFFFDE047), size: 22),
                      SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          'Upload Leger e-Rapor & Ranking Otomatis',
                          style: TextStyle(color: Colors.white, fontSize: 14.5, fontWeight: FontWeight.bold),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                  const Text(
                    'Unggah file Excel leger (.xlsx/.xls) dari e-Rapor untuk menghitung total nilai seluruh mapel, merangking otomatis, memberi rekomendasi nilai sama, dan unduh PDF resmi ber-Kop Sekolah & TTD Wali Kelas.',
                    style: TextStyle(color: Color(0xFFDBEAFE), fontSize: 11.5, height: 1.35),
                  ),
                  const SizedBox(height: 12),
                  SizedBox(
                    width: double.infinity,
                    child: ElevatedButton.icon(
                      onPressed: () => _openUrl(_webUploadUrl),
                      icon: const Icon(Icons.upload_file_rounded, size: 18),
                      label: const Text(
                        'Upload Leger Excel di Portal SIMAK',
                        style: TextStyle(fontWeight: FontWeight.bold, fontSize: 12.5),
                      ),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: const Color(0xFFFACC15),
                        foregroundColor: const Color(0xFF0F172A),
                        padding: const EdgeInsets.symmetric(vertical: 11),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                      ),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),

            if (_loading)
              const Center(child: Padding(padding: EdgeInsets.all(24), child: CircularProgressIndicator()))
            else if (_legers.isEmpty)
              Container(
                padding: const EdgeInsets.all(24),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(color: AppColors.gray200),
                ),
                child: const Column(
                  children: [
                    Icon(Icons.table_chart_outlined, size: 42, color: AppColors.gray300),
                    SizedBox(height: 8),
                    Text(
                      'Belum ada leger nilai yang diupload',
                      style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.bold, color: AppColors.gray700),
                    ),
                    SizedBox(height: 4),
                    Text(
                      'Tap tombol di atas untuk mengunggah file Excel leger e-Rapor kelas perwalian Anda.',
                      textAlign: TextAlign.center,
                      style: TextStyle(fontSize: 12, color: AppColors.gray500),
                    ),
                  ],
                ),
              )
            else ...[
              // Pilihan Arsip Leger
              SizedBox(
                height: 38,
                child: ListView.separated(
                  scrollDirection: Axis.horizontal,
                  itemCount: _legers.length,
                  separatorBuilder: (_, __) => const SizedBox(width: 8),
                  itemBuilder: (_, i) {
                    final item = _legers[i];
                    final selected = _activeLeger?['id'] == item['id'];
                    return ChoiceChip(
                      selected: selected,
                      label: Text(
                        '${item['class_name']} ${item['semester'] != null ? '(${item['semester']})' : ''}',
                        style: TextStyle(
                          fontSize: 12,
                          fontWeight: FontWeight.bold,
                          color: selected ? Colors.white : AppColors.gray700,
                        ),
                      ),
                      selectedColor: AppColors.blue600,
                      onSelected: (_) => _loadDetail(item['id'] as int),
                    );
                  },
                ),
              ),
              const SizedBox(height: 12),

              if (_loadingDetail)
                const Center(child: Padding(padding: EdgeInsets.all(24), child: CircularProgressIndicator()))
              else if (_activeLeger != null) ...[
                // Tombol Download PDF Resmi
                if (_pdfUrl != null && _pdfUrl!.isNotEmpty) ...[
                  SizedBox(
                    width: double.infinity,
                    child: FilledButton.icon(
                      onPressed: () => _openUrl(_pdfUrl!),
                      icon: const Icon(Icons.picture_as_pdf_rounded, size: 18),
                      label: Text(
                        'Download PDF Ranking Kelas ${_activeLeger!['class_name']} (Kop & TTD)',
                        style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12.5),
                      ),
                      style: FilledButton.styleFrom(
                        backgroundColor: AppColors.emerald600,
                        padding: const EdgeInsets.symmetric(vertical: 12),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                    ),
                  ),
                  const SizedBox(height: 12),
                ],

                // Rekomendasi Nilai Sama
                if (tiedRows.isNotEmpty) ...[
                  Container(
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: AppColors.amber50,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: AppColors.amber500),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Rekomendasi Perangkingan Nilai Sama (${_activeLeger!['tied_groups_count']} kelompok)',
                          style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold, color: AppColors.amber700),
                        ),
                        const SizedBox(height: 6),
                        for (final tr in tiedRows)
                          Padding(
                            padding: const EdgeInsets.only(bottom: 4),
                            child: Text(
                              '• Rank #${tr['rank']} ${tr['name']}: ${tr['tie_recommendation'] ?? ''}',
                              style: const TextStyle(fontSize: 11.5, color: Color(0xFF78350F), height: 1.35),
                            ),
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 12),
                ],

                // Daftar Peringkat Siswa
                for (final row in _rankings)
                  Builder(builder: (_) {
                    final rank = (row['rank'] as num?)?.toInt() ?? 0;
                    final isTop3 = rank <= 3;
                    final isTied = row['is_tied'] == true;
                    return Container(
                      margin: const EdgeInsets.only(bottom: 8),
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: isTop3 ? const Color(0xFFFFFBEB) : Colors.white,
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(color: isTop3 ? AppColors.amber500 : AppColors.gray200),
                      ),
                      child: Row(
                        children: [
                          Container(
                            width: 36,
                            height: 36,
                            alignment: Alignment.center,
                            decoration: BoxDecoration(
                              color: isTop3 ? AppColors.amber500 : AppColors.blue50,
                              borderRadius: BorderRadius.circular(10),
                            ),
                            child: Text(
                              '#$rank',
                              style: TextStyle(
                                fontSize: 12.5,
                                fontWeight: FontWeight.w900,
                                color: isTop3 ? Colors.white : AppColors.blue700,
                              ),
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  (row['name'] ?? '').toString(),
                                  style: const TextStyle(fontSize: 13, fontWeight: FontWeight.bold, color: AppColors.slate900),
                                ),
                                Text(
                                  'Rata-rata: ${row['average']} · S/I/A: ${row['sakit']}/${row['izin']}/${row['alpa']} · Ekstra SB:${row['extra_sb']}',
                                  style: const TextStyle(fontSize: 11, color: AppColors.gray500),
                                ),
                                if (isTied && (row['tie_recommendation']?.toString().isNotEmpty ?? false))
                                  Padding(
                                    padding: const EdgeInsets.only(top: 3),
                                    child: Text(
                                      'Nilai Sama · ${row['tie_recommendation']}',
                                      style: const TextStyle(fontSize: 10.5, fontWeight: FontWeight.w600, color: AppColors.amber700),
                                    ),
                                  ),
                              ],
                            ),
                          ),
                          const SizedBox(width: 8),
                          Column(
                            crossAxisAlignment: CrossAxisAlignment.end,
                            children: [
                              Text(
                                '${row['total_score']}',
                                style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w900, color: AppColors.blue700),
                              ),
                              Text(
                                '${row['subject_count']} mapel',
                                style: const TextStyle(fontSize: 10, color: AppColors.gray400),
                              ),
                            ],
                          ),
                        ],
                      ),
                    );
                  }),
              ],
            ],
          ],
        ),
      ),
    );
  }
}
