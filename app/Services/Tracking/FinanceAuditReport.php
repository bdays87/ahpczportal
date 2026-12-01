<?php

namespace App\Services\Tracking;

use App\Models\AuditLog;
use App\Models\LoginHistory;
use App\Models\PageVisit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The finance views of the audit log: all finance changes, exceptions, and activity per user. */
class FinanceAuditReport
{
    public const VIEWS = ['activity' => 'All finance activity', 'exceptions' => 'Exceptions', 'users' => 'Activity by user'];

    public const EXCEPTIONS = ['' => 'All exceptions', 'deleted' => 'Deleted records', 'altered' => 'Amount, rate, status or owner changed', 'hours' => 'Outside office hours'];

    /** Parts of the address that mark a finance screen, for time spent. */
    private const SCREENS = ['invoice', 'receipt', 'banktransaction', 'financereports', 'financeaudit', 'payment', 'fees', 'exchangerate', 'currenc', 'discount', 'penalt', 'settlement', 'accounting', 'banks'];

    public static function canView($user): bool
    {
        return $user !== null && ($user->can('finance.access') || $user->can('datamanagement.access'));
    }

    private function tables(?string $group): array
    {
        $all = config('tracking.finance_tables');

        return isset($all[$group]) ? $all[$group] : array_merge(...array_values($all));
    }

    /** @param  array{from?:?string,to?:?string,user?:?string,group?:?string,action?:?string,search?:?string,exception?:?string,view?:?string}  $f */
    public function query(array $f): Builder
    {
        $query = $this->base($f);

        if (($f['view'] ?? '') === 'exceptions') {
            $kind = $f['exception'] ?? '';
            $query->where(function ($q) use ($kind) {
                if ($kind === '' || $kind === 'deleted') {
                    $q->orWhereIn('action', ['deleted', 'truncated']);
                }
                if ($kind === '' || $kind === 'altered') {
                    $q->orWhere(fn ($w) => $w->where('action', 'updated')->whereRaw(
                        "JSON_CONTAINS_PATH(new_values, 'one', '$.amount', '$.rate', '$.status', '$.currency_id', '$.customer_id', '$.exchangerate_id')"));
                }
                if ($kind === '' || $kind === 'hours') {
                    // Stored in UTC, judged in local time
                    $local = "CONVERT_TZ(created_at, '+00:00', '".Carbon::now(config('tracking.timezone'))->format('P')."')";
                    $hours = config('tracking.office_hours');
                    $q->orWhere(fn ($w) => $w->whereNotNull('user_id')->whereRaw(
                        "(HOUR($local) < ? OR HOUR($local) >= ? OR DAYOFWEEK($local) IN (1, 7))", [$hours['from'], $hours['to']]));
                }
            });
        }

        return $query;
    }

