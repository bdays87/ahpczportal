<?php

namespace App\Livewire\Auth;

use App\Audit\AuditWriter;
use App\Services\LoginResolver;
use App\Services\Tracking\SessionTracker;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;

class Login extends Component
{
    public $redirectRoute = 'dashboard';

    /** Username, registration number or email */
    public $identifier;

    public $password;

    public $remember;

    public $error = '';

    public function mount()
    {
        $this->error = match (request()->query('signedout')) {
            'idle' => 'You were signed out because there was no activity for a while. Please sign in again.',
            'forced' => 'This session was ended. If that was not you, change your password.',
            default => '',
        };

        if (Auth::check()) {
            return $this->redirect(route($this->redirectRoute));
        }
    }

    public function login()
    {
        $this->validate([
            'identifier' => 'required|string|max:120',
            'password' => 'required',
        ]);

        $identifier = trim($this->identifier);
        request()->attributes->set('login_identifier', $identifier);

        // Registration numbers are easy to guess, so slow down repeated wrong passwords
        $throttle = 'login:'.strtolower($identifier).'|'.request()->ip();
        if (RateLimiter::tooManyAttempts($throttle, 5)) {
            app(SessionTracker::class)->failed($identifier, null, 'blocked');
            $this->error = 'Too many attempts. Please wait '.RateLimiter::availableIn($throttle).' seconds and try again.';

            return;
        }

        $user = app(LoginResolver::class)->resolve($identifier);

        // "Remember me" would get round the inactivity sign-out, so it only applies when that is off
        $remember = $this->remember && ! app(SessionTracker::class)->idleSeconds();

        if ($user && Auth::attempt(['id' => $user->id, 'password' => $this->password], $remember)) {
            RateLimiter::clear($throttle);

            return $this->redirect(route($this->redirectRoute));
        }

        RateLimiter::hit($throttle, 60);

        if (! $user) {
            app(SessionTracker::class)->failed($identifier);
            AuditWriter::event('login_failed', 'Failed sign-in for: '.$identifier.' (no such user)');
        }

        $this->error = 'Invalid credentials';
    }

    #[Layout('components.layouts.plain')]
    public function render()
    {
        return view('livewire.auth.login');
    }
}
