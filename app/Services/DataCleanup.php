<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Removes records that staff pick out as test data, together with everything that hangs off them, and
 * keeps a copy so the removal can be undone. Nothing is chosen automatically.
 */
class DataCleanup
{
    public const TYPES = [
        'banktransactions' => 'Bank transactions',
        'suspenses' => 'Wallet payments',
        'receipts' => 'Receipts',
        'invoices' => 'Invoices',
        'paynowtransactions' => 'Online (Paynow) payments',
        'manualpayments' => 'Manual payments',
        'customers' => 'Customers, with everything about them',
    ];

    /** The most that can be removed in one go. */
    public const LIMIT = 500;

    /** Never removed as part of something else. */
    private const KEEP = ['banktransactions', 'audit_logs', 'login_histories', 'page_visits', 'deleted_batches'];

    private array $columns = [];

    /** Logins that must stay even when their customer goes. */
    private array $keepUsers = [];

    /** Rows of one type to choose from. */
    public function query(string $type, ?string $from = null, ?string $to = null, ?string $search = null)
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        $query = DB::table($type.' as r');

        if ($type !== 'customers') {
            $query->leftJoin('customers as c', 'c.id', '=', 'r.customer_id');
        }
        $name = $type === 'customers' ? 'r' : 'c';
        $query->select('r.*', DB::raw("CONCAT_WS(' ', {$name}.name, {$name}.surname) as customer_name"), DB::raw("{$name}.regnumber as customer_number"));

        if ($from) {
            $query->where('r.created_at', '>=', $from.' 00:00:00');
        }
        if ($to) {
            $query->where('r.created_at', '<=', $to.' 23:59:59');
        }
        if (($term = trim((string) $search)) !== '') {
            $like = '%'.$term.'%';
            $own = array_intersect($this->columnsOf($type), ['invoice_number', 'receipt_number', 'statement_reference', 'source_reference', 'description', 'email', 'regnumber', 'amount']);
            $query->where(function ($q) use ($own, $like, $name) {
                $q->whereRaw("CONCAT_WS(' ', {$name}.name, {$name}.surname) like ?", [$like])->orWhere($name.'.regnumber', 'like', $like);
                foreach ($own as $column) {
                    $q->orWhere('r.'.$column, 'like', $like);
                }
            });
        }

