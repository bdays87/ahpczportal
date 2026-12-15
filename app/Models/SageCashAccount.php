<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SageCashAccount extends Model
{
    protected $table = 'sage_cash_accounts';

    protected $fillable = ['currency', 'method', 'account_code', 'transaction_code', 'note'];

    /**
     * The account a receipt goes to. The most specific row wins:
     * currency + method, then currency only, then method only, then a row for everything.
     */
    public static function resolve(?string $currency, ?string $method): ?self
    {
        $currency = strtoupper(trim((string) $currency)) ?: null;
        $method = strtoupper(trim((string) $method)) ?: null;
        $rows = static::all();

        $find = fn ($c, $m) => $rows->first(fn ($r) => ($r->currency ?: null) === $c && ($r->method ?: null) === $m);

        return ($currency && $method ? $find($currency, $method) : null)
            ?? ($currency ? $find($currency, null) : null)
            ?? ($method ? $find(null, $method) : null)
            ?? $find(null, null);
    }
}
