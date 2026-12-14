<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\DamageReport;
use App\Models\Room;
use App\Services\ImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SiswaSarprasApiController extends Controller
{
    // GET /api/v1/siswa/sarpras/summary
    public function summary(): JsonResponse
    {
        $userId = Auth::id();

        $activeLoans    = AssetLoan::where('user_id', $userId)->whereIn('status', ['pending', 'approved', 'active'])->count();
        $returnedLoans  = AssetLoan::where('user_id', $userId)->where('status', 'returned')->count();
        $damagePending  = DamageReport::where('reporter_id', $userId)->whereIn('status', ['pending', 'in_progress'])->count();
        $damageTotal    = DamageReport::where('reporter_id', $userId)->count();

        return response()->json([
            'active_loans'    => $activeLoans,
            'returned_loans'  => $returnedLoans,
            'damage_pending'  => $damagePending,
            'damage_total'    => $damageTotal,
        ]);
    }

    // GET /api/v1/siswa/sarpras/catalog?q=&category=&room_id=
    public function catalog(Request $request): JsonResponse
    {
        $query = Asset::with('room')->orderBy('name');

        if ($request->filled('q')) {
            $query->where('name', 'like', '%' . $request->q . '%');
        }
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }
        if ($request->filled('room_id')) {
            $query->where('room_id', $request->room_id);
        }

        $assets = $query->limit(100)->get()->map(fn (Asset $a) => [
            'id'             => $a->id,
            'code'           => $a->code,
            'name'           => $a->name,
            'category'       => $a->category,
            'condition'      => $a->condition,
            'qr_code'        => $a->qr_code,
            'room_name'      => $a->room?->name ?? '—',
            'is_borrowable'  => $a->condition !== 'rusak_berat',
        ]);

        $rooms = Room::orderBy('name')->get(['id', 'name']);

        return response()->json([
            'assets' => $assets,
            'rooms'  => $rooms,
        ]);
    }

    // GET /api/v1/siswa/sarpras/loans
    public function myLoans(): JsonResponse
    {
        $loans = AssetLoan::with(['asset.room'])
            ->where('user_id', Auth::id())
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn (AssetLoan $l) => [
                'id'            => $l->id,
                'asset_name'    => $l->itemName(),
                'asset_code'    => $l->asset?->code ?? '',
                'is_custom'     => blank($l->asset_id),
                'room_name'     => $l->asset?->room?->name ?? (blank($l->asset_id) ? 'Input Manual' : '—'),
                'loan_date'        => $l->start_date ? $l->start_date->toDateString() : '—',
                'return_date'      => $l->end_date ? $l->end_date->toDateString() : '—',
                'actual_return'    => $l->returned_at?->format('Y-m-d H:i'),
                'qr_code'          => $l->qr_code,
                'borrow_photo_url' => $l->borrow_photo_url,
                'return_photo_url' => $l->return_photo_url,
                'status'           => $l->status,
                'status_label'  => match ($l->status) {
                    'pending'   => 'Menunggu Persetujuan',
                    'approved', 'active' => 'Dipinjam',
                    'returned'  => 'Dikembalikan',
                    'rejected'  => 'Ditolak',
                    default     => $l->status,
                },
                'notes'         => $l->purpose,
            ]);

        return response()->json($loans);
    }

    // POST /api/v1/siswa/sarpras/loans
    public function storeLoan(Request $request): JsonResponse
    {
        $request->validate([
            'asset_id'         => 'nullable|required_without:custom_item_name|exists:assets,id',
            'custom_item_name' => 'nullable|required_without:asset_id|string|max:255',
            'qr_code'          => 'nullable|string|max:191',
            'loan_date'        => 'required|date',
            'return_date'      => 'required|date|after_or_equal:loan_date',
            'notes'            => 'nullable|string|max:500',
            'photo'            => 'nullable|image|max:5120',
        ], [
            'asset_id.required_without'         => 'Pilih barang dari daftar atau ketik nama barang secara manual.',
            'custom_item_name.required_without' => 'Nama barang wajib diisi jika tidak memilih dari daftar.',
        ]);

        $asset = $request->filled('asset_id') ? Asset::find($request->asset_id) : null;
        $customItemName = $asset ? null : trim((string) $request->custom_item_name);

        if ($asset) {
            if ($asset->condition === 'rusak_berat') {
                return response()->json(['message' => 'Aset dalam kondisi rusak berat dan tidak dapat dipinjam.'], 400);
            }

            $existingLoan = AssetLoan::where('asset_id', $asset->id)
                ->where('user_id', Auth::id())
                ->whereIn('status', ['pending', 'approved', 'active'])
                ->first();

            if ($existingLoan) {
                return response()->json(['message' => 'Anda sudah memiliki pengajuan pinjaman aktif untuk aset ini.'], 400);
            }
        } elseif ($customItemName === '') {
            return response()->json(['message' => 'Nama barang yang dipinjam tidak boleh kosong.'], 422);
        }

        $borrowPhotoPath = null;
        if ($request->hasFile('photo')) {
            $borrowPhotoPath = ImageService::compressAndStore($request->file('photo'), 'asset-loans/borrow', 1200, 80);
        }

        $loan = AssetLoan::create([
            'asset_id'         => $asset?->id,
            'custom_item_name' => $customItemName,
            'qr_code'          => $request->filled('qr_code') ? trim((string) $request->qr_code) : null,
            'user_id'          => Auth::id(),
            'start_date'       => $request->loan_date,
            'end_date'         => $request->return_date,
            'purpose'          => filled($request->notes) ? trim((string) $request->notes) : 'Peminjaman sarana siswa',
            'borrow_photo'     => $borrowPhotoPath,
            'status'           => 'pending',
        ]);

        return response()->json([
            'success'          => true,
            'message'          => 'Pengajuan peminjaman barang berhasil dikirim.',
            'loan_id'          => $loan->id,
            'borrow_photo_url' => $loan->borrow_photo_url,
        ]);
    }

    // POST /api/v1/siswa/sarpras/loans/{id}/return
    public function returnLoan(Request $request, int $id): JsonResponse
    {
        $loan = AssetLoan::findOrFail($id);

        if ($loan->user_id !== Auth::id()) {
            return response()->json(['message' => 'Anda tidak diizinkan mengembalikan pinjaman ini.'], 403);
        }

        if (! in_array($loan->status, ['pending', 'approved', 'active'], true)) {
            return response()->json(['message' => 'Status peminjaman tidak dapat dikembalikan.'], 422);
        }

        $request->validate([
            'return_photo' => 'required|image|max:5120',
            'return_notes' => 'nullable|string|max:500',
        ], [
            'return_photo.required' => 'Foto barang saat pengembalian wajib diambil dari kamera.',
            'return_photo.image'    => 'Lampiran pengembalian harus berupa gambar yang valid.',
        ]);

        $returnPhotoPath = ImageService::compressAndStore(
            $request->file('return_photo'),
            'asset-loans/return',
            1200,
            80
        );

        $updateData = [
            'status'       => 'returned',
            'return_photo' => $returnPhotoPath,
            'returned_at'  => now(),
        ];

        if ($request->filled('return_notes')) {
            $note = trim((string) $request->return_notes);
            $updateData['purpose'] = trim(($loan->purpose ? $loan->purpose . ' | ' : '') . 'Kembali: ' . $note);
        }

        $loan->update($updateData);

        return response()->json([
            'success'          => true,
            'message'          => 'Pengembalian barang beserta foto berhasil dicatat.',
            'return_photo_url' => $loan->fresh()->return_photo_url,
        ]);
    }

    // GET /api/v1/siswa/sarpras/damage-reports
    public function myDamageReports(): JsonResponse
    {
        $reports = DamageReport::with(['asset.room', 'room'])
            ->where('reporter_id', Auth::id())
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn (DamageReport $r) => [
                'id'            => $r->id,
                'title'         => $r->title ?: ($r->asset?->name ?? 'Laporan Kerusakan'),
                'description'   => $r->description,
                'location'      => $r->room?->name ?? ($r->asset?->room?->name ?? ($r->asset?->name ?? 'Fasilitas Sekolah')),
                'photo_url'     => $r->photo_url,
                'status'        => $r->status,
                'status_label'  => match ($r->status) {
                    'pending'     => 'Menunggu Penanganan',
                    'in_progress' => 'Sedang Diperbaiki',
                    'resolved'    => 'Selesai Diperbaiki',
                    'rejected'    => 'Ditolak',
                    default       => $r->status,
                },
                'date'          => $r->created_at?->toDateString() ?? date('Y-m-d'),
            ]);

        return response()->json($reports);
    }

    // POST /api/v1/siswa/sarpras/damage-reports
    public function storeDamageReport(Request $request): JsonResponse
    {
        $request->validate([
            'title'       => 'required|string|max:255',
            'description' => 'required|string',
            'room_id'     => 'nullable|exists:rooms,id',
            'asset_id'    => 'nullable|exists:assets,id',
            'photo'       => 'nullable|image|max:5120',
        ]);

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = ImageService::compressAndStore($request->file('photo'), 'damage-reports', 1200, 80);
        }

        $roomId = $request->room_id;
        if (! $roomId && $request->asset_id) {
            $roomId = Asset::where('id', $request->asset_id)->value('room_id');
        }

        $report = DamageReport::create([
            'reporter_id' => Auth::id(),
            'title'       => $request->title,
            'description' => $request->description,
            'room_id'     => $roomId,
            'asset_id'    => $request->asset_id,
            'photo'       => $photoPath,
            'status'      => 'pending',
        ]);

        return response()->json([
            'success'   => true,
            'message'   => 'Laporan kerusakan fasilitas berhasil dikirim.',
            'report_id' => $report->id,
        ]);
    }
}
