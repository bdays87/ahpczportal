<?php

namespace App\Models;

use App\Services\Tracking\Location;
use Illuminate\Database\Eloquent\Model;

class LoginHistory extends Model
{
    public $timestamps = false;

    protected $casts = [
        'login_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'logout_at' => 'datetime',
        'new_device' => 'boolean',
        'new_location' => 'boolean',
        'device_details' => 'array',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function visits()
    {
        return $this->hasMany(PageVisit::class);
    }

    /** Still signed in: not closed, and active within the idle limit. */
    public function isOpen(): bool
    {
        if ($this->status !== 'success' || $this->logout_at) {
            return false;
        }
        $minutes = config('tracking.idle_minutes') ?: (int) config('session.lifetime');

        return $this->last_activity_at !== null && $this->last_activity_at->gt(now()->subMinutes($minutes + 1));
    }

    public function stateLabel(): string
    {
        return match (true) {
            $this->status === 'failed' => 'Failed sign-in',
            $this->status === 'blocked' => 'Blocked (too many attempts)',
            $this->logout_reason === 'idle' => 'Signed out: inactive',
            $this->logout_reason === 'forced' => 'Signed out by another session',
            $this->logout_at !== null => 'Signed out',
            $this->isOpen() => 'Signed in now',
            default => 'Ended without sign-out',
        };
    }

    /** Seconds between signing in and the sign-out (or the last activity seen). */
    public function durationSeconds(): int
    {
        $end = $this->logout_at ?? $this->last_activity_at;

        return $this->status === 'success' && $end ? max(0, $end->getTimestamp() - $this->login_at->getTimestamp()) : 0;
    }

    public function locationLabel(): string
    {
        $place = collect([$this->city, $this->region, $this->country])->filter()->unique()->implode(', ');
        $point = $this->latitude !== null ? number_format($this->latitude, 5).', '.number_format($this->longitude, 5) : '';

        if ($place) {
            return $place.($point && $this->location_source === 'browser' ? ' ('.$point.')' : '');
        }

        return $point ?: (Location::isPrivate($this->ip) ? 'Local / office network' : 'Not known');
    }

    public function mapUrl(): ?string
    {
        return $this->latitude !== null ? 'https://www.google.com/maps?q='.$this->latitude.','.$this->longitude : null;
    }

    public function deviceLabel(): string
    {
        return collect([$this->device_type, $this->device_model, $this->os, $this->browser])->filter()->implode(' · ') ?: 'Unknown device';
    }
}
