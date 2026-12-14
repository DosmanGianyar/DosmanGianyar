import 'package:flutter/material.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import '../../theme/app_colors.dart';

/// Halaman scan QR Peminjaman Barang.
/// Mengembalikan [String] kode QR yang terpindai, atau `'__SKIP__'` jika user memilih isi manual tanpa scan,
/// atau `null` jika user menekan kembali.
class AssetLoanQrScannerPage extends StatefulWidget {
  const AssetLoanQrScannerPage({super.key});

  @override
  State<AssetLoanQrScannerPage> createState() => _AssetLoanQrScannerPageState();
}

class _AssetLoanQrScannerPageState extends State<AssetLoanQrScannerPage> {
  final MobileScannerController _controller = MobileScannerController(
    detectionSpeed: DetectionSpeed.normal,
    facing: CameraFacing.back,
  );
  bool _handled = false;
  bool _torchOn = false;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _onDetect(BarcodeCapture capture) {
    if (_handled) return;
    for (final barcode in capture.barcodes) {
      final raw = barcode.rawValue?.trim();
      if (raw != null && raw.isNotEmpty) {
        _handled = true;
        _controller.stop();
        if (mounted) {
          Navigator.pop(context, raw);
        }
        return;
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.black,
      appBar: AppBar(
        backgroundColor: Colors.black,
        foregroundColor: Colors.white,
        title: const Text(
          'Scan QR Peminjaman Barang',
          style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
        ),
        actions: [
          IconButton(
            tooltip: 'Senter',
            icon: Icon(_torchOn ? Icons.flash_on_rounded : Icons.flash_off_rounded),
            onPressed: () {
              _controller.toggleTorch();
              setState(() => _torchOn = !_torchOn);
            },
          ),
        ],
      ),
      body: Stack(
        children: [
          MobileScanner(
            controller: _controller,
            onDetect: _onDetect,
          ),
          // Bingkai target QR di tengah
          Center(
            child: Container(
              width: 250,
              height: 250,
              decoration: BoxDecoration(
                border: Border.all(color: const Color(0xFFFACC15), width: 3),
                borderRadius: BorderRadius.circular(20),
              ),
            ),
          ),
          // Petunjuk atas
          Positioned(
            top: 24,
            left: 20,
            right: 20,
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
              decoration: BoxDecoration(
                color: Colors.black.withValues(alpha: 0.65),
                borderRadius: BorderRadius.circular(12),
              ),
              child: const Text(
                'Arahkan kamera ke QR Code Sarpras / Barang untuk membuka form peminjaman.',
                textAlign: TextAlign.center,
                style: TextStyle(color: Colors.white, fontSize: 12.5, height: 1.35),
              ),
            ),
          ),
          // Tombol alternatif ketik manual jika QR tidak tersedia
          Positioned(
            bottom: 32,
            left: 20,
            right: 20,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                SizedBox(
                  width: double.infinity,
                  child: OutlinedButton.icon(
                    onPressed: () {
                      if (_handled) return;
                      _handled = true;
                      _controller.stop();
                      Navigator.pop(context, '__SKIP__');
                    },
                    icon: const Icon(Icons.edit_note_rounded, size: 18),
                    label: const Text(
                      'Lanjut ke Form (Ketik Manual)',
                      style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                    ),
                    style: OutlinedButton.styleFrom(
                      foregroundColor: Colors.white,
                      backgroundColor: AppColors.violet600.withValues(alpha: 0.85),
                      side: const BorderSide(color: Colors.white54),
                      padding: const EdgeInsets.symmetric(vertical: 13),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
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
}
