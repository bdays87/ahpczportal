<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />
    
    <x-card title="Historical data" subtitle="Add practitioners who were registered before the portal. Every record is checked before it becomes a customer." separator class="mt-5 border border-base-300">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <button type="button" wire:click="openCreateModal" class="text-left rounded-box border border-base-300 p-4 hover:border-primary hover:shadow-md transition">
                <x-icon name="o-user-plus" class="w-7 h-7 text-primary" />
                <div class="font-bold mt-2">Add one person</div>
                <div class="text-sm opacity-70">Fill in their details and registrations.</div>
            </button>
            <button type="button" wire:click="openImportModal" class="text-left rounded-box border border-base-300 p-4 hover:border-primary hover:shadow-md transition">
                <x-icon name="o-arrow-up-tray" class="w-7 h-7 text-primary" />
                <div class="font-bold mt-2">Import from a file</div>
                <div class="text-sm opacity-70">Many people at once, from CSV or Excel.</div>
            </button>
            <button type="button" wire:click="downloadTemplate" class="text-left rounded-box border border-base-300 p-4 hover:border-primary hover:shadow-md transition">
                <x-icon name="o-document-arrow-down" class="w-7 h-7 text-primary" />
                <div class="font-bold mt-2">Download the template</div>
                <div class="text-sm opacity-70">The layout the import file must follow.</div>
            </button>
        </div>
    </x-card>
    {{-- Pending Records Table --}}
    <x-card title="Waiting for approval ({{ $pendingRecords->count() }})" subtitle="Records you added that are not approved yet." separator class="mt-5 border border-base-300">
        <table class="table table-zebra">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Surname</th>
                    <th>National ID</th>
                    <th>Email</th>
                    <th>Professions</th>
                    <th>Submitted</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($pendingRecords as $record)
                <tr>
                    <td>{{ $record->name }}</td>
                    <td>{{ $record->surname }}</td>
                    <td>{{ $record->identificationnumber }}</td>
                    <td>{{ $record->user->email ?? 'N/A' }}</td>
                    <td>
                        @foreach($record->professions as $prof)
                            <span class="badge badge-info">{{ $prof->profession->name ?? 'N/A' }}</span>
                        @endforeach
                    </td>
                    <td>{{ $record->created_at->diffForHumans() }}</td>
                    <td>
                        <x-badge value="{{ $record->status }}" class="badge-warning" />
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7">
                        <div class="text-center opacity-60 p-6">
                            Nothing is waiting for approval.
                        </div>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </x-card>

    {{-- Add one person --}}
    <x-modal title="Add a practitioner" subtitle="Step 1: who they are. Step 2: what they are registered as." wire:model="createmodal" box-class="max-w-5xl" persistent>
        <div x-data="{ uploading: false }"
             x-on:livewire-upload-start="uploading = true"
             x-on:livewire-upload-finish="uploading = false"
             x-on:livewire-upload-error="uploading = false">
        <x-form wire:submit.prevent="save">
            @if ($errors->any())
                <x-alert icon="o-exclamation-triangle" class="alert-error mb-4" title="Please fix the following">
                    <ul class="list-disc list-inside text-sm">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </x-alert>
            @endif

            <div class="space-y-5 overflow-y-auto max-h-[62vh] pr-1">
                {{-- 1. Person --}}
                <section class="rounded-box border border-base-300 p-4">
                    <div class="flex items-center gap-3 mb-4">
                        <span class="w-7 h-7 rounded-full bg-primary text-primary-content flex items-center justify-center text-sm font-bold">1</span>
                        <h3 class="font-bold text-lg">Personal details</h3>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        <x-input label="Name" wire:model="name" icon="o-user" required />
                        <x-input label="Surname" wire:model="surname" icon="o-user" required />
                        <x-select label="Gender" wire:model="gender" :options="[['id'=>'MALE','label'=>'Male'], ['id'=>'FEMALE','label'=>'Female'], ['id'=>'OTHER','label'=>'Other']]"
                            option-label="label" option-value="id" placeholder="Select" required />
                        <x-input label="Date of birth" wire:model="dob" type="date" required />
                        <x-select label="Identity type" wire:model="identificationtype" :options="[['id'=>'NATIONAL_ID','label'=>'National ID'], ['id'=>'PASSPORT','label'=>'Passport']]"
                            option-label="label" option-value="id" required />
                        <x-input label="Identity number" wire:model="identificationnumber" icon="o-identification" required />
                        <x-select label="Nationality" wire:model="nationality_id" :options="$nationalities" option-label="name" option-value="id" placeholder="Select" required />
                        <x-input label="Place of birth" wire:model="placeofbirth" icon="o-map-pin" required />
                        <x-input label="Phone" wire:model="phone" icon="o-phone" placeholder="0771234567" required />
                        <x-input label="Email" wire:model="email" type="email" icon="o-envelope" class="" required hint="Their sign-in is created from this email." />
                        <x-input label="Address" wire:model="address" icon="o-home" class="" required />
                    </div>
                </section>

                {{-- 2. Professions --}}
                <section class="rounded-box border border-base-300 p-4">
                    <div class="flex items-center justify-between gap-3 mb-4">
                        <div class="flex items-center gap-3">
                            <span class="w-7 h-7 rounded-full bg-primary text-primary-content flex items-center justify-center text-sm font-bold">2</span>
                            <h3 class="font-bold text-lg">Professions</h3>
                        </div>
                        <x-button label="Add another" icon="o-plus" class="btn-sm btn-outline" wire:click="addProfession" />
                    </div>

                    @foreach($professions as $index => $profession)
                        @php
                            $selectedProfessionId = $professions[$index]['profession_id'] ?? null;
                            $tires = $selectedProfessionId ? $this->getTiresForProfession($selectedProfessionId) : [];
                        @endphp
                        <div class="rounded-box bg-base-200/60 p-4 mb-4" wire:key="profession-{{ $index }}">
                            <div class="flex items-center justify-between mb-3">
                                <h4 class="font-semibold">Profession {{ $index + 1 }}</h4>
                                @if(count($professions) > 1)
                                    <x-button wire:click="removeProfession({{ $index }})" icon="o-trash" label="Remove" class="btn-error btn-outline btn-xs" />
                                @endif
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                                <x-select label="Profession" wire:model.live="professions.{{ $index }}.profession_id" :options="$professionsList" option-label="name" option-value="id" placeholder="Select" required />
                                <x-select label="Tier" wire:model="professions.{{ $index }}.tire_id" :options="$tires" option-label="name" option-value="id" placeholder="Select" :disabled="!$selectedProfessionId" />
                                <x-select label="Register type" wire:model="professions.{{ $index }}.registertype_id" :options="$registertypes" option-label="name" option-value="id" placeholder="Select" />
                                <x-input label="Registration number" wire:model="professions.{{ $index }}.registrationnumber" icon="o-hashtag" hint="The number they already hold" />
                                <x-input label="Registration year" wire:model="professions.{{ $index }}.registrationyear" type="number" placeholder="e.g. 2015" />
                                <x-input label="Practising certificate number" wire:model="professions.{{ $index }}.practisingcertificatenumber" />
                                <x-input label="Last subscription year" wire:model.live="professions.{{ $index }}.last_renewal_year" type="number" placeholder="e.g. 2025" />
                                <x-input label="Valid until" wire:model="professions.{{ $index }}.last_renewal_expire_date" type="date" readonly hint="31 December of the subscription year" />
                                <x-input label="CDP points in that year" wire:model="professions.{{ $index }}.last_renewal_year_cdp_points" type="number" placeholder="e.g. 50" />
                            </div>

                            <div class="mt-4 pt-4 border-t border-base-300">
                                <div class="flex items-center justify-between mb-2">
                                    <div>
                                        <div class="font-semibold text-sm">Certificates <span class="font-normal opacity-60">(optional)</span></div>
                                        <div class="text-xs opacity-60">PDF, JPG or PNG</div>
                                    </div>
                                    <x-button label="Add certificate" icon="o-paper-clip" class="btn-xs btn-outline" wire:click="addCertificate({{ $index }})" />
                                </div>
                                @foreach($profession['certificates'] ?? [] as $certIndex => $certificate)
                                    <div class="grid grid-cols-1 sm:grid-cols-[1fr_1fr_auto] gap-2 items-end mb-2" wire:key="cert-{{ $index }}-{{ $certIndex }}">
                                        <x-input type="file" wire:model="professions.{{ $index }}.certificates.{{ $certIndex }}" label="File" accept=".pdf,.jpg,.jpeg,.png" />
                                        <x-input wire:model="professions.{{ $index }}.descriptions.{{ $certIndex }}" label="Description" placeholder="e.g. Registration certificate" />
                                        <x-button wire:click="removeCertificate({{ $index }}, {{ $certIndex }})" icon="o-trash" class="btn-error btn-outline btn-sm" />
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </section>
            </div>

            <p x-show="uploading" class="text-sm text-info mt-3 flex items-center gap-2">
                <span class="loading loading-spinner loading-xs"></span> Uploading the file, please wait...
            </p>
            <x-slot:actions>
                <x-button label="Cancel" wire:click="$set('createmodal', false)" />
                <x-button label="Submit for approval" icon="o-paper-airplane" type="submit" class="btn-primary" spinner="save"
                    wire:loading.attr="disabled" wire:target="save" x-bind:disabled="typeof uploading !== 'undefined' && uploading" />
            </x-slot:actions>
        </x-form>
        </div>
    </x-modal>
    {{-- Import Modal --}}
    <x-modal title="Import Historical Data from File" wire:model="importmodal" separator>
        <div x-data="{ uploading: false, fileReady: false }"
             x-on:livewire-upload-start="uploading = true; fileReady = false"
             x-on:livewire-upload-finish="uploading = false; fileReady = true"
             x-on:livewire-upload-error="uploading = false; fileReady = false">
        <x-form wire:submit="import">
            <div class="space-y-4">
                <div class="rounded-box border border-warning/40 bg-warning/10 p-4">
                    <h4 class="font-semibold mb-2">The file must be:</h4>
                    <ul class="list-disc list-inside text-sm space-y-1">
                        <li>Supported formats: CSV, XLS, XLSX</li>
                        <li>Maximum file size: 10MB</li>
                        <li>First row must contain headers</li>
                        <li>Download the template to see the required format</li>
                    </ul>
                </div>

                <x-input
                    label="Select File"
                    wire:model="file"
                    type="file"
                    accept=".csv,.xlsx,.xls"
                    required
                />
                <p x-show="uploading" class="text-sm text-info mt-1 flex items-center gap-1">
                    <span class="loading loading-spinner loading-xs"></span> Uploading file, please wait...
                </p>

                @if($file)
                    <div class="text-sm text-gray-600">
                        Selected: {{ $file->getClientOriginalName() }} ({{ number_format($file->getSize() / 1024, 2) }} KB)
                    </div>
                @endif
            </div>

            <x-slot:actions>
                <x-button label="Cancel" wire:click="$set('importmodal', false)" class="btn-secondary" wire:loading.attr="disabled" wire:target="import" />
                <x-button label="Import" type="submit" class="btn-primary" spinner="import"
                    wire:loading.attr="disabled" wire:target="import"
                    x-bind:disabled="uploading || !fileReady" />
            </x-slot:actions>
        </x-form>
        </div>
    </x-modal>
</div>
