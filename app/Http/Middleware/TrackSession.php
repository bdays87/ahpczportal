<?php

namespace App\Http\Middleware;

use App\Services\Tracking\SessionTracker;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out users who have been inactive too long, or whose session was ended from the login history.
 * The browser also counts down, but this check holds even if its script does not run.
 */
class TrackSession
{
    public function __construct(private SessionTracker $tracker) {}

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        if (! $request->hasSession() || ! $guard->check()) {
            return $next($request);
        }

        $reason = null;
        try {
            $history = $this->tracker->current();
            if (! $history || (int) $history->user_id !== (int) $guard->id()) {
                // Signed in before tracking started, or the account changed
                $history = $this->tracker->start($guard->user());
            }

            if ($history) {
                $limit = $this->tracker->idleSeconds();
                if ($history->logout_at) {
                    $reason = $history->logout_reason ?: 'forced';
                } elseif ($limit && $guard->viaRemember()) {
                    // A "remember me" cookie must not get round the inactivity limit
                    $reason = 'idle';
                } elseif ($limit && $history->last_activity_at
                    && now()->getTimestamp() - $history->last_activity_at->getTimestamp() > $limit + (int) config('tracking.idle_warning_seconds')) {
                    $reason = 'idle';
                } elseif ($this->isUserActivity($request)) {
                    $this->tracker->touch($history);
                }
            }
        } catch (\Throwable $e) {
            Log::error('Session tracking failed: '.$e->getMessage());
        }

        if ($reason === null) {
            return $next($request);
        }

        return $this->signOut($request, $reason);
    }

    private function signOut(Request $request, string $reason): Response
    {
        $request->attributes->set('logout_reason', $reason);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->is('activity/*')) {
            return response()->json(['signed_out' => true], 401);
        }
        // Livewire treats 419 as "session over"; the page script then goes to the sign-in page
        if ($request->hasHeader('X-Livewire') || $request->expectsJson()) {
            return response('Signed out', 419);
        }

        return redirect()->route('login', ['signedout' => $reason]);
    }

    /** Pages that refresh themselves and the browser's own reports do not count as the person doing something. */
    private function isUserActivity(Request $request): bool
    {
        if ($request->is('activity/*')) {
            return false;
        }
        if (! $request->hasHeader('X-Livewire')) {
            return ! $request->ajax();
        }

        foreach ((array) $request->input('components', []) as $component) {
            if (! empty($component['updates'])) {
                return true;
            }
            foreach ($component['calls'] ?? [] as $call) {
                if (($call['method'] ?? '') !== '$refresh') {
                    return true;
                }
            }
        }

        return false;
    }
}
