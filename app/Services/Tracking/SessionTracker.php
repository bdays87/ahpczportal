<?php

namespace App\Services\Tracking;

use App\Audit\AuditContext;
use App\Models\LoginHistory;
use App\Models\PageVisit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Keeps the login history: one row per sign-in, closed on sign-out. Tracking must never stop anyone
 * signing in or working, so every write is guarded and failures are only logged.
 */
class SessionTracker
{
    public const SESSION_KEY = 'login_history_id';

    public const DEVICE_COOKIE = 'device_id';

    /** A stored UTC time in the zone people read it in. */
    public static function local(?\DateTimeInterface $time, string $format = 'd M Y H:i:s'): string
    {
        return $time ? Carbon::instance($time)->setTimezone(config('tracking.timezone'))->format($format) : '';
    }

    /** A date picked on screen (local) as the UTC start or end of that day. */
    public static function dayBound(string $date, bool $end = false): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }
        $day = Carbon::parse($date, config('tracking.timezone'));

        return ($end ? $day->endOfDay() : $day->startOfDay())->setTimezone(config('app.timezone'));
    }

    public static function duration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.'s';
        }
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $hours ? $hours.'h '.$minutes.'m' : $minutes.'m '.($seconds % 60).'s';
    }

    public function idleSeconds(): int
    {
        return max(0, (int) config('tracking.idle_minutes')) * 60;
    }

    /** The history row of this browser session. */
    public function current(): ?LoginHistory
    {
        try {
            $request = request();
            if (! ($id = session()->get(self::SESSION_KEY))) {
                return null;
            }
            $cached = $request->attributes->get('login_history');
            if ($cached && $cached->id === (int) $id) {
                return $cached;
            }
            $history = LoginHistory::find($id);
            $request->attributes->set('login_history', $history);

            return $history;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function start($user): ?LoginHistory
    {
        try {
            $request = request();
            $device = $request->cookie(self::DEVICE_COOKIE);
            if (! is_string($device) || ! Str::isUuid($device)) {
                $device = (string) Str::uuid();
            }
            Cookie::queue(self::DEVICE_COOKIE, $device, 60 * 24 * 730);

            $earlier = LoginHistory::where('user_id', $user->id)->where('status', 'success');
            $newDevice = (clone $earlier)->exists() && ! (clone $earlier)->where('device_id', $device)->exists();

            $history = LoginHistory::create($this->details($user, $request->attributes->get('login_identifier')) + [
                'status' => 'success', 'device_id' => $device, 'new_device' => $newDevice,
                'last_activity_at' => now(),
            ]);

            session()->put(self::SESSION_KEY, $history->id);
            $request->attributes->set('login_history', $history);
            $this->locate($history);

            return $history;
        } catch (\Throwable $e) {
            Log::error('Login history could not be written: '.$e->getMessage());

            return null;
        }
    }

    /** A sign-in that did not happen. The password is never recorded. */
    public function failed(?string $identifier, $user = null, string $status = 'failed'): void
    {
        try {
            $device = request()->cookie(self::DEVICE_COOKIE);
            $history = LoginHistory::create($this->details($user, $identifier) + [
                'status' => $status, 'device_id' => is_string($device) && Str::isUuid($device) ? $device : null,
            ]);
            $this->locate($history);
        } catch (\Throwable $e) {
            Log::error('Failed sign-in could not be written: '.$e->getMessage());
        }
    }

    public function end(?LoginHistory $history, string $reason): void
    {
        if (! $history || $history->logout_at) {
            return;
        }
        try {
            $history->forceFill(['logout_at' => now(), 'logout_reason' => $reason])->save();
        } catch (\Throwable $e) {
            Log::error('Sign-out could not be written: '.$e->getMessage());
        }
    }

    public function touch(LoginHistory $history): void
    {
        if (! $history->last_activity_at || $history->last_activity_at->lt(now()->subSeconds(10))) {
            $history->forceFill(['last_activity_at' => now()])->save();
        }
    }

    /** Add to the time spent on a page. Called by the browser about every 30 seconds and on each page change. */
    public function visit(LoginHistory $history, string $url, ?string $title, bool $counting): void
    {
        $url = mb_substr($url, 0, 500);
        $title = $this->screenName($url, $title);
        $last = PageVisit::where('login_history_id', $history->id)->orderByDesc('last_seen_at')->orderByDesc('id')->first();

        if ($last && $last->url === $url && $last->last_seen_at->gt(now()->subMinutes(3))) {
            $seconds = $counting ? min(90, max(0, now()->getTimestamp() - $last->last_seen_at->getTimestamp())) : 0;
            $last->forceFill(['last_seen_at' => now(), 'active_seconds' => $last->active_seconds + $seconds,
                'title' => $title ? mb_substr($title, 0, 190) : $last->title])->save();

            return;
        }

        // Moving on: the time since the last report was spent on the previous page
        if ($last && $counting && $last->last_seen_at->gt(now()->subSeconds(90))) {
            $last->forceFill(['active_seconds' => $last->active_seconds + now()->getTimestamp() - $last->last_seen_at->getTimestamp(),
                'last_seen_at' => now()])->save();
        }

        PageVisit::create(['login_history_id' => $history->id, 'user_id' => $history->user_id, 'url' => $url,
            'title' => $title ? mb_substr($title, 0, 190) : null, 'started_at' => now(), 'last_seen_at' => now(), 'ip' => request()->ip()]);
    }

    /** The menu name of a page; most pages share one browser title, which says nothing. */
    private function screenName(string $url, ?string $title): ?string
    {
        if ($title && trim($title) !== config('app.name')) {
            return $title;
        }
        try {
            $path = strtok($url, '?');
            $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create($path))->getName();
            $menu = $route ? \Illuminate\Support\Facades\DB::table('submodules')->where('url', $route)->value('name') : null;

            return $menu ?: \Illuminate\Support\Str::headline(str_replace('.index', '', $route ?: trim($path, '/')));
        } catch (\Throwable $e) {
            return $title;
        }
    }

    private function details($user, ?string $identifier): array
    {
        $request = request();
        $actor = $user ? AuditContext::actor($user) : ['user_id' => null, 'username' => $identifier, 'user_name' => null];
        $agent = mb_substr((string) $request->userAgent(), 0, 500);

        return [
            'user_id' => $actor['user_id'],
            'identifier' => $identifier ? mb_substr($identifier, 0, 190) : null,
            'username' => $actor['username'] ? mb_substr($actor['username'], 0, 120) : null,
            'user_name' => $actor['user_name'],
            'login_at' => now(),
            'ip' => $request->ip(),
            'forwarded_for' => mb_substr((string) $request->header('X-Forwarded-For'), 0, 255) ?: null,
            'user_agent' => $agent,
        ] + Device::parse($agent);
    }

    /** Look the address up after the page has been sent, so signing in is never slowed down. */
    private function locate(LoginHistory $history): void
    {
        if (! config('tracking.geoip_url')) {
            return;
        }
        app()->terminating(function () use ($history) {
            try {
                $found = Location::lookup($history->ip);
                $history->refresh();
                if (! $found) {
                    return;
                }
                // A position from the person's own browser is more exact, so it is kept
                if ($history->location_source === 'browser') {
                    unset($found['latitude'], $found['longitude']);
                } else {
                    $found['location_source'] = 'ip';
                }
                $earlier = LoginHistory::where('user_id', $history->user_id)->where('status', 'success')
                    ->where('id', '<', $history->id)->whereNotNull('country');
                $found['new_location'] = $history->user_id && (clone $earlier)->exists()
                    && ! (clone $earlier)->where('country', $found['country'])->where('city', $found['city'])->exists();
                $history->forceFill($found)->save();
            } catch (\Throwable $e) {
                Log::warning('Location could not be saved: '.$e->getMessage());
            }
        });
    }
}
