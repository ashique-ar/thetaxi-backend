<?php

namespace App\Models\Finance;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffPaymentLink extends BaseModel
{
    protected $fillable = [
        'id', 'created_user_id', 'order_id', 'amount', 'currency', 'gateway_amount', 'gateway_currency',
        'fx_rate_to_lkr', 'gateway_fx_rate_to_lkr', 'fx_rate_at', 'gateway_payload', 'reference', 'status',
        'gateway_transaction_id', 'paid_at', 'expires_at', 'last_reconciled_at',
        'customer_entry_required', 'customer_contact',
    ];

    protected $casts = [
        'amount' => 'decimal:4', 'gateway_amount' => 'decimal:0',
        'fx_rate_to_lkr' => 'decimal:12', 'gateway_fx_rate_to_lkr' => 'decimal:12',
        'fx_rate_at' => 'datetime', 'paid_at' => 'datetime',
        'expires_at' => 'datetime',
        'last_reconciled_at' => 'datetime',
        'customer_entry_required' => 'boolean', 'customer_contact' => 'encrypted:array',
    ];

    public function statusEvents(): HasMany
    {
        return $this->hasMany(StaffPaymentLinkStatusEvent::class)->orderBy('occurred_at')->orderBy('id');
    }
}
