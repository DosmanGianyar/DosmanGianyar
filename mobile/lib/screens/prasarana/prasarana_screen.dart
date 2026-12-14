import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import '../../services/api_client.dart';
import '../../theme/app_colors.dart';
import 'asset_loan_qr_scanner_page.dart';
import 'library_screen.dart';
import 'library_visit_screen.dart';
import 'library_catalog_screen.dart';

class PrasaranaScreen extends StatefulWidget {
  const PrasaranaScreen({super.key});

  @override
  State<PrasaranaScreen> createState() => _PrasaranaScreenState();
}

class _PrasaranaScreenState extends State<PrasaranaScreen> {
  bool _loading = true;
  int _activeLoansCount = 0;
  int _returnedLoansCount = 0;
  int _damagePendingCount = 0;
  int _damageTotalCount = 0;

  List<Map<String, dynamic>> _loans = [];
  List<Map<String, dynamic>> _damageReports = [];

  @override
  void initState() {
    super.initState();
    _loadData();
  }

  Future<void> _loadData() async {
    if (!mounted) return;
    setState(() => _loading = true);
    try {
      final summary = await ApiClient.get('/siswa/sarpras/summary');
      final loans   = await ApiClient.get('/siswa/sarpras/loans');
      final damage  = await ApiClient.get('/siswa/sarpras/damage-reports');

      if (!mounted) return;
      setState(() {
        _activeLoansCount   = summary['active_loans'] ?? 0;
        _returnedLoansCount = summary['returned_loans'] ?? 0;
        _damagePendingCount = summary['damage_pending'] ?? 0;
        _damageTotalCount   = summary['damage_total'] ?? 0;

        _loans         = List<Map<String, dynamic>>.from(loans as List? ?? []);
        _damageReports = List<Map<String, dynamic>>.from(damage as List? ?? []);
        _loading       = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _loading = false);
    }
  }

  void _openCatalogAndBorrowModal() async {
    final scanned = await Navigator.push<String>(
      context,
      MaterialPageRoute(builder: (_) => const AssetLoanQrScannerPage()),
    );
    if (scanned == null || !mounted) return;

    final qrCode = scanned == '__SKIP__' ? null : scanned;
    final result = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => _BorrowAssetModal(scannedQrCode: qrCode),
    );

    if (result == true) {
      _loadData();
    }
  }

  void _openReturnModal(Map<String, dynamic> loan) async {
    final result = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => _ReturnAssetModal(loan: loan),
    );

