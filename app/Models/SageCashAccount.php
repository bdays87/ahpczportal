<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SageCashAccount extends Model
{
    protected $table = 'sage_cash_accounts';

    protected $fillable = ['currency', 'method', 'bank_id', 'account_code', 'transaction_code', 'note'];

    public function bank()
    {
        return $this->belongsTo(Bank::class);
    }

    /**
     * The account a receipt goes to. The most specific row wins:
     * the bank it came through (with the currency, then any currency), then currency + method,
     * then currency only, then method only, then a row for everything.
     */
    public static function resolve(?string $currency, ?string $method, ?int $bankId = null): ?self
    {
        $currency = strtoupper(trim((string) $currency)) ?: null;
        $method = strtoupper(trim((string) $method)) ?: null;
        $rows = static::all();

        $find = fn ($c, $m) => $rows->first(fn ($r) => ! $r->bank_id && ($r->currency ?: null) === $c && ($r->method ?: null) === $m);
        $byBank = fn ($c) => $bankId ? $rows->first(fn ($r) => (int) $r->bank_id === $bankId && ($r->currency ?: null) === $c) : null;

        return ($currency ? $byBank($currency) : null)
            ?? $byBank(null)
            ?? ($currency && $method ? $find($currency, $method) : null)
            ?? ($currency ? $find($currency, null) : null)
            ?? ($method ? $find(null, $method) : null)
            ?? $find(null, null);
    }
}