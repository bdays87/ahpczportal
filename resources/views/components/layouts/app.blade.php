<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="lofi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' - '.config('app.name') : config('app.name') }}</title>

    {{-- Apply the chosen theme before the page is drawn, and again after each page change --}}
    <script>
        (function () {
            const apply = () => {
                let theme = null;
                try { theme = (localStorage.getItem('mary-theme') || '').replaceAll('"', ''); } catch (e) {}
                // Light until the person chooses dark; saved so the toggle button agrees
                if (!theme) {
                    theme = 'lofi';
                    try { localStorage.setItem('mary-theme', '"lofi"'); localStorage.setItem('mary-class', '"lofi"'); } catch (e) {}
                }
                document.documentElement.setAttribute('data-theme', theme);
                document.documentElement.classList.toggle('dark', theme === 'dark');
            };
            apply();
            if (!window.__themeHooked) { window.__themeHooked = true; document.addEventListener('livewire:navigated', apply); }
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {!! PwaKit::head() !!}
</head>
<body class="min-h-screen font-sans antialiased bg-white">
   {{-- MAIN --}}
   <x-main full-width>
   @php
       $hasPendingApproval = \App\Models\Customerhistoricaldata::where('user_id', auth()->id())
           ->where('status', 'PENDING')
           ->exists();
   @endphp
   @if(!$hasPendingApproval)
       @if(auth()->user()->accounttype_id == 1)
        <x-slot:sidebar drawer="main-drawer" collapsible class="bg-base-200 text-gray-500 border border-r-gray-200">
            <livewire:components.sidebar />
        </x-slot:sidebar>
        @else
        <x-slot:sidebar drawer="main-drawer" collapsible class="bg-base-200 border-r border-base-300">
            <livewire:components.defaultsidebar />
        </x-slot:sidebar>
        @endif
   @endif
    <x-slot:content>
        <livewire:components.topbar />
        {{ $slot }}
    </x-slot:content>
</x-main>

{{--  TOAST area --}}
<x-toast />
{!! PwaKit::scripts() !!}

    @include('partials.activity-tracker')
    @include('partials.export-menu')
</body>
</html>