    if (result == true) {
      _loadData();
    }
  }

  void _openDamageReportModal() async {
    final result = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => const _DamageReportModal(),
    );

    if (result == true) {
      _loadData();
    }
  }

  @override
  Widget build(BuildContext context) {
    final now = DateTime.now();
    const months = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const days = ['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
    final dateStr = '${days[now.weekday]}, ${now.day} ${months[now.month]} ${now.year}';

    return RefreshIndicator(
      onRefresh: _loadData,
      child: SingleChildScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            // ─── Header ──────────────────────────────────────────────────
            Container(
              decoration: const BoxDecoration(
                gradient: AppColors.prasaranaGradient,
                borderRadius: AppRadius.card,
              ),
              padding: const EdgeInsets.all(16),
              child: Row(children: [
                Container(
                  width: 48, height: 48,
                  decoration: BoxDecoration(
                    color: Colors.white.withValues(alpha: 0.20),
                    borderRadius: BorderRadius.circular(16),
                  ),
                  child: const Icon(Icons.business_rounded, color: Colors.white, size: 24),
                ),
                const SizedBox(width: 12),
                Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(dateStr, style: const TextStyle(color: Color(0xFFDDD6FE), fontSize: 11)),
                  const Text('Sarana & Prasarana',
                    style: TextStyle(color: Colors.white, fontSize: 16, fontWeight: FontWeight.bold, height: 1.3)),
                  const Text('SMA Negeri 1 Gianyar',
                    style: TextStyle(color: Color(0xFFDDD6FE), fontSize: 11)),
                ])),
              ]),
            ),
            const SizedBox(height: 12),
            // ─── CARD UTAMA E-KATALOG BUKU PERPUSTAKAAN ───────────────────
            GestureDetector(
              onTap: () {
                Navigator.push(
                  context,
                  MaterialPageRoute(builder: (_) => const LibraryCatalogScreen()),
                );
              },
              child: Container(
                decoration: BoxDecoration(
                  gradient: const LinearGradient(
                    colors: [Color(0xFF1E1B4B), Color(0xFF312E81), Color(0xFF4338CA)],
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                  ),
                  borderRadius: AppRadius.card,
                  boxShadow: [
                    BoxShadow(
                      color: const Color(0xFF312E81).withValues(alpha: 0.35),
                      blurRadius: 10,
                      offset: const Offset(0, 4),
                    ),
                  ],
                ),
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Row(
                          children: [
                            Container(
                              padding: const EdgeInsets.all(8),
                              decoration: BoxDecoration(
                                color: Colors.white.withValues(alpha: 0.15),
                                borderRadius: BorderRadius.circular(12),
                              ),
                              child: const Icon(Icons.menu_book_rounded, color: Color(0xFFFDE047), size: 24),
                            ),
                            const SizedBox(width: 12),
                            const Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text('E-KATALOG BUKU DIGITAL', style: TextStyle(color: Color(0xFFFEF08A), fontSize: 10, fontWeight: FontWeight.bold, letterSpacing: 0.5)),
                                Text('Perpustakaan SMA 1 Gianyar', style: TextStyle(color: Colors.white, fontSize: 15, fontWeight: FontWeight.bold)),
                              ],
                            ),
                          ],
                        ),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                          decoration: BoxDecoration(
                            color: const Color(0xFFFACC15),
                            borderRadius: BorderRadius.circular(20),
                          ),
                          child: const Text('Buka →', style: TextStyle(color: Color(0xFF0F172A), fontSize: 11, fontWeight: FontWeight.w900)),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    const Text(
                      'Jelajahi koleksi buku pelajaran, novel fiksi, sains, sejarah, dan cek ketersediaan stok rak.',
                      style: TextStyle(color: Color(0xFFE2E8F0), fontSize: 11, height: 1.3),
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 12),

            // ─── Stats 4-grid ─────────────────────────────────────────────
            Row(children: [
              Expanded(child: _StatCard(value: '$_activeLoansCount',   label: 'Pinjaman Aktif',    color: AppColors.violet600)),
              const SizedBox(width: 10),
              Expanded(child: _StatCard(value: '$_returnedLoansCount', label: 'Sudah Dikembalikan', color: AppColors.gray600)),
            ]),
            const SizedBox(height: 10),
            Row(children: [
              Expanded(child: _StatCard(value: '$_damagePendingCount', label: 'Laporan Diproses',  color: AppColors.orange600)),
              const SizedBox(width: 10),
              Expanded(child: _StatCard(value: '$_damageTotalCount',   label: 'Total Laporan',     color: AppColors.blue600)),
            ]),
            const SizedBox(height: 14),

            // ─── Tombol Aksi ──────────────────────────────────────────────
            Row(children: [
              Expanded(
                child: GestureDetector(
                  onTap: _openCatalogAndBorrowModal,
                  child: Container(
                    decoration: const BoxDecoration(
                      gradient: AppColors.prasaranaGradient,
                      borderRadius: AppRadius.card,
                    ),
                    padding: const EdgeInsets.all(14),
                    child: Row(children: [
                        Container(
                          width: 38, height: 38,
                          decoration: BoxDecoration(color: Colors.white.withValues(alpha: 0.20), borderRadius: BorderRadius.circular(12)),
                          child: const Icon(Icons.qr_code_scanner_rounded, color: Colors.white, size: 20),
                        ),
                        const SizedBox(width: 10),
                        const Expanded(
                          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            Text('Pinjam Barang', style: TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.bold)),
                            Text('Scan QR & foto kamera', style: TextStyle(color: Color(0xFFDDD6FE), fontSize: 9.5)),
                          ]),
                        ),
                    ]),
                  ),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: GestureDetector(
                  onTap: _openDamageReportModal,
                  child: Container(
                    decoration: BoxDecoration(
                      color: AppColors.orange50,
                      borderRadius: AppRadius.card,
                      border: Border.all(color: AppColors.orange200),
                    ),
                    padding: const EdgeInsets.all(14),
                    child: Row(children: [
                      Container(
                        width: 38, height: 38,
                        decoration: BoxDecoration(color: AppColors.orange100, borderRadius: BorderRadius.circular(12)),
                        child: const Icon(Icons.report_problem_rounded, color: AppColors.orange600, size: 20),
                      ),
                      const SizedBox(width: 10),
                      const Expanded(
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Text('Lapor Kerusakan', style: TextStyle(color: AppColors.orange900, fontSize: 12, fontWeight: FontWeight.bold)),
                          Text('Fasilitas / Kelas', style: TextStyle(color: AppColors.orange700, fontSize: 9.5)),
                        ]),
                      ),
                    ]),
                  ),
                ),
              ),
            ]),
            const SizedBox(height: 10),

            // Tombol Perpustakaan & Kunjungan Baca
            Container(
              decoration: BoxDecoration(
                gradient: const LinearGradient(
                  colors: [Color(0xFF1D4ED8), Color(0xFF4338CA)],
                  begin: Alignment.centerLeft,
                  end: Alignment.centerRight,
                ),
                borderRadius: AppRadius.card,
                boxShadow: [
                  BoxShadow(
                    color: const Color(0xFF1D4ED8).withValues(alpha: 0.25),
                    blurRadius: 8,
                    offset: const Offset(0, 3),
                  ),
                ],
              ),
              padding: const EdgeInsets.all(14),
              child: Column(
                children: [
                  Row(
                    children: [
                      Container(
                        width: 36,
                        height: 36,
                        decoration: BoxDecoration(
                          color: Colors.white.withValues(alpha: 0.20),
                          borderRadius: BorderRadius.circular(10),
                        ),
                        child: const Icon(Icons.menu_book_rounded, color: Color(0xFFFDE047), size: 20),
                      ),
                      const SizedBox(width: 10),
                      const Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('PERPUSTAKAAN & BUKU', style: TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.bold)),
                            Text('Presensi baca di tempat & peminjaman buku', style: TextStyle(color: Color(0xFFDBEAFE), fontSize: 10)),
                          ],
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: SizedBox(
                          height: 38,
                          child: ElevatedButton.icon(
                            onPressed: () {
                              Navigator.push(
                                context,
                                MaterialPageRoute(builder: (_) => const LibraryCatalogScreen()),
                              );
                            },
                            icon: const Icon(Icons.grid_view_rounded, size: 15),
                            label: const Text('E-Katalog', style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.bold)),
                            style: ElevatedButton.styleFrom(
                              backgroundColor: AppColors.yellow600,
                              foregroundColor: AppColors.slate900,
                              elevation: 1,
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                          ),
                        ),
                      ),
                      const SizedBox(width: 6),
                      Expanded(
                        child: SizedBox(
                          height: 38,
                          child: ElevatedButton.icon(
                            onPressed: () {
                              Navigator.push(
                                context,
                                MaterialPageRoute(builder: (_) => const LibraryVisitScreen()),
                              );
                            },
                            icon: const Icon(Icons.qr_code_scanner_rounded, size: 15),
                            label: const Text('Kunjungan', style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.bold)),
                            style: ElevatedButton.styleFrom(
                              backgroundColor: const Color(0xFF2563EB),
                              foregroundColor: Colors.white,
                              elevation: 1,
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                          ),
                        ),
                      ),
                      const SizedBox(width: 6),
                      Expanded(
                        child: SizedBox(
                          height: 38,
                          child: OutlinedButton.icon(
                            onPressed: () {
                              Navigator.push(
                                context,
                                MaterialPageRoute(builder: (_) => const LibraryScreen()),
                              );
                            },
                            icon: const Icon(Icons.auto_stories_rounded, size: 15),
                            label: const Text('Pinjam', style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.bold)),
                            style: OutlinedButton.styleFrom(
                              foregroundColor: Colors.white,
                              side: const BorderSide(color: Colors.white38),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 18),

            // ─── List Pinjaman Saya ─────────────────────────────────────────
            const _SectionHeader(title: 'Riwayat Pinjaman Saya'),
            const SizedBox(height: 8),
            if (_loading) ...[
              const Center(child: Padding(padding: EdgeInsets.all(24), child: CircularProgressIndicator())),
            ] else if (_loans.isEmpty) ...[
              _EmptyCard(
                icon: Icons.swap_horiz_rounded,
                iconColor: AppColors.violet500,
                message: 'Belum ada pinjaman barang',
                action: 'Pinjam Aset Sekolah',
                actionColor: AppColors.violet600,
                onAction: _openCatalogAndBorrowModal,
              ),
            ] else ...[
              for (final loan in _loans)
                Builder(builder: (context) {
                  final String status = loan['status'] ?? 'pending';
                  final Color badgeBg = matchStatusBg(status);
                  final Color badgeFg = matchStatusFg(status);
                  final bool canReturn = status == 'pending' || status == 'approved' || status == 'active';
                  final bool hasBorrowPhoto = (loan['borrow_photo_url']?.toString().isNotEmpty ?? false);
                  final bool hasReturnPhoto = (loan['return_photo_url']?.toString().isNotEmpty ?? false);

                  return Container(
                    margin: const EdgeInsets.only(bottom: 10),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: AppColors.gray200),
                      boxShadow: AppShadow.sm,
                    ),
                    padding: const EdgeInsets.all(12),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Row(
                          children: [
                            Container(
                              width: 36, height: 36,
                              decoration: BoxDecoration(color: AppColors.violet50, borderRadius: BorderRadius.circular(10)),
                              child: const Icon(Icons.inventory_2_outlined, color: AppColors.violet600, size: 18),
                            ),
                            const SizedBox(width: 12),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(loan['asset_name'] ?? '—', style: const TextStyle(fontSize: 13, fontWeight: FontWeight.bold, color: AppColors.gray900)),
                                  Text('Tgl Pinjam: ${loan['loan_date']}  ·  Kembali: ${loan['return_date']}', style: const TextStyle(fontSize: 11, color: AppColors.gray500)),
                                  if (hasBorrowPhoto || hasReturnPhoto)
                                    Padding(
                                      padding: const EdgeInsets.only(top: 4),
                                      child: Wrap(
                                        spacing: 6,
                                        children: [
                                          if (hasBorrowPhoto)
                                            const Text('📷 Foto Pinjam', style: TextStyle(fontSize: 10, color: AppColors.violet600, fontWeight: FontWeight.w600)),
                                          if (hasReturnPhoto)
                                            const Text('📷 Foto Kembali', style: TextStyle(fontSize: 10, color: AppColors.emerald600, fontWeight: FontWeight.w600)),
                                        ],
                                      ),
                                    ),
                                ],
                              ),
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                              decoration: BoxDecoration(color: badgeBg, borderRadius: BorderRadius.circular(12)),
                              child: Text(loan['status_label'] ?? status, style: TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: badgeFg)),
                            ),
                          ],
                        ),
                        if (canReturn) ...[
                          const SizedBox(height: 10),
                          SizedBox(
                            height: 36,
                            child: OutlinedButton.icon(
                              onPressed: () => _openReturnModal(loan),
                              icon: const Icon(Icons.camera_alt_rounded, size: 15),
                              label: const Text(
                                'Kembalikan Barang (Foto Kamera)',
                                style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.bold),
                              ),
                              style: OutlinedButton.styleFrom(
                                foregroundColor: AppColors.emerald700,
                                side: const BorderSide(color: AppColors.emerald600),
                                backgroundColor: AppColors.emerald50,
                                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                              ),
                            ),
                          ),
                        ],
                      ],
                    ),
                  );
                }),
            ],

            const SizedBox(height: 18),

            // ─── List Laporan Kerusakan ────────────────────────────────────
            const _SectionHeader(title: 'Laporan Kerusakan Saya'),
            const SizedBox(height: 8),
            if (_loading) ...[
              const Center(child: Padding(padding: EdgeInsets.all(24), child: CircularProgressIndicator())),
            ] else if (_damageReports.isEmpty) ...[
              _EmptyCard(
                icon: Icons.warning_amber_rounded,
                iconColor: AppColors.orange500,
                message: 'Belum ada laporan kerusakan',
                action: 'Buat Laporan Kerusakan',
                actionColor: AppColors.orange600,
                onAction: _openDamageReportModal,
              ),
            ] else ...[
              for (final rep in _damageReports)
                Builder(builder: (context) {
                  final String status = rep['status'] ?? 'pending';
                  return Container(
                    margin: const EdgeInsets.only(bottom: 8),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: AppColors.gray200),
                      boxShadow: AppShadow.sm,
                    ),
                    padding: const EdgeInsets.all(12),
                    child: Row(
                      children: [
                        Container(
                          width: 36, height: 36,
                          decoration: BoxDecoration(color: AppColors.orange50, borderRadius: BorderRadius.circular(10)),
                          child: const Icon(Icons.report_problem_outlined, color: AppColors.orange600, size: 18),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(rep['title'] ?? '—', style: const TextStyle(fontSize: 13, fontWeight: FontWeight.bold, color: AppColors.gray900)),
                              Text('Lokasi: ${rep['location']}  ·  ${rep['date']}', style: const TextStyle(fontSize: 11, color: AppColors.gray500)),
                            ],
                          ),
                        ),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                          decoration: BoxDecoration(
                            color: status == 'resolved' ? AppColors.emerald50 : AppColors.orange50,
                            borderRadius: BorderRadius.circular(12),
                          ),
                          child: Text(
                            rep['status_label'] ?? status,
                            style: TextStyle(fontSize: 10, fontWeight: FontWeight.bold, color: status == 'resolved' ? AppColors.emerald700 : AppColors.orange700),
                          ),
                        ),
                      ],
                    ),
                  );
                }),
            ],
          ],
        ),
      ),
    );
  }

  Color matchStatusBg(String s) {
    switch (s) {
      case 'approved': case 'active': return AppColors.blue50;
      case 'returned': return AppColors.emerald50;
      case 'rejected': return AppColors.red50;
      default: return AppColors.amber50;
    }
  }

  Color matchStatusFg(String s) {
    switch (s) {
      case 'approved': case 'active': return AppColors.blue700;
      case 'returned': return AppColors.emerald700;
      case 'rejected': return AppColors.red700;
      default: return AppColors.amber700;
    }
  }
}

