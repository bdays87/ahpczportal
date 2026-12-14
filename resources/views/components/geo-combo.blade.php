@props(['errorKey' => null, 'label' => null, 'model', 'items', 'disabled' => 'false', 'placeholder' => 'Select', 'after' => '', 'clearable' => false])
{{-- Searchable dropdown that runs entirely in the browser. Lives inside an <x-geo-picker> scope. --}}
<div class="fieldset py-0 relative" x-data="{ open: false, q: '' }"
     x-on:click.outside="open = false" x-on:keydown.escape="open = false">
    @if($label)<label class="fieldset-legend mb-0.5">{{ $label }}</label>@endif
    <button type="button" class="select w-full text-left disabled:opacity-50 disabled:cursor-not-allowed @if($errorKey) @error($errorKey) border-error @enderror @endif"
            x-bind:disabled="{{ $disabled }}"
            x-on:click="open = !open; q = ''; $nextTick(() => $refs.search && $refs.search.focus())">
        <span class="truncate"
              x-text="({{ $items }}.find(o => String(o.id) === String({{ $model }})) || {}).name || @js($placeholder)"></span>
    </button>
    <div x-show="open" x-cloak x-transition.opacity class="absolute left-0 right-0 top-full z-50 mt-1 rounded-box border border-base-300 bg-base-100 shadow-lg">
        <div class="p-2">
            <input x-ref="search" type="text" x-model="q" placeholder="Type to search…" autocomplete="off"
                   class="input input-sm w-full"
                   x-on:keydown.enter.prevent="
                       const f = {{ $items }}.filter(o => o.name.toLowerCase().includes(q.toLowerCase()))[0];
                       if (f) { {{ $model }} = f.id; open = false; {{ $after }} }">
        </div>
        <ul class="max-h-56 overflow-y-auto pb-1">
            @if($clearable)
                <li><button type="button" class="w-full px-3 py-1.5 text-left text-sm text-gray-500 hover:bg-base-200"
                            x-on:click="{{ $model }} = null; open = false; {{ $after }}">{{ $placeholder }}</button></li>
            @endif
            <template x-for="o in {{ $items }}.filter(o => o.name.toLowerCase().includes(q.toLowerCase())).slice(0, 150)" :key="o.id">
                <li><button type="button" class="w-full px-3 py-1.5 text-left text-sm hover:bg-base-200"
                            x-bind:class="String(o.id) === String({{ $model }}) ? 'bg-base-200 font-semibold' : ''"
                            x-on:click="{{ $model }} = o.id; open = false; {{ $after }}" x-text="o.name"></button></li>
            </template>
            <li x-show="{{ $items }}.filter(o => o.name.toLowerCase().includes(q.toLowerCase())).length === 0"
                class="px-3 py-2 text-sm text-gray-500">No match</li>
        </ul>
    </div>
    @if($errorKey)@error($errorKey)<div class="text-error text-sm mt-1">{{ $message }}</div>@enderror@endif
</div>