        return $query->orderByDesc('r.id');
    }

    /** A line describing one row on screen. */
    public static function describe(string $type, object $row): string
    {
        $v = fn (string $column) => (string) ($row->{$column} ?? '');

        return trim(match ($type) {
            'banktransactions' => $v('statement_reference').' '.$v('source_reference').' · '.$v('description').' · '.$v('amount').' · '.$v('status'),
            'invoices' => $v('invoice_number').' · '.$v('description').' · '.$v('amount').' · '.$v('status'),
            'receipts' => $v('receipt_number').' · '.$v('amount'),
            'suspenses' => $v('source').' · '.$v('amount').' · '.$v('status'),
            'customers' => $v('email').' · '.$v('phone'),
            default => $v('amount').' · '.($v('status') ?: $v('mode')),
        }, ' ·');
    }

    /**
     * What removing these records would do, without doing it.
     *
     * @return array{delete: array<string, int[]>, update: array<string, array<int, array>>, warnings: string[], insage: int}
     */
    public function plan(string $type, array $ids, ?User $actor = null, array $keepUsers = []): array
    {
        $this->keepUsers = array_map('intval', $keepUsers);
        abort_unless(isset(self::TYPES[$type]), 404);
        $ids = array_slice(array_values(array_unique(array_map('intval', $ids))), 0, self::LIMIT);

        $delete = [];
        $this->collect($delete, $type, $ids, $actor);
        $update = $this->consequences($delete);

        $count = fn (string $table, callable $where) => empty($delete[$table]) ? 0 : $where(DB::table($table)->whereIn('id', $delete[$table]))->count();
        $insage = $count('invoices', fn ($q) => $q->where('sage_sync_status', 'SYNCED'))
            + $count('receipts', fn ($q) => $q->where('sage_sync_status', 'SYNCED'))
            + $count('customerprofessions', fn ($q) => $q->where('sage_sync_status', 'SYNCED'));

        $warnings = [];
        if ($insage) {
            $warnings[] = $insage.' of these records are already in Sage. Removing them here does NOT remove them from Sage.';
        }
        if (! empty($delete['invoices']) && $type !== 'customers') {
            $warnings[] = 'Applications and registrations paid for by a removed invoice keep their present status.';
        }
        if (! empty($update['invoices'])) {
            $warnings[] = count($update['invoices']).' invoice(s) that stay will go back to unpaid, because their payment is being removed.';
        }
        if ($type === 'customers' && ! empty($update['banktransactions'])) {
            $warnings[] = 'Bank deposits claimed by these customers are kept and become unclaimed.';
        }

        return ['delete' => array_filter($delete), 'update' => array_filter($update), 'warnings' => $warnings, 'insage' => $insage];
    }

    private function collect(array &$delete, string $table, array $ids, ?User $actor): void
    {
        if (empty($ids) || ! Schema::hasTable($table)) {
            return;
        }
        $new = array_values(array_diff(DB::table($table)->whereIn('id', $ids)->pluck('id')->map(fn ($i) => (int) $i)->all(), $delete[$table] ?? []));
        if (empty($new)) {
            return;
        }
        $delete[$table] = array_merge($delete[$table] ?? [], $new);

        // $delete must be shared, so not an arrow function (those take a copy)
        $children = function (string $child, \Closure $where) use (&$delete, $actor) {
            $this->collect($delete, $child, DB::table($child)->where($where)->pluck('id')->map(fn ($i) => (int) $i)->all(), $actor);
        };

        // Everything that names this record in a "<record>_id" column belongs to it
        $column = ($table === 'customerhistoricaldata' ? $table : Str::singular($table)).'_id';
        if ($table !== 'proofofpayments') {
            foreach ($this->tablesWith($column) as $child) {
                if (! in_array($child, self::KEEP, true) && $child !== $table) {
                    $children($child, fn ($q) => $q->whereIn($column, $new));
                }
            }
        }

        // Links that are not a simple column
        if (in_array($table, ['customerprofessions', 'customerapplications', 'otherapplications'], true)) {
            $source = Str::singular($table);
            $children('invoices', fn ($q) => $q->where('source', $source)->whereIn('source_id', $new));
        }
        if ($table === 'banktransactions') {
            $children('suspenses', fn ($q) => $q->where('source', 'bank')->whereIn('source_id', $new));
        }
        if ($table === 'paynowtransactions') {
            $children('suspenses', fn ($q) => $q->whereRaw('UPPER(source) = ?', ['PAYNOW'])->whereIn('source_id', $new));
        }
        if ($table === 'manualpayments') {
            foreach (DB::table($table)->whereIn('id', $new)->get(['id', 'mode']) as $payment) {
                $children('suspenses', fn ($q) => $q->where('source', $payment->mode)->where('source_id', $payment->id));
            }
        }
        if ($table === 'customers') {
            // The practitioner's own login goes too; never a staff account, yourself, or a login another customer uses
            $users = DB::table('customerusers')->whereIn('customer_id', $new)->pluck('user_id')->unique();
            $shared = DB::table('customerusers')->whereIn('user_id', $users)->whereNotIn('customer_id', $delete['customers'])->pluck('user_id');
            $own = DB::table('users')->whereIn('id', $users->diff($shared))->where('accounttype_id', '!=', 1)
                ->whereNotIn('id', $this->keepUsers)
                ->when($actor, fn ($q) => $q->where('id', '!=', $actor->id))->pluck('id')->map(fn ($i) => (int) $i)->all();
            if ($own) {
                $delete['users'] = array_values(array_unique(array_merge($delete['users'] ?? [], $own)));
                if (Schema::hasTable('customerhistoricaldata')) {
                    $children('customerhistoricaldata', fn ($q) => $q->whereIn('user_id', $own));
                }
            }
        }
    }

    /** Changes needed on records that stay. */
    private function consequences(array $delete): array
    {
        $update = [];
        $gone = fn (string $table) => $delete[$table] ?? [];

        // Invoices that lose a receipt and are no longer covered go back to unpaid
        if ($gone('receipts')) {
            $invoices = DB::table('receipts')->whereIn('id', $gone('receipts'))->pluck('invoice_id')->unique()->diff($gone('invoices'));
            foreach (DB::table('invoices')->whereIn('id', $invoices)->where('status', 'PAID')->get(['id', 'amount']) as $invoice) {
                $left = DB::table('receipts as r')->join('exchangerates as e', 'e.id', '=', 'r.exchangerate_id')
                    ->where('r.invoice_id', $invoice->id)->whereNotIn('r.id', $gone('receipts'))->sum(DB::raw('r.amount / e.rate'));
                if (round((float) $left, 2) < round((float) $invoice->amount, 2)) {
                    $update['invoices'][$invoice->id] = ['status' => 'PENDING'];
                }
            }
            // Wallet money used by a removed receipt is available again
            $wallet = DB::table('receipts')->whereIn('id', $gone('receipts'))->pluck('suspense_id')->unique()->diff($gone('suspenses'));
            foreach (DB::table('suspenses')->whereIn('id', $wallet)->where('status', '!=', 'PENDING')->pluck('id') as $id) {
                $update['suspenses'][$id] = ['status' => 'PENDING'];
            }
        }

        // A bank deposit whose wallet payment or owner is removed is unclaimed again
        $banks = collect();
        if ($gone('suspenses')) {
            $banks = $banks->merge(DB::table('suspenses')->whereIn('id', $gone('suspenses'))->where('source', 'bank')->pluck('source_id'));
        }
        if ($gone('customers')) {
            $banks = $banks->merge(DB::table('banktransactions')->whereIn('customer_id', $gone('customers'))->pluck('id'));
        }
        if ($gone('proofofpayments')) {
            $banks = $banks->merge(DB::table('banktransactions')->whereIn('proofofpayment_id', $gone('proofofpayments'))->pluck('id'));
        }
        foreach (DB::table('banktransactions')->whereIn('id', $banks->unique()->diff($gone('banktransactions')))->pluck('id') as $id) {
            $update['banktransactions'][$id] = ['status' => 'PENDING', 'customer_id' => null, 'proofofpayment_id' => null];
        }

        return $update;
    }

    /** Remove what the plan lists, keeping a copy. Returns the number of the kept batch. */
    public function delete(string $type, array $ids, string $reason, User $actor, array $keepUsers = []): int
    {
        return DB::transaction(function () use ($type, $ids, $reason, $actor, $keepUsers) {
            $plan = $this->plan($type, $ids, $actor, $keepUsers);
            abort_if(empty($plan['delete']), 422, 'Nothing to remove.');

            $kept = ['deleted' => [], 'updated' => []];
            foreach ($plan['delete'] as $table => $rows) {
                $kept['deleted'][$table] = DB::table($table)->whereIn('id', $rows)->get()->map(fn ($r) => (array) $r)->all();
            }
            foreach ($plan['update'] as $table => $changes) {
                foreach ($changes as $id => $values) {
                    $kept['updated'][$table][$id] = (array) DB::table($table)->where('id', $id)->first(array_keys($values));
                }
            }

            $batch = DB::table('deleted_batches')->insertGetId([
                'user_id' => $actor->id, 'user_name' => trim($actor->name.' '.$actor->surname), 'type' => $type, 'reason' => mb_substr($reason, 0, 500),
                'summary' => json_encode(array_map('count', $plan['delete'])),
                'data' => json_encode($kept, JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);

            $this->withoutForeignKeys(function () use ($plan) {
                foreach ($plan['delete'] as $table => $rows) {
                    DB::table($table)->whereIn('id', $rows)->delete();
                }
                foreach ($plan['update'] as $table => $changes) {
                    foreach ($changes as $id => $values) {
                        DB::table($table)->where('id', $id)->update($values);
                    }
                }
            });

            return $batch;
        });
    }

    /** Put a removed batch back exactly as it was. */
    public function restore(int $batch, User $actor): void
    {
        DB::transaction(function () use ($batch, $actor) {
            $row = DB::table('deleted_batches')->where('id', $batch)->lockForUpdate()->first();
            abort_if(! $row || $row->restored_at, 422, 'That removal cannot be restored.');
            $kept = json_decode($row->data, true, 512, JSON_THROW_ON_ERROR);

            $this->withoutForeignKeys(function () use ($kept) {
                foreach ($kept['deleted'] as $table => $rows) {
                    foreach (array_chunk($rows, 200) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                }
                foreach ($kept['updated'] as $table => $changes) {
                    foreach ($changes as $id => $values) {
                        DB::table($table)->where('id', $id)->update($values);
                    }
                }
            });

            DB::table('deleted_batches')->where('id', $batch)->update(['restored_at' => now(), 'restored_by' => $actor->id]);
        });
    }

    private function withoutForeignKeys(\Closure $work): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            $work();
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    private function columnsOf(string $table): array
    {
        return $this->columns[$table] ??= Schema::getColumnListing($table);
    }

    /** Tables that have this column and an id. */
    private function tablesWith(string $column): array
    {
        return collect(DB::select('SELECT c.table_name AS t FROM information_schema.columns c
            JOIN information_schema.columns i ON i.table_schema = c.table_schema AND i.table_name = c.table_name AND i.column_name = ?
            WHERE c.table_schema = DATABASE() AND c.column_name = ?', ['id', $column]))->pluck('t')->all();
    }
}
