<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderMotor extends Model
{
    use CrudTrait;
    use HasFactory;

    protected $fillable = [
        'order_id',
        'user_public_id',
        'variant_id',
        'model',
        'warna',
        'tipe_pembayaran',
        'status'
    ];

    /** Label status pesanan motor untuk PWA/admin. */
    public const STATUS = [
        'pending' => 'Menunggu konfirmasi',
        'confirmed' => 'Dikonfirmasi',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
    ];

    /** Warna chip status (selaras dengan tone di store-orders.css). */
    public const STATUS_TONE = [
        'pending' => 'amber',
        'confirmed' => 'blue',
        'completed' => 'green',
        'cancelled' => 'red',
    ];

    public function statusLabel(): string
    {
        return self::STATUS[$this->status] ?? (string) $this->status;
    }

    /** User hanya boleh membatalkan pesanan yang masih menunggu konfirmasi. */
    public function canCancel(): bool
    {
        return $this->status === 'pending';
    }

    /** Bentuk respons seragam untuk daftar & detail pesanan motor di PWA. */
    public function toApiArray(): array
    {
        $variant = $this->relationLoaded('variant')
            ? $this->variant
            : $this->variant()->with('group')->first();

        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'variant_id' => $this->variant_id,
            'model' => $this->model,
            'warna' => $this->warna,
            'tipe_pembayaran' => $this->tipe_pembayaran,
            'tipe_pembayaran_label' => $this->tipe_pembayaran === 'kredit' ? 'Kredit' : 'Cash',
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'status_tone' => self::STATUS_TONE[$this->status] ?? 'neutral',
            'can_cancel' => $this->canCancel(),
            'variant_name' => $variant->name ?? null,
            'group_name' => $variant->group->name ?? null,
            'image' => $variant && $variant->image ? asset($variant->image) : null,
            'price' => $variant ? (int) preg_replace('/\D/', '', (string) $variant->price) : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Get the user associated with the order.
     */
    public function user()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }

    public function variant()
    {
        return $this->belongsTo(Variant::class);
    }
}
