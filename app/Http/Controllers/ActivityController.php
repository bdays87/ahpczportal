<?php

namespace App\Http\Controllers;

use App\Services\Tracking\Device;
use App\Services\Tracking\SessionTracker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** What the page script reports: activity, time on the page, device details and position. */
class ActivityController extends Controller
{
    public function __construct(private SessionTracker $tracker) {}

    public function ping(Request $request)
    {
        $history = Auth::guard('web')->check() ? $this->tracker->current() : null;
        if (! $history) {
            return response()->json(['signed_out' => true], 401);
        }

        $data = $request->validate([
            'active' => 'boolean',
            'counting' => 'boolean',
            'url' => 'required|string|max:2000',
            'title' => 'nullable|string|max:300',
            'device' => 'nullable|array',
            'device.*' => 'nullable|max:200',
            'location' => 'nullable|array',
            'location.latitude' => 'required_with:location|numeric|between:-90,90',
            'location.longitude' => 'required_with:location|numeric|between:-180,180',
            'location.accuracy' => 'nullable|numeric|min:0',
        ]);

        if (! empty($data['active'])) {
            $this->tracker->touch($history);
        }

        if (! empty($data['device']) && $history->device_details === null) {
            $details = array_intersect_key($data['device'], array_flip(['screen', 'window', 'timezone', 'language', 'platform',
                'platformVersion', 'model', 'processors', 'memory', 'touch', 'connection']));
            $history->forceFill(array_merge(Device::parse($history->user_agent, $details), [
                'device_details' => $details,
                // The same machine and settings give the same value, even after cookies are cleared
                'fingerprint' => sha1($history->user_agent.'|'.collect($details)->only(['screen', 'timezone', 'language', 'platform', 'processors', 'memory', 'model'])->toJson()),
            ]))->save();
        }

        if (config('tracking.browser_location') && ! empty($data['location']) && $history->location_source !== 'browser') {
            $history->forceFill([
                'latitude' => $data['location']['latitude'], 'longitude' => $data['location']['longitude'],
                'accuracy' => isset($data['location']['accuracy']) ? (int) min($data['location']['accuracy'], 4000000000) : null,
                'location_source' => 'browser',
            ])->save();
        }

        $this->tracker->visit($history, $data['url'], $data['title'] ?? null, ! empty($data['counting']));

        $limit = $this->tracker->idleSeconds();

        return response()->json([
            'idle_in' => $limit ? max(0, $limit - (now()->getTimestamp() - $history->last_activity_at->getTimestamp())) : null,
        ]);
    }

    /** Sign out, because the countdown ran out. */
    public function idle(Request $request)
    {
        if (Auth::guard('web')->check()) {
            $request->attributes->set('logout_reason', 'idle');
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['signed_out' => true]);
    }
}
