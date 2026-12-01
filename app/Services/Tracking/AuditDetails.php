<?php

namespace App\Services\Tracking;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\LoginHistory;
use App\Models\PageVisit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Turns audit rows into words, and gathers everything known about one of them. */
class AuditDetails
{
    /** Column that names a record, per table. */
    private const NAMES = ['invoices' => 'invoice_number', 'receipts' => 'receipt_number', 'banktransactions' => 'transaction_reference',
        'users' => 'email', 'customers' => 'regnumber', 'customerprofessions' => 'registrationnumber'];

    public static function thing(?string $table): string
    {
        return $table ? ucfirst(Str::singular(str_replace('_', ' ', match ($table) {
            'suspenses' => 'wallet_payments', default => $table,
        }))) : '';
    }

    /** "status: PENDING → PAID · amount: 10.00 → 5.00" */
    public static function summary(AuditLog $log, int $limit = 4): string
    {
        $old = $log->old_values ?? [];
        $new = $log->new_values ?? [];
        $show = fn ($v) => $v === null || $v === '' ? '—' : Str::limit(is_scalar($v) ? (string) $v : json_encode($v), 40);
        $skip = ['id', 'uuid', 'created_at', 'updated_at', 'password'];

        if ($log->action === 'updated') {
            $parts = collect($new)->except($skip)->map(fn ($value, $column) => $column.': '.$show($old[$column] ?? null).' → '.$show($value));
        } else {
            $values = $new ?: $old;
            $important = array_intersect_key($values, array_flip(['invoice_number', 'receipt_number', 'transaction_reference', 'description', 'amount', 'status', 'rate', 'name', 'source', 'mode']));
            $parts = collect($important ?: collect($values)->except($skip)->all())->map(fn ($value, $column) => $column.': '.$show($value));
        }

        $more = $parts->count() - $limit;

        return $parts->take($limit)->implode(' · ').($more > 0 ? ' · +'.$more.' more' : '') ?: (string) $log->notes;
    }

    /**
     * Which record and which customer each row concerns.
     *
     * @return array<int, array{record:string,customer:string}> keyed by audit row id
     */
    public static function references(Collection $logs): array
    {
        $current = [];
        foreach ($logs->whereNotNull('record_id')->groupBy('table_name') as $table => $rows) {
            if (! isset(self::NAMES[$table]) && ! in_array($table, config('tracking.finance_tables.Invoices', []), true)) {
                continue;
            }
            try {
                $current[$table] = DB::table($table)->whereIn('id', $rows->pluck('record_id')->unique())->get()->keyBy('id');
            } catch (\Throwable $e) {
                $current[$table] = collect();
            }
        }

        $values = [];
        foreach ($logs as $log) {
            // Latest values first, then what the row itself recorded (the only source once a record is deleted)
            $values[$log->id] = array_merge((array) ($current[$log->table_name][$log->record_id] ?? []), $log->old_values ?? [], $log->new_values ?? []);
        }
        $customers = Customer::whereIn('id', collect($values)->pluck('customer_id')->filter()->unique())->get()->keyBy('id');

        $out = [];
        foreach ($logs as $log) {
            $v = $values[$log->id];
            $name = isset(self::NAMES[$log->table_name]) ? ($v[self::NAMES[$log->table_name]] ?? null) : null;
            $customer = $customers[$v['customer_id'] ?? 0] ?? null;
            $out[$log->id] = [
                'record' => trim(self::thing($log->table_name).' '.($name ?: ($log->record_id ? '#'.$log->record_id : ''))),
                'customer' => $customer ? trim($customer->name.' '.$customer->surname) : '',
            ];
        }

        return $out;
    }

    /** Everything about one audit row: the sign-in, time on the screen, the record's history and related changes. */
    public static function for(AuditLog $log): array
    {
        $session = $log->login_history_id ? LoginHistory::find($log->login_history_id) : null;
        $visit = $session ? PageVisit::where('login_history_id', $session->id)->where('started_at', '<=', $log->created_at)
            ->orderByDesc('started_at')->orderByDesc('id')->first() : null;

        $history = $log->table_name && $log->record_id
            ? AuditLog::where('table_name', $log->table_name)->where('record_id', $log->record_id)->orderByDesc('id')->limit(50)->get() : collect();
        $together = $log->batch_id ? AuditLog::where('batch_id', $log->batch_id)->where('id', '!=', $log->id)->orderBy('id')->limit(50)->get() : collect();
        $insession = $session ? AuditLog::where('login_history_id', $session->id)->where('id', '!=', $log->id)
            ->whereBetween('created_at', [$log->created_at->copy()->subMinutes(15), $log->created_at->copy()->addMinutes(15)])
            ->orderBy('id')->limit(100)->get() : collect();

        return [
            'log' => $log,
            'reference' => self::references(collect([$log]))[$log->id],
            'session' => $session,
            'visit' => $visit,
            'history' => $history,
            'together' => $together,
            'insession' => $insession,
        ];
    }
}
