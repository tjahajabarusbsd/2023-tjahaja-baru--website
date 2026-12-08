<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BprCreditApplication extends Model
{
    use HasFactory;

    protected $fillable = [
        'application_no',
        'user_public_id',
        'amount',
        'tenor',
        'monthly_installment',
        'admin_fee',
        'collateral_type',
        'documents',
        'status',
        'submitted_at',
        'handled_by',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'monthly_installment' => 'decimal:2',
        'admin_fee' => 'decimal:2',
        'documents' => 'array',
        'submitted_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(UserPublic::class, 'user_public_id');
    }
}
