<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />
    <x-card title="Certificate downloads" subtitle="Each certificate can be downloaded a set number of times. After that the practitioner pays a reprint fee, like the fee for a lost paper certificate. Staff are never limited." separator class="mt-3 border-2 border-gray-200">
        <x-form wire:submit="save">
            <x-toggle label="Limit downloads" wire:model="limit_enabled" hint="Turn off to let practitioners download as often as they like." />
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-input label="Free downloads: registration certificate" type="number" min="0" wire:model="free_downloads_registration" />
                <x-input label="Free downloads: practising certificate" type="number" min="0" wire:model="free_downloads_practising" />
                <x-input label="Reprint fee: registration certificate" type="number" step="0.01" min="0" wire:model="reprint_fee_registration" />
                <x-input label="Reprint fee: practising certificate" type="number" step="0.01" min="0" wire:model="reprint_fee_practising" />
                <x-input label="Downloads given for each reprint fee paid" type="number" min="1" wire:model="extra_downloads" />
                <x-select label="Fee currency" wire:model="currency_id" :options="$currencies" option-label="name" option-value="id" />
            </div>
            @can('certificatesettings.modify')
                <x-slot:actions><x-button label="Save" icon="o-check" class="btn-primary" type="submit" spinner="save" /></x-slot:actions>
            @endcan
        </x-form>
    </x-card>
</div>
