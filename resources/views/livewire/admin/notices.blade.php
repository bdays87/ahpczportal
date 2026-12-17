<div>
    <x-breadcrumbs :items="$breadcrumbs" />

    <x-card title="Website notices" subtitle="Shown to every visitor on the landing page until the last day passes" separator class="mt-5 border-2 border-gray-200">
        <x-slot:menu>
            @can('notices.modify')
            <x-button label="Add notice" responsive icon="o-plus" class="btn-primary" wire:click="add" spinner />
            @endcan
        </x-slot:menu>

        @forelse ($notices as $notice)
            <div class="flex flex-col sm:flex-row gap-4 py-3 border-b border-gray-200" wire:key="notice-{{ $notice->id }}">
                <a href="{{ $notice->imageUrl() }}" target="_blank" rel="noopener">
                    <img src="{{ $notice->imageUrl() }}" alt="{{ $notice->title }}" style="width:110px;height:110px;object-fit:cover;border-radius:8px;">
                </a>
                <div class="flex-1">
                    <div class="font-bold">{{ $notice->title }}</div>
                    <div class="text-sm text-gray-500">Last day shown: {{ $notice->expires_on?->format('j F Y') }}</div>
                    <div class="mt-1">
                        @if (! $notice->is_active)
                            <x-badge value="Switched off" class="badge-warning" />
                        @elseif ($notice->expires_on?->lt(today()))
                            <x-badge value="Expired" class="badge-error" />
                        @else
                            <x-badge value="On the landing page" class="badge-success" />
                        @endif
                    </div>
                </div>
                @can('notices.modify')
                <div class="flex items-center gap-2">
                    <x-button icon="o-pencil" class="btn-sm btn-info btn-outline" tooltip="Edit" wire:click="edit({{ $notice->id }})" spinner />
                    <x-button icon="o-trash" class="btn-sm btn-error btn-outline" tooltip="Delete" wire:click="delete({{ $notice->id }})" wire:confirm="Delete this notice and its image?" spinner />
                </div>
                @endcan
            </div>
        @empty
            <x-alert class="alert-info" title="No notices yet." />
        @endforelse
    </x-card>

    <x-modal title="{{ $id ? 'Edit notice' : 'Add notice' }}" wire:model="modal" box-class="max-w-2xl">
        <div x-data="{ uploading: false }"
             x-on:livewire-upload-start="uploading = true"
             x-on:livewire-upload-finish="uploading = false"
             x-on:livewire-upload-error="uploading = false">
            <x-form wire:submit="save">
                <x-input label="Heading" wire:model="title" placeholder="e.g. Notice to all practitioners" />
                <x-textarea label="Short message (optional)" wire:model="message" rows="3" />
                <x-input type="file" label="Notice image" wire:model="image" accept="image/png,image/jpeg,image/webp"
                    hint="{{ $id ? 'Leave empty to keep the present image. ' : '' }}JPG, PNG or WEBP, up to 5MB" />
                <p x-show="uploading" class="text-sm text-blue-600">Uploading image, please wait...</p>
                <x-input type="date" label="Last day shown" wire:model="expires_on" />
                <x-checkbox label="Show on the landing page" wire:model="is_active" />

                <x-slot:actions>
                    <x-button label="Cancel" @click="$wire.modal = false" />
                    <x-button label="Save" type="submit" class="btn-primary" spinner="save" x-bind:disabled="uploading" />
                </x-slot:actions>
            </x-form>
        </div>
    </x-modal>
</div>
