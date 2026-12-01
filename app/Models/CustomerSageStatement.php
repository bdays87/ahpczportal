<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Balance, ageing and transactions of one Sage customer account, as last sent by the connector. */
class CustomerSageStatement extends Model
{
    protected $casts = [
        'current_balance' => 'float',
        'current' => 'float',
        'days_30' => 'float',
        'days_60' => 'float',
        'days_90_plus' => 'float',
        'as_of_date' => 'datetime',
        'requested_at' => 'datetime',
        'request_from' => 'date',
        'request_to' => 'date',
        'transactions' => 'array',
        'transactions_from' => 'date',
        'transactions_to' => 'date',
        'transactions_synced_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
