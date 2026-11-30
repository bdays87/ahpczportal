<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />

    <x-card class="mt-5 border-2 border-gray-200" title="{{ $institution->tradename }}" subtitle="{{ collect([$institution->registration_no, $institution->city, $institution->province])->filter()->implode(' | ') }}">
        <x-slot:menu>
            <x-button label="Back to institutions" icon="o-arrow-left" class="btn-sm btn-outline" link="{{ route('datamanagement.index') }}" />
        </x-slot:menu>
    </x-card>

    <livewire:admin.components.practitionermachines :institution_id="$institution->id" :key="'institution-machines-'.$institution->id" />
</div>
