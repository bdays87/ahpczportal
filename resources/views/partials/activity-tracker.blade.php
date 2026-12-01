@auth
@php
    $trackerHistory = app(\App\Services\Tracking\SessionTracker::class)->current();
    $trackerSettings = [
        'history' => $trackerHistory?->id,
        'idle' => max(0, (int) config('tracking.idle_minutes')) * 60,
        'warning' => (int) config('tracking.idle_warning_seconds'),
        'location' => (bool) config('tracking.browser_location') && $trackerHistory && $trackerHistory->location_source !== 'browser',
        'device' => $trackerHistory && $trackerHistory->device_details === null,
        'ping' => route('activity.ping'),
        'logout' => route('activity.idle'),
        'login' => route('login', ['signedout' => 'idle']),
    ];
@endphp
<div id="idle-warning" data-settings="{{ json_encode($trackerSettings) }}"
    style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,.55); align-items:center; justify-content:center; padding:16px;">
    <div style="background:#fff; color:#1f2937; border-radius:12px; padding:24px; max-width:360px; text-align:center;">
        <div style="font-size:17px; font-weight:700;">Are you still there?</div>
        <p style="margin:10px 0 16px; font-size:14px;">For your security you will be signed out in <strong id="idle-countdown">60</strong> seconds.</p>
        <button type="button" id="idle-stay" class="btn btn-primary">Stay signed in</button>
    </div>
</div>
<script>
(function () {
    if (window.__activityTracker) { window.__activityTracker.pageChanged(); return; }

    const read = () => { const el = document.getElementById('idle-warning'); return el ? JSON.parse(el.dataset.settings) : null; };
    let settings = read();
    if (!settings) return;

    const store = {
        get: () => { try { return Number(localStorage.getItem('lastActivity')) || 0; } catch (e) { return 0; } },
        set: (v) => { try { localStorage.setItem('lastActivity', v); } catch (e) {} },
    };
    let local = Date.now(), lastReport = 0, location = null, device = null, leaving = false;
    store.set(local);
    const lastActivity = () => Math.max(local, store.get());
    const warningShown = () => document.getElementById('idle-warning')?.style.display === 'flex';

    function acted() {
        // Once the warning is up, only the button keeps the session
        if (warningShown()) return;
        if (Date.now() - local > 1000) { local = Date.now(); store.set(local); }
    }
    ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'wheel'].forEach((e) => document.addEventListener(e, acted, { passive: true, capture: true }));

    function toLogin() { if (!leaving) { leaving = true; window.location.href = settings.login; } }

    function post(url, body) {
        return fetch(url, {
            method: 'POST', credentials: 'same-origin', keepalive: true,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' },
            body: JSON.stringify(body),
        });
    }

    function report() {
        const now = Date.now();
        const body = {
            active: lastActivity() > lastReport,
            counting: document.visibilityState === 'visible' && now - lastActivity() < 120000,
            url: window.location.pathname + window.location.search,
            title: document.title,
        };
        if (device) body.device = device;
        if (location) body.location = location;
        lastReport = now;
        post(settings.ping, body).then((r) => {
            if (r.status === 401 || r.status === 419) { toLogin(); return; }
            if (r.ok) { device = null; location = null; }
        }).catch(() => {});
    }

    async function collectDevice() {
        const d = {
            screen: screen.width + 'x' + screen.height + ' @' + (window.devicePixelRatio || 1),
            window: window.innerWidth + 'x' + window.innerHeight,
            timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
            language: navigator.language, platform: navigator.userAgentData?.platform || navigator.platform,
            processors: navigator.hardwareConcurrency || null, memory: navigator.deviceMemory || null,
            touch: navigator.maxTouchPoints || 0, connection: navigator.connection?.effectiveType || null,
        };
        try {
            const hints = await navigator.userAgentData?.getHighEntropyValues(['model', 'platformVersion']);
            if (hints) { d.model = hints.model || null; d.platformVersion = hints.platformVersion || null; }
        } catch (e) {}
        return d;
    }

    function askLocation() {
        if (!settings.location || !navigator.geolocation) return;
        const asked = 'locationAsked' + settings.history;
        try { if (sessionStorage.getItem(asked)) return; sessionStorage.setItem(asked, '1'); } catch (e) {}
        navigator.geolocation.getCurrentPosition((p) => {
            location = { latitude: p.coords.latitude, longitude: p.coords.longitude, accuracy: Math.round(p.coords.accuracy) };
            report();
        }, () => {}, { enableHighAccuracy: true, timeout: 20000, maximumAge: 300000 });
    }

    function tick() {
        if (!settings.idle || leaving) return;
        const box = document.getElementById('idle-warning');
        if (!box) return;
        const left = Math.ceil(settings.idle - (Date.now() - lastActivity()) / 1000);
        if (left <= 0) {
            leaving = true;
            post(settings.logout, {}).finally(() => { window.location.href = settings.login; });
        } else if (left <= settings.warning) {
            box.style.display = 'flex';
            document.getElementById('idle-countdown').textContent = left;
        } else if (box.style.display !== 'none') {
            box.style.display = 'none'; // activity in another tab
        }
    }

    document.addEventListener('click', (e) => {
        if (e.target.id !== 'idle-stay') return;
        document.getElementById('idle-warning').style.display = 'none';
        local = Date.now(); store.set(local); report();
    });
    document.addEventListener('visibilitychange', () => { tick(); report(); });
    // Livewire shows its own box when the session is gone; go to sign-in instead
    const hook = () => window.Livewire?.hook('request', ({ fail }) => fail(({ status, preventDefault }) => {
        if (status === 419) { preventDefault(); toLogin(); }
    }));
    window.Livewire ? hook() : document.addEventListener('livewire:init', hook);

    async function pageChanged() {
        settings = read() || settings;
        if (settings.device) device = await collectDevice();
        report();
        askLocation();
    }

    window.__activityTracker = { pageChanged };
    setInterval(tick, 1000);
    setInterval(report, 30000);
    pageChanged();
})();
</script>
@endauth
