<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use App\Models\LoginHistory;
use App\Services\Tracking\SessionTracker;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Login history. Administrators see everyone (/loginhistory); every user sees their own sign-ins
 * (/mysignins) and can end one that was not them.
 */
class Loginhistories extends Component
{
    use Toast, WithPagination;

    #[Locked]
    public bool $own = false;

    public $tab = 'signins';

    public $search = '';

    public $status = '';

    public bool $flagged = false;

    public $from;

    public $to;

    public bool $modal = false;

    #[Locked]
    public $selectedId = null;

    public $breadcrumbs = [];

    public function mount()
    {
        $this->own = request()->routeIs('mysignins.index') || $this->own;
        abort_unless(auth()->check() && ($this->own || $this->isAdmin()), 403);

        $this->from = now(config('tracking.timezone'))->subDays(30)->format('Y-m-d');
        $this->to = now(config('tracking.timezone'))->format('Y-m-d');
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home', 'link' => route('dashboard')],
            ['label' => $this->own ? 'My sign-ins' : 'Login history'],
        ];
    }

    private function isAdmin(): bool
    {
        return (bool) auth()->user()?->can('datamanagement.access');
    }

    public function updating($name)
    {
        if (in_array($name, ['search', 'status', 'flagged', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function setTab($tab)
    {
        $this->tab = $tab === 'patterns' && ! $this->own ? 'patterns' : 'signins';
        $this->resetPage();
    }

    private function filtered()
    {
        abort_unless($this->own || $this->isAdmin(), 403);
        $term = trim((string) $this->search);

        return LoginHistory::query()
            ->when($this->own, fn ($q) => $q->where('user_id', auth()->id()))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->flagged, fn ($q) => $q->where(fn ($w) => $w->where('new_device', true)->orWhere('new_location', true)->orWhere('status', '!=', 'success')))
            ->when($this->from && SessionTracker::dayBound($this->from), fn ($q) => $q->where('login_at', '>=', SessionTracker::dayBound($this->from)))
            ->when($this->to && SessionTracker::dayBound($this->to), fn ($q) => $q->where('login_at', '<=', SessionTracker::dayBound($this->to, true)))
            ->when($term !== '', fn ($q) => $q->where(function ($w) use ($term) {
                $s = '%'.$term.'%';
                foreach (['username', 'user_name', 'identifier', 'ip', 'city', 'country', 'browser', 'os', 'device_model', 'device_id', 'fingerprint'] as $column) {
                    $w->orWhere($column, 'like', $s);
                }
            }));
    }

    /** Per account: how many sign-ins and failures, from how many devices and places. */
    private function patterns()
    {
        return $this->filtered()
            ->selectRaw("COALESCE(CONCAT('u', user_id), CONCAT('i', identifier)) as account,
                MAX(user_name) as user_name, MAX(username) as username,
                SUM(status = 'success') as successes, SUM(status <> 'success') as failures,
                COUNT(DISTINCT device_id) as devices, COUNT(DISTINCT ip) as addresses,
                COUNT(DISTINCT CONCAT_WS(', ', city, country)) as places,
                SUM(new_device) as new_devices, SUM(new_location) as new_places,
                SUM(CASE WHEN status = 'success' THEN TIMESTAMPDIFF(SECOND, login_at, COALESCE(logout_at, last_activity_at, login_at)) ELSE 0 END) as seconds,
                MAX(login_at) as last_at")
            ->groupBy('account')
            ->orderByDesc('failures')->orderByDesc('new_devices')->orderByDesc('last_at')
            ->limit(200)->get();
    }

    public function view($id)
    {
        $found = $this->filteredById($id);
        $this->selectedId = $found?->id;
        $this->modal = (bool) $found;
    }

    private function filteredById($id): ?LoginHistory
    {
        return LoginHistory::when(! $this->isAdmin() || $this->own, fn ($q) => $q->where('user_id', auth()->id()))->find($id);
    }

    /** Sign a session out. It takes effect on that device's next request. */
    public function endSession($id)
    {
        $history = $this->filteredById($id);
        if (! $history || ! $history->isOpen()) {
            return;
        }
        if ($history->id === app(SessionTracker::class)->current()?->id) {
            $this->error('That is the session you are using now. Use Sign Out instead.');

            return;
        }
        app(SessionTracker::class)->end($history, 'forced');
        $this->success('That session has been signed out.');
    }

    public function export(): StreamedResponse
    {
        $query = $this->filtered()->orderByDesc('id')->limit(5000);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $safe = fn (array $row) => array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $row);
            fputcsv($out, ['Signed in', 'Name', 'Username', 'Typed', 'Result', 'Signed out', 'Duration', 'IP', 'Location', 'Latitude', 'Longitude',
                'Provider', 'Device', 'Browser', 'System', 'Model', 'Screen', 'Time zone', 'Language', 'Device id', 'Fingerprint', 'New device', 'New place']);
            foreach ($query->cursor() as $h) {
                fputcsv($out, $safe([SessionTracker::local($h->login_at), $h->user_name, $h->username, $h->identifier, $h->stateLabel(),
                    SessionTracker::local($h->logout_at), SessionTracker::duration($h->durationSeconds()), $h->ip, $h->locationLabel(),
                    $h->latitude, $h->longitude, $h->isp, $h->device_type, $h->browser, $h->os, $h->device_model,
                    $h->device_details['screen'] ?? '', $h->device_details['timezone'] ?? '', $h->device_details['language'] ?? '',
                    $h->device_id, $h->fingerprint, $h->new_device ? 'Yes' : '', $h->new_location ? 'Yes' : '']));
            }
            fclose($out);
        }, 'login-history-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render()
    {
        $selected = $this->selectedId ? $this->filteredById($this->selectedId) : null;

        return view('livewire.admin.loginhistories', [
            'rows' => $this->tab === 'signins' ? $this->filtered()->orderByDesc('id')->paginate(25) : null,
            'patterns' => $this->tab === 'patterns' && ! $this->own ? $this->patterns() : null,
            'selected' => $selected,
            'visits' => $selected ? $selected->visits()->orderBy('started_at')->orderBy('id')->limit(300)->get() : collect(),
            'changes' => $selected && ! $this->own ? AuditLog::where('login_history_id', $selected->id)->orderByDesc('id')->limit(100)->get() : collect(),
            'currentId' => app(SessionTracker::class)->current()?->id,
        ]);
    }
}
