<x-modal wire:model="generatemodal" title="Generate registration number" subtitle="{{ $generate_for }}" separator>
    <div class="space-y-3">
        <x-checkbox label="Put the profession prefix in front" wire:model.live="generate_prefix" />
        @if($generate_prefix)
            <x-input label="Prefix" wire:model.live.debounce.300ms="generate_prefixtext" placeholder="e.g. CS or CS-"
                hint="Write it the way it should appear, including any space or dash. This does not change the profession's saved prefix." />
        @endif
        <x-input label="Registration number" wire:model="generate_number" placeholder="Leave empty to take the next number"
            hint="You can change it before saving. It must not belong to anyone else." />
    </div>
    <x-slot:actions>
        <x-button label="Cancel" @click="$wire.generatemodal = false" />
        <x-button label="Generate" icon="o-check" class="btn-primary" wire:click="generatenumber" spinner="generatenumber" />
    </x-slot:actions>
</x-modal>