// ─── Modal Pinjam Barang ──────────────────────────────────────────────────────
class _BorrowAssetModal extends StatefulWidget {
  final String? scannedQrCode;
  const _BorrowAssetModal({this.scannedQrCode});

  @override
  State<_BorrowAssetModal> createState() => _BorrowAssetModalState();
}

class _BorrowAssetModalState extends State<_BorrowAssetModal> {
  bool _loading = true;
  bool _submitting = false;
  bool _manualMode = true;
  List<Map<String, dynamic>> _assets = [];
  int? _selectedAssetId;
  File? _borrowPhotoFile;
  DateTime _loanDate   = DateTime.now();
  DateTime _returnDate = DateTime.now().add(const Duration(days: 1));
  final _manualItemCtrl = TextEditingController();
  final _notesCtrl = TextEditingController();
  final _picker = ImagePicker();

  @override
  void initState() {
    super.initState();
    _fetchCatalog();
  }

  @override
  void dispose() {
    _manualItemCtrl.dispose();
    _notesCtrl.dispose();
    super.dispose();
  }

  Future<void> _fetchCatalog() async {
    try {
      final res = await ApiClient.get('/siswa/sarpras/catalog');
      final list = List<Map<String, dynamic>>.from(res['assets'] as List? ?? []);
      int? matchedAssetId;
      final scanned = widget.scannedQrCode?.trim().toLowerCase();
      if (scanned != null && scanned.isNotEmpty) {
        for (final a in list) {
          final qr = (a['qr_code'] ?? '').toString().trim().toLowerCase();
          final code = (a['code'] ?? '').toString().trim().toLowerCase();
          if ((qr.isNotEmpty && qr == scanned) || (code.isNotEmpty && code == scanned)) {
            matchedAssetId = a['id'] as int?;
            break;
          }
        }
      }
      if (!mounted) return;
      setState(() {
        _assets = list;
        _loading = false;
        if (matchedAssetId != null) {
          _selectedAssetId = matchedAssetId;
          _manualMode = false;
        } else {
          // Default ke Ketik Manual agar siswa bisa langsung ketik nama barang sendiri
          _manualMode = true;
        }
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _manualMode = true;
      });
    }
  }

