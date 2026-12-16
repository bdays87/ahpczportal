<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SageCashAccount extends Model
{
    protected $table = 'sage_cash_accounts';

    protected $fillable = ['currency', 'method', 'bank_id', 'account_code', 'transaction_code', 'note'];

    /** Cleans Sage's CashbookAccounts answer and keeps it for the Sage items page. Returns [accounts, codes] stored. */
    /**
     * Reads whatever was pasted from Sage's answer: stray text around the JSON, other capital letters in the
     * names, or a bare list of accounts are all fine. Returns the answer as an array, or a plain-words reason.
     */
    public static function readCashbookText(string $text): array|string
    {
        $text = trim(str_replace(["\xEF\xBB\xBF", '“', '”'], ['', '"', '"'], $text));
        if ($text === '') {
            return 'Nothing was pasted.';
        }

        $start = min(array_filter([strpos($text, '{'), strpos($text, '[')], fn ($p) => $p !== false) ?: [false]);
        $end = max(strrpos($text, '}') ?: 0, strrpos($text, ']') ?: 0);
        if ($start === false || $end <= $start) {
            return 'No JSON found. Copy the whole "Response body" from Swagger, from the first { to the last }.';
        }

        $data = json_decode(substr($text, $start, $end - $start + 1), true);
        if (! is_array($data)) {
            return 'The text is not complete JSON ('.json_last_error_msg().'). Copy the whole response again, from the first { to the last }.';
        }

        // Names in any capital letters; a bare list is taken as the accounts
        $lower = fn ($row) => is_array($row) ? array_change_key_case($row, CASE_LOWER) : $row;
        $data = array_is_list($data) ? ['accounts' => $data] : $lower($data);
        foreach (['accounts', 'transactioncodes'] as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                $data[$key] = array_map($lower, $data[$key]);
            }
        }
        $data['transactionCodes'] = $data['transactioncodes'] ?? $data['transactionCodes'] ?? [];
        $data['accounts'] = $data['accounts'] ?? [];
        foreach ($data['accounts'] as &$a) {
            if (is_array($a)) {
                $a['isBank'] = $a['isbank'] ?? false;
            }
        }
        unset($a);
        foreach ($data['transactionCodes'] as &$c) {
            if (is_array($c)) {
                $c['isDebit'] = $c['isdebit'] ?? false;
            }
        }
        unset($c);

        if (empty($data['accounts'])) {
            return 'The list has no accounts in it. Found: '.implode(', ', array_slice(array_keys($data), 0, 6)).'.';
        }

        return $data;
    }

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