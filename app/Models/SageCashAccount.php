<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SageCashAccount extends Model
{
    protected $table = 'sage_cash_accounts';

    protected $fillable = ['currency', 'method', 'bank_id', 'account_code', 'transaction_code', 'note'];

    /** Cleans Sage's CashbookAccounts answer and keeps it for the Sage items page. Returns [accounts, codes] stored. */
    public static function storeCashbook(array $payload): array
    {
        $accounts = collect($payload['accounts'] ?? [])
            ->filter(fn ($a) => is_array($a) && trim((string) ($a['code'] ?? '')) !== '')
            ->map(fn ($a) => [
                'code' => mb_substr(trim((string) $a['code']), 0, 60),
                'description' => mb_substr(trim((string) ($a['description'] ?? '')), 0, 120),
                'isBank' => (bool) ($a['isBank'] ?? false),
            ])->unique('code')->values()->all();

        $codes = collect($payload['transactionCodes'] ?? [])
            ->filter(fn ($c) => is_array($c) && trim((string) ($c['code'] ?? '')) !== '')
            ->map(fn ($c) => [
                'code' => mb_substr(trim((string) $c['code']), 0, 20),
                'description' => mb_substr(trim((string) ($c['description'] ?? '')), 0, 120),
                'isDebit' => (bool) ($c['isDebit'] ?? false),
            ])->unique('code')->values()->all();

        // An empty answer never wipes a good list
        if ($accounts) {
            \Illuminate\Support\Facades\Cache::forever('sage.cashbook', ['accounts' => $accounts, 'codes' => $codes, 'at' => now()->toIso8601String()]);
        }

        return [count($accounts), count($codes)];
    }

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