<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetLoan extends Model
{
    protected $fillable = [
        'asset_id', 'custom_item_name', 'qr_code', 'user_id', 'start_date', 'end_date',
        'status', 'purpose', 'borrow_photo', 'return_photo', 'returned_at',
        'approved_by', 'rejection_note',
    ];

    protected $casts = [
        'start_date'  => 'date',
        'end_date'    => 'date',
        'returned_at' => 'datetime',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function itemName(): string
    {
        return $this->asset?->name ?? $this->custom_item_name ?? 'Barang Sarana';
    }

    public function getBorrowPhotoUrlAttribute(): ?string
    {
        if (! $this->borrow_photo) {
            return null;
        }
        return str_starts_with($this->borrow_photo, 'http')
            ? $this->borrow_photo
            : asset('storage/' . ltrim($this->borrow_photo, '/'));
    }

    public function getReturnPhotoUrlAttribute(): ?string
    {
        if (! $this->return_photo) {
            return null;
        }
        return str_starts_with($this->return_photo, 'http')
            ? $this->return_photo
            : asset('storage/' . ltrim($this->return_photo, '/'));
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending'  => 'Menunggu',
            'approved' => 'Disetujui',
            'active'   => 'Dipinjam',
            'returned' => 'Dikembalikan',
            'rejected' => 'Ditolak',
            default    => $this->status,
        };
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'pending'  => 'yellow',
            'approved' => 'blue',
            'active'   => 'green',
            'returned' => 'gray',
            'rejected' => 'red',
            default    => 'gray',
        };
    }
}