  Future<void> _captureBorrowPhoto() async {
    final picked = await _picker.pickImage(
      source: ImageSource.camera,
      imageQuality: 75,
      maxWidth: 1280,
    );
    if (picked != null && mounted) {
      setState(() => _borrowPhotoFile = File(picked.path));
    }
  }

  Future<void> _pickDate({required bool isStart}) async {
    final initial = isStart ? _loanDate : _returnDate;
    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: DateTime.now().subtract(const Duration(days: 1)),
      lastDate: DateTime.now().add(const Duration(days: 90)),
    );
    if (picked == null) return;
    setState(() {
      if (isStart) {
        _loanDate = picked;
        if (_returnDate.isBefore(_loanDate)) {
          _returnDate = _loanDate;
        }
      } else {
        _returnDate = picked;
      }
    });
  }

  Future<void> _submit() async {
    if (_manualMode) {
      if (_manualItemCtrl.text.trim().isEmpty) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Ketik nama barang yang akan dipinjam terlebih dahulu')),
        );
        return;
      }
    } else if (_selectedAssetId == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Pilih barang terlebih dahulu atau gunakan mode Ketik Manual')),
      );
      return;
    }

    if (_borrowPhotoFile == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Ambil foto barang langsung dari kamera HP terlebih dahulu'),
          backgroundColor: AppColors.orange600,
        ),
      );
      return;
    }

    setState(() => _submitting = true);
    try {
      final formMap = <String, dynamic>{
        'loan_date': _loanDate.toIso8601String().substring(0, 10),
        'return_date': _returnDate.toIso8601String().substring(0, 10),
        'notes': _notesCtrl.text.trim(),
        if (widget.scannedQrCode != null && widget.scannedQrCode!.trim().isNotEmpty)
          'qr_code': widget.scannedQrCode!.trim(),
        'photo': await MultipartFile.fromFile(
          _borrowPhotoFile!.path,
          filename: 'pinjam_${DateTime.now().millisecondsSinceEpoch}.jpg',
        ),
      };
      if (_manualMode) {
        formMap['custom_item_name'] = _manualItemCtrl.text.trim();
      } else {
        formMap['asset_id'] = _selectedAssetId;
      }

      await ApiClient.postForm('/siswa/sarpras/loans', FormData.fromMap(formMap));
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Pengajuan peminjaman beserta foto berhasil dikirim!'), backgroundColor: AppColors.emerald600),
        );
        Navigator.pop(context, true);
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Gagal: ${ApiClient.extractError(e)}'), backgroundColor: AppColors.red600),
        );
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final loanDateStr   = _loanDate.toIso8601String().substring(0, 10);
    final returnDateStr = _returnDate.toIso8601String().substring(0, 10);

    return Container(
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      padding: EdgeInsets.fromLTRB(20, 20, 20, MediaQuery.of(context).viewInsets.bottom + 20),
      child: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Row(
              children: [
                const Text('Form Pinjam Barang Sekolah', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                const Spacer(),
                IconButton(icon: const Icon(Icons.close), onPressed: () => Navigator.pop(context)),
              ],
            ),
            const SizedBox(height: 10),
            if (_loading)
              const Center(child: Padding(padding: EdgeInsets.all(24), child: CircularProgressIndicator()))
            else ...[
              if (widget.scannedQrCode != null && widget.scannedQrCode!.trim().isNotEmpty) ...[
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                  decoration: BoxDecoration(
                    color: AppColors.emerald50,
                    borderRadius: BorderRadius.circular(10),
                    border: Border.all(color: AppColors.emerald200),
                  ),
                  child: Row(
                    children: [
                      const Icon(Icons.qr_code_2_rounded, size: 18, color: AppColors.emerald700),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          'QR Terbaca: ${widget.scannedQrCode}',
                          style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: AppColors.emerald700),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 10),
              ],
              // Mode selector: Ketik Manual vs Pilih dari Daftar
              Row(
                children: [
                  Expanded(
                    child: InkWell(
                      onTap: () => setState(() => _manualMode = true),
                      borderRadius: BorderRadius.circular(10),
                      child: Container(
                        padding: const EdgeInsets.symmetric(vertical: 10),
                        decoration: BoxDecoration(
                          color: _manualMode ? AppColors.violet600 : AppColors.gray100,
                          borderRadius: BorderRadius.circular(10),
                        ),
                        alignment: Alignment.center,
                        child: Text(
                          'Ketik Sendiri',
                          style: TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.bold,
                            color: _manualMode ? Colors.white : AppColors.gray700,
                          ),
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: InkWell(
                      onTap: () => setState(() => _manualMode = false),
                      borderRadius: BorderRadius.circular(10),
                      child: Container(
                        padding: const EdgeInsets.symmetric(vertical: 10),
                        decoration: BoxDecoration(
                          color: !_manualMode ? AppColors.violet600 : AppColors.gray100,
                          borderRadius: BorderRadius.circular(10),
                        ),
                        alignment: Alignment.center,
                        child: Text(
                          'Pilih dari Daftar',
                          style: TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.bold,
                            color: !_manualMode ? Colors.white : AppColors.gray700,
                          ),
                        ),
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),

              if (_manualMode) ...[
                const Text('Nama Barang yang Dipinjam', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.gray700)),
                const SizedBox(height: 6),
                TextField(
                  controller: _manualItemCtrl,
                  textCapitalization: TextCapitalization.words,
                  decoration: InputDecoration(
                    hintText: 'Contoh: Kabel HDMI 10m / Speaker Portable',
                    helperText: 'Gunakan jika barang belum terdata di daftar sarana.',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                  ),
                ),
              ] else ...[
                const Text('Pilih Barang', style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.gray700)),
                const SizedBox(height: 6),
                DropdownButtonFormField<int>(
                  value: _selectedAssetId,
                  isExpanded: true,
                  decoration: InputDecoration(
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                  ),
                  hint: const Text('— Pilih Barang / Aset —'),
                  items: _assets.map((a) {
                    return DropdownMenuItem<int>(
                      value: a['id'] as int,
                      child: Text(
                        '${a['name']} (${a['room_name']})',
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(fontSize: 12),
                      ),
                    );
                  }).toList(),
                  onChanged: (val) => setState(() => _selectedAssetId = val),
                ),
              ],
              const SizedBox(height: 12),

              Row(
                children: [
                  Expanded(
                    child: InkWell(
                      onTap: () => _pickDate(isStart: true),
                      borderRadius: BorderRadius.circular(10),
                      child: InputDecorator(
                        decoration: InputDecoration(
                          labelText: 'Tgl Pinjam',
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                          contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                        ),
                        child: Text(loanDateStr, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: InkWell(
                      onTap: () => _pickDate(isStart: false),
                      borderRadius: BorderRadius.circular(10),
                      child: InputDecorator(
                        decoration: InputDecoration(
                          labelText: 'Rencana Kembali',
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                          contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                        ),
                        child: Text(returnDateStr, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),

              TextField(
                controller: _notesCtrl,
                decoration: InputDecoration(
                  labelText: 'Keperluan / Catatan Pinjam',
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                ),
              ),
              const SizedBox(height: 12),

              // Foto Barang Langsung dari Kamera HP (Wajib)
              const Text(
                'Foto Barang yang Dipinjam (Kamera Langsung) *',
                style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.gray700),
              ),
              const SizedBox(height: 6),
              if (_borrowPhotoFile != null)
                Stack(
                  children: [
                    ClipRRect(
                      borderRadius: BorderRadius.circular(12),
                      child: Image.file(
                        _borrowPhotoFile!,
                        height: 160,
                        width: double.infinity,
                        fit: BoxFit.cover,
                      ),
                    ),
                    Positioned(
                      right: 8,
                      bottom: 8,
                      child: ElevatedButton.icon(
                        onPressed: _captureBorrowPhoto,
                        icon: const Icon(Icons.camera_alt_rounded, size: 15),
                        label: const Text('Foto Ulang', style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.bold)),
                        style: ElevatedButton.styleFrom(
                          backgroundColor: Colors.black.withValues(alpha: 0.72),
                          foregroundColor: Colors.white,
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                        ),
                      ),
                    ),
                  ],
                )
              else
                InkWell(
                  onTap: _captureBorrowPhoto,
                  borderRadius: BorderRadius.circular(12),
                  child: Container(
                    width: double.infinity,
                    padding: const EdgeInsets.symmetric(vertical: 18, horizontal: 12),
                    decoration: BoxDecoration(
                      color: AppColors.violet50,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: AppColors.violet600.withValues(alpha: 0.4)),
                    ),
                    child: const Column(
                      children: [
                        Icon(Icons.camera_alt_rounded, color: AppColors.violet600, size: 28),
                        SizedBox(height: 6),
                        Text(
                          'Ambil Foto Barang dari Kamera HP',
                          style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold, color: AppColors.violet600),
                        ),
                        SizedBox(height: 2),
                        Text(
                          'Foto langsung kondisi barang saat diambil',
                          style: TextStyle(fontSize: 10.5, color: AppColors.gray500),
                        ),
                      ],
                    ),
                  ),
                ),
              const SizedBox(height: 16),
              SizedBox(
                width: double.infinity,
                child: ElevatedButton(
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppColors.violet600,
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 12),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                  ),
                  onPressed: _submitting ? null : _submit,
                  child: _submitting ? const CircularProgressIndicator(color: Colors.white) : const Text('KIRIM PENGAJUAN PINJAMAN'),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

// ─── Modal Kembalikan Barang (Wajib Foto Kamera Langsung) ───────────────────
class _ReturnAssetModal extends StatefulWidget {
  final Map<String, dynamic> loan;
  const _ReturnAssetModal({required this.loan});

  @override
  State<_ReturnAssetModal> createState() => _ReturnAssetModalState();
}

class _ReturnAssetModalState extends State<_ReturnAssetModal> {
  final _picker = ImagePicker();
  final _notesCtrl = TextEditingController();
  File? _returnPhotoFile;
  bool _submitting = false;

  @override
  void dispose() {
    _notesCtrl.dispose();
    super.dispose();
  }

  Future<void> _captureReturnPhoto() async {
    final picked = await _picker.pickImage(
      source: ImageSource.camera,
      imageQuality: 75,
      maxWidth: 1280,
    );
    if (picked != null && mounted) {
      setState(() => _returnPhotoFile = File(picked.path));
    }
  }

  Future<void> _submitReturn() async {
    if (_returnPhotoFile == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Ambil foto barang saat dikembalikan langsung dari kamera HP'),
          backgroundColor: AppColors.orange600,
        ),
      );
      return;
    }

    setState(() => _submitting = true);
    try {
      final formData = FormData.fromMap({
        'return_photo': await MultipartFile.fromFile(
          _returnPhotoFile!.path,
          filename: 'kembali_${DateTime.now().millisecondsSinceEpoch}.jpg',
        ),
        if (_notesCtrl.text.trim().isNotEmpty) 'return_notes': _notesCtrl.text.trim(),
      });
      await ApiClient.postForm('/siswa/sarpras/loans/${widget.loan['id']}/return', formData);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Barang berhasil dikembalikan beserta foto bukti!'),
            backgroundColor: AppColors.emerald600,
          ),
        );
        Navigator.pop(context, true);
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Gagal: ${ApiClient.extractError(e)}'), backgroundColor: AppColors.red600),
        );
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      padding: EdgeInsets.fromLTRB(20, 20, 20, MediaQuery.of(context).viewInsets.bottom + 20),
      child: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Row(
              children: [
                const Expanded(
                  child: Text('Pengembalian Barang', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                ),
                IconButton(icon: const Icon(Icons.close), onPressed: () => Navigator.pop(context)),
              ],
            ),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: AppColors.gray50,
                borderRadius: BorderRadius.circular(10),
                border: Border.all(color: AppColors.gray200),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    widget.loan['asset_name'] ?? 'Barang',
                    style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.bold, color: AppColors.gray900),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    'Pinjam: ${widget.loan['loan_date']} · Rencana kembali: ${widget.loan['return_date']}',
                    style: const TextStyle(fontSize: 11, color: AppColors.gray500),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),
            const Text(
              'Foto Pengembalian (Kamera Langsung) *',
              style: TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: AppColors.gray700),
            ),
            const SizedBox(height: 6),
            if (_returnPhotoFile != null)
              Stack(
                children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(12),
                    child: Image.file(
                      _returnPhotoFile!,
                      height: 180,
                      width: double.infinity,
                      fit: BoxFit.cover,
                    ),
                  ),
                  Positioned(
                    right: 8,
                    bottom: 8,
                    child: ElevatedButton.icon(
                      onPressed: _captureReturnPhoto,
                      icon: const Icon(Icons.camera_alt_rounded, size: 15),
                      label: const Text('Foto Ulang', style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.bold)),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: Colors.black.withValues(alpha: 0.72),
                        foregroundColor: Colors.white,
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                      ),
                    ),
                  ),
                ],
              )
            else
              InkWell(
                onTap: _captureReturnPhoto,
                borderRadius: BorderRadius.circular(12),
                child: Container(
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(vertical: 20, horizontal: 12),
                  decoration: BoxDecoration(
                    color: AppColors.emerald50,
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: AppColors.emerald600.withValues(alpha: 0.45)),
                  ),
                  child: const Column(
                    children: [
                      Icon(Icons.camera_alt_rounded, color: AppColors.emerald700, size: 30),
                      SizedBox(height: 6),
                      Text(
                        'Ambil Foto Pengembalian (Kamera HP)',
                        style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.bold, color: AppColors.emerald700),
                      ),
                      SizedBox(height: 2),
                      Text(
                        'Foto langsung barang yang dikembalikan ke sarpras',
                        style: TextStyle(fontSize: 10.5, color: AppColors.gray500),
                      ),
                    ],
                  ),
                ),
              ),
            const SizedBox(height: 12),
            TextField(
              controller: _notesCtrl,
              decoration: InputDecoration(
                labelText: 'Catatan Kondisi Pengembalian (Opsional)',
                hintText: 'Contoh: Barang lengkap dan berfungsi baik',
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
              ),
            ),
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              child: ElevatedButton.icon(
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.emerald600,
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(vertical: 12),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                ),
                onPressed: _submitting ? null : _submitReturn,
                icon: _submitting
                    ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                    : const Icon(Icons.assignment_return_rounded, size: 18),
                label: Text(_submitting ? 'Mengirim...' : 'KONFIRMASI PENGEMBALIAN'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

// ─── Modal Lapor Kerusakan ───────────────────────────────────────────────────
class _DamageReportModal extends StatefulWidget {
  const _DamageReportModal();

  @override
  State<_DamageReportModal> createState() => _DamageReportModalState();
}

class _DamageReportModalState extends State<_DamageReportModal> {
  bool _submitting = false;
  final _titleCtrl = TextEditingController();
  final _descCtrl  = TextEditingController();

  Future<void> _submit() async {
    if (_titleCtrl.text.trim().isEmpty || _descCtrl.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Lengkapi judul dan deskripsi kerusakan')));
      return;
    }

    setState(() => _submitting = true);
    try {
      await ApiClient.post('/siswa/sarpras/damage-reports', data: {
        'title': _titleCtrl.text.trim(),
        'description': _descCtrl.text.trim(),
      });

      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Laporan kerusakan berhasil dikirim!'), backgroundColor: AppColors.emerald600));
        Navigator.pop(context, true);
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Gagal: $e'), backgroundColor: AppColors.red600));
      }
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      padding: EdgeInsets.fromLTRB(20, 20, 20, MediaQuery.of(context).viewInsets.bottom + 20),
      child: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Row(
              children: [
                const Text('Lapor Kerusakan Fasilitas', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                const Spacer(),
                IconButton(icon: const Icon(Icons.close), onPressed: () => Navigator.pop(context)),
              ],
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _titleCtrl,
              decoration: InputDecoration(
                labelText: 'Judul Laporan / Barang Rusak',
                hintText: 'Misal: Proyektor Kelas X MIPA 1 Mati',
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
              ),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _descCtrl,
              maxLines: 3,
              decoration: InputDecoration(
                labelText: 'Deskripsi Kerusakan / Lokasi',
                hintText: 'Jelaskan kronologi atau kondisi barang yang rusak...',
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
              ),
            ),
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              child: ElevatedButton(
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.orange600,
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(vertical: 12),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                ),
                onPressed: _submitting ? null : _submit,
                child: _submitting ? const CircularProgressIndicator(color: Colors.white) : const Text('KIRIM LAPORAN KERUSAKAN'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _StatCard extends StatelessWidget {
  final String value;
  final String label;
  final Color  color;
  const _StatCard({required this.value, required this.label, required this.color});

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.white,
        borderRadius: AppRadius.card,
        border: Border.all(color: AppColors.gray100),
        boxShadow: AppShadow.sm,
      ),
      padding: const EdgeInsets.all(14),
      child: Column(children: [
        Text(value, style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold, color: color)),
        const SizedBox(height: 4),
        Text(label, style: const TextStyle(fontSize: 10.5, color: AppColors.gray500), textAlign: TextAlign.center),
      ]),
    );
  }
}

class _SectionHeader extends StatelessWidget {
  final String title;
  const _SectionHeader({required this.title});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(left: 4),
      child: Text(title, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.bold, color: AppColors.gray700)),
    );
  }
}

class _EmptyCard extends StatelessWidget {
  final IconData icon;
  final Color    iconColor;
  final String   message;
  final String?  action;
  final Color?   actionColor;
  final VoidCallback? onAction;

  const _EmptyCard({
    required this.icon, required this.iconColor, required this.message,
    this.action, this.actionColor, this.onAction,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.white,
        borderRadius: AppRadius.card,
        border: Border.all(color: AppColors.gray100),
        boxShadow: AppShadow.sm,
      ),
      padding: const EdgeInsets.symmetric(vertical: 24),
      child: Column(children: [
        Icon(icon, size: 28, color: iconColor.withValues(alpha: 0.40)),
        const SizedBox(height: 8),
        Text(message, style: const TextStyle(fontSize: 13, color: AppColors.gray400)),
        if (action != null) ...[
          const SizedBox(height: 6),
          GestureDetector(
            onTap: onAction,
            child: Text(action!, style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: actionColor ?? AppColors.blue600)),
          ),
        ],
      ]),
    );
  }
}
