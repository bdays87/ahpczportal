<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />

    <x-card title="Import and export" subtitle="Download any list as PDF, Excel, CSV or text. Setup lists can also be imported." separator class="mt-5 border border-base-300">
        <x-slot:menu>
            <x-input wire:model.live.debounce.300ms="search" placeholder="Search lists" icon="o-magnifying-glass" />
        </x-slot:menu>

        <div class="overflow-x-auto">
            <table class="table table-sm table-zebra">
                <thead><tr><th>List</th><th>Export all records</th><th>Import</th></tr></thead>
                <tbody>
                    @forelse($datasets as $key => $d)
                        <tr wire:key="list-{{ $key }}">
                            <td class="font-medium">{{ $d['title'] }}</td>
                            <td class="whitespace-nowrap">
                                @foreach(array_keys(\App\Support\Export\TableFile::FORMATS) as $f)
                                    <a href="{{ route('export.data', [$key, $f]) }}" class="btn btn-xs btn-outline">{{ strtoupper($f) }}</a>
                                @endforeach
                            </td>
                            <td class="whitespace-nowrap">
                                @if(isset($d['model']))
                                    @can('dataexchange.modify')
                                        <a href="{{ route('export.template', [$key, 'xlsx']) }}" class="btn btn-xs btn-ghost">Template</a>
                                        <x-button label="Import" icon="o-arrow-up-tray" class="btn-xs btn-primary" wire:click="openimport('{{ $key }}')" />
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center opacity-60">No lists found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <p class="text-sm opacity-70 mt-3">Customers, professions of customers, registrations, applications and CPD points are imported on
            <a href="{{ route('datamanagement.index') }}" class="link">Data management</a>. Money records are export only.</p>
    </x-card>

    <x-modal wire:model="importmodal" title="Import {{ $importkey ? \App\Support\Export\Datasets::all()[$importkey]['title'] : '' }}" separator>
        <x-form wire:submit="import">
            <x-file label="Excel, CSV or tab-separated text file" wire:model="file" accept=".xlsx,.xls,.csv,.txt" />
            <p class="text-sm opacity-70">Rows that already exist are updated, new ones are added. Nothing is deleted.</p>
            @if($result)
                <x-alert class="alert-info text-sm" title="{{ $result['created'] }} added, {{ $result['updated'] }} updated, {{ $result['unchanged'] }} unchanged, {{ count($result['errors']) }} problem(s)." />
                @foreach(array_slice($result['errors'], 0, 20) as $problem)
                    <div class="text-sm text-error">{{ $problem }}</div>
                @endforeach
            @endif
            <x-slot:actions>
                <x-button label="Close" @click="$wire.importmodal = false" />
                <x-button label="Import" type="submit" class="btn-primary" spinner="import" />
            </x-slot:actions>
        </x-form>
    </x-modal>
</div>