    private function base(array $f): Builder
    {
        $user = trim((string) ($f['user'] ?? ''));
        $search = trim((string) ($f['search'] ?? ''));
        $from = SessionTracker::dayBound((string) ($f['from'] ?? ''));
        $to = SessionTracker::dayBound((string) ($f['to'] ?? ''), true);

        return AuditLog::query()
            ->whereIn('table_name', $this->tables($f['group'] ?? null))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to))
            ->when(($f['action'] ?? '') !== '', fn ($q) => $q->where('action', $f['action']))
            ->when($user !== '', fn ($q) => $q->where(fn ($w) => $w->where('username', 'like', "%{$user}%")->orWhere('user_name', 'like', "%{$user}%")))
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                $s = "%{$search}%";
                $w->where('record_id', $search)->orWhere('old_values', 'like', $s)->orWhere('new_values', 'like', $s)
                    ->orWhere('ip', 'like', $s)->orWhere('operation', 'like', $s);
                // An invoice number finds its later changes too, which do not repeat the number
                $invoices = DB::table('invoices')->where('invoice_number', 'like', $s)->limit(200)->pluck('id')->map(fn ($id) => (string) $id);
                if ($invoices->isNotEmpty()) {
                    $w->orWhere(fn ($i) => $i->where('table_name', 'invoices')->whereIn('record_id', $invoices));
                }
            }));
    }

    /** What each person did in finance, with their sign-ins and time on finance screens. */
    public function users(array $f): \Illuminate\Support\Collection
    {
        $from = SessionTracker::dayBound((string) ($f['from'] ?? ''));
        $to = SessionTracker::dayBound((string) ($f['to'] ?? ''), true);

        $rows = $this->base($f)->whereNotNull('user_id')
            ->selectRaw("user_id, MAX(user_name) as user_name, MAX(username) as username,
                SUM(action = 'created') as created, SUM(action = 'updated') as updated, SUM(action = 'deleted') as deleted,
                SUM(table_name = 'invoices' AND action = 'created') as invoices, SUM(table_name = 'receipts' AND action = 'created') as receipts,
                COUNT(DISTINCT ip) as addresses, MIN(created_at) as first_at, MAX(created_at) as last_at")
            ->groupBy('user_id')->orderByDesc(DB::raw('COUNT(*)'))->get();

        $ids = $rows->pluck('user_id');
        $sessions = LoginHistory::whereIn('user_id', $ids)->where('status', 'success')
            ->when($from, fn ($q) => $q->where('login_at', '>=', $from))->when($to, fn ($q) => $q->where('login_at', '<=', $to))
            ->selectRaw('user_id, COUNT(*) as sessions, COUNT(DISTINCT device_id) as devices, SUM(TIMESTAMPDIFF(SECOND, login_at, COALESCE(logout_at, last_activity_at, login_at))) as seconds')
            ->groupBy('user_id')->get()->keyBy('user_id');
        $time = PageVisit::whereIn('user_id', $ids)
            ->when($from, fn ($q) => $q->where('started_at', '>=', $from))->when($to, fn ($q) => $q->where('started_at', '<=', $to))
            ->where(function ($q) {
                foreach (self::SCREENS as $screen) {
                    $q->orWhere('url', 'like', "%{$screen}%");
                }
            })
            ->selectRaw('user_id, SUM(active_seconds) as seconds')->groupBy('user_id')->pluck('seconds', 'user_id');

        return $rows->map(function ($row) use ($sessions, $time) {
            $row->sessions = (int) ($sessions[$row->user_id]->sessions ?? 0);
            $row->devices = (int) ($sessions[$row->user_id]->devices ?? 0);
            $row->signed_in_seconds = (int) ($sessions[$row->user_id]->seconds ?? 0);
            $row->finance_seconds = (int) ($time[$row->user_id] ?? 0);

            return $row;
        });
    }

    /** Columns and rows for the PDF and Excel downloads. */
    public function download(array $f, int $limit): array
    {
        $view = isset(self::VIEWS[$f['view'] ?? '']) ? $f['view'] : 'activity';
        $title = 'Finance audit: '.self::VIEWS[$view];
        $period = trim(($f['from'] ?? '') ?: 'Beginning').' to '.(($f['to'] ?? '') ?: 'today').' ('.config('tracking.timezone').' time)';

        if ($view === 'users') {
            $columns = ['User', 'Signs in as', 'Created', 'Changed', 'Deleted', 'Invoices raised', 'Receipts', 'Sign-ins', 'Devices', 'IP addresses', 'Time signed in', 'Time on finance screens', 'Last change'];
            $rows = $this->users($f)->map(fn ($u) => ['cells' => [$u->user_name, $u->username, (int) $u->created, (int) $u->updated, (int) $u->deleted,
                (int) $u->invoices, (int) $u->receipts, $u->sessions, $u->devices, (int) $u->addresses, SessionTracker::duration($u->signed_in_seconds),
                SessionTracker::duration($u->finance_seconds), SessionTracker::local(Carbon::parse($u->last_at))]]);
        } else {
            $logs = $this->query(['view' => $view] + $f)->orderByDesc('id')->limit($limit)->get();
            $references = AuditDetails::references($logs);
            $columns = ['When', 'User', 'Action', 'Record', 'Customer', 'What changed', 'IP address', 'Device', 'Location'];
            $rows = $logs->map(fn ($l) => ['cells' => [SessionTracker::local($l->created_at), $l->user_name ?: $l->username, str_replace('_', ' ', $l->action),
                $references[$l->id]['record'], $references[$l->id]['customer'], AuditDetails::summary($l, 8), $l->ip, $l->device, $l->location]]);
        }

        return ['title' => $title, 'period' => $period, 'columns' => $columns, 'money' => [], 'rows' => $rows->values(), 'totals' => collect()];
    }
}
