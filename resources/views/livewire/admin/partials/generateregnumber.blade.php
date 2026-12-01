<x-modal wire:model="generatemodal" title="Generate registration number" subtitle="{{ $generate_for }}" separator>
    <div class="space-y-3">
        <x-radio label="How should it look?" wire:model.live="generate_position" option-value="id" option-label="name"
            :options="[['id' => 'none', 'name' => 'Number only'], ['id' => 'prefix', 'name' => 'Letters in front'], ['id' => 'suffix', 'name' => 'Letters at the end']]" />
        @if($generate_position !== 'none')
            <x-input label="{{ $generate_position === 'prefix' ? 'Prefix' : 'Suffix' }}" wire:model.live.debounce.300ms="generate_letters"
                placeholder="{{ $generate_position === 'prefix' ? 'e.g. CS or CS-' : 'e.g. E, giving 528197E' }}"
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
