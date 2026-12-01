<div>
    <x-breadcrumbs :items="$breadcrumbs"    class="bg-base-300 p-3 rounded-box mt-2" />
    @if(auth()->user()->customer?->customer)
        <livewire:admin.components.customerstatements :customer="auth()->user()->customer->customer" />
        <livewire:admin.components.sagestatement :customer="auth()->user()->customer->customer" />
    @else
        <x-alert class="alert-info mt-4" icon="o-information-circle"
            title="This page shows a practitioner's own records. Your account is not linked to a practitioner." />
    @endif
</div>
