@if ($notices->isNotEmpty())
    <style>
        @keyframes notice-glow { 0%,100% { box-shadow:0 0 0 0 rgba(220,38,38,.55); } 50% { box-shadow:0 0 0 12px rgba(220,38,38,0); } }
        @keyframes notice-ring { 0%,80%,100% { transform:rotate(0); } 84%,92% { transform:rotate(-16deg); } 88%,96% { transform:rotate(16deg); } }
        .notice-glow { animation:notice-glow 1.8s infinite; }
        .notice-ring { display:inline-block; animation:notice-ring 3s infinite; }
        @media (prefers-reduced-motion: reduce) { .notice-glow, .notice-ring { animation:none; } }
    </style>

    {{-- Opens by itself once per visit; the strip below opens it again --}}
    <div x-data="{ open: false, key: 'notices-seen-{{ $notices->map(fn ($n) => $n->id.'.'.$n->updated_at?->timestamp)->implode('-') }}',
                   init() { try { this.open = ! sessionStorage.getItem(this.key) } catch (e) { this.open = true } },
                   close() { this.open = false; try { sessionStorage.setItem(this.key, '1') } catch (e) {} } }"
         x-on:keydown.escape.window="close()">

        <section style="background:linear-gradient(90deg,#fde047,#fbbf24);border-bottom:4px solid #dc2626;padding:14px 16px;">
            <div style="max-width:960px;margin:0 auto;display:flex;flex-direction:column;gap:10px;">
                @foreach ($notices as $notice)
                    <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;justify-content:center;">
                        <span class="notice-ring" style="font-size:30px;" aria-hidden="true">&#128226;</span>
                        <img src="{{ $notice->imageUrl() }}" alt="" x-on:click="open = true" style="width:64px;height:64px;object-fit:cover;border-radius:10px;border:3px solid #fff;cursor:pointer;">
                        <div style="flex:1;min-width:200px;text-align:left;">
                            <span style="display:inline-block;background:#dc2626;color:#fff;font-size:11px;font-weight:800;letter-spacing:1px;text-transform:uppercase;padding:2px 10px;border-radius:50px;">Important notice</span>
                            <div style="font-size:18px;font-weight:800;color:#0f172a;">{{ $notice->title }}</div>
                        </div>
                        <button type="button" class="notice-glow" x-on:click="open = true" style="background:#dc2626;color:#fff;font-weight:800;font-size:14px;padding:11px 24px;border-radius:50px;border:0;cursor:pointer;">
                            Read notice &#8594;
                        </button>
                    </div>
                @endforeach
            </div>
        </section>

        <div x-show="open" style="display:none;">
            <div x-on:click.self="close()" role="dialog" aria-modal="true" aria-label="Important notice"
                 style="position:fixed;inset:0;z-index:10000;background:rgba(15,23,42,.78);display:flex;align-items:center;justify-content:center;padding:16px;">
                <div style="background:#fff;border-radius:18px;max-width:640px;width:100%;max-height:92vh;overflow-y:auto;border-top:8px solid #dc2626;">
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:12px 18px;position:sticky;top:0;background:#fff;">
                        <strong style="color:#dc2626;text-transform:uppercase;letter-spacing:1px;">&#128226; Important notice</strong>
                        <button type="button" x-on:click="close()" aria-label="Close" style="font-size:28px;line-height:1;background:none;border:0;cursor:pointer;color:#334155;">&times;</button>
                    </div>
                    @foreach ($notices as $notice)
                        <div style="padding:0 18px 22px;">
                            <h2 style="font-size:22px;font-weight:800;color:#0f172a;margin:0 0 8px;">{{ $notice->title }}</h2>
                            @if ($notice->message)
                                <p style="color:#334155;line-height:1.6;margin:0 0 12px;white-space:pre-line;">{{ $notice->message }}</p>
                            @endif
                            <a href="{{ $notice->imageUrl() }}" target="_blank" rel="noopener" title="Open full size">
                                <img src="{{ $notice->imageUrl() }}" alt="{{ $notice->title }}" style="display:block;width:100%;height:auto;border-radius:10px;">
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
@endif
