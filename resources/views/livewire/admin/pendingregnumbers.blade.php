<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />

    <x-card title="Waiting for a registration number ({{ $rows->total() }})" subtitle="Approved practitioners whose number has not been generated yet. Latest first." separator class="mt-5 border-2 border-gray-200">
        <x-slot:menu>
            <x-input placeholder="Search name, customer number or profession" wire:model.live.debounce.400ms="search" icon="o-magnifying-glass" />
        </x-slot:menu>

        <div class="overflow-x-auto">
            <table class="table table-zebra">
                <thead>
                    <tr><th>Practitioner</th><th>Customer no.</th><th>Profession</th><th>Type</th><th>Registration approved</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr wire:key="pending-{{ $row->id }}">
                            <td>
                                @if($row->customer)
                                    <a class="link link-primary" href="{{ route('customers.show', $row->customer->uuid) }}" wire:navigate>{{ $row->customer->name }} {{ $row->customer->surname }}</a>
                                @endif
                            </td>
                            <td>{{ $row->customer?->regnumber ?: '—' }}</td>
                            <td>{{ $row->profession?->name }}</td>
                            <td>{{ $row->customertype?->name }}</td>
                            <td class="whitespace-nowrap">{{ $row->registration?->registrationdate ? \Illuminate\Support\Carbon::parse($row->registration->registrationdate)->format('d M Y') : '—' }}</td>
                            <td class="text-right">
                                @if(\App\Livewire\Admin\Pendingregnumbers::maygenerate())
                                    <x-button label="Generate number" icon="o-hashtag" class="btn-sm btn-primary" wire:click="opengenerate({{ $row->id }})" />
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-gray-500 p-5">Nobody is waiting for a registration number.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $rows->links() }}</div>
    </x-card>

    @include('livewire.admin.partials.generateregnumber')
</div>
