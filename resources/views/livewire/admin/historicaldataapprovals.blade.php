<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />
    
    <x-card title="Historical Data Approvals ({{ $historicalDataList->count() }})" subtitle="Check each record, then approve or reject it." separator class="mt-5 border border-base-300">
        <x-slot:menu>
            <x-input type="text" placeholder="Search by name, surname, or ID" wire:model.live="search" />
            <x-select wire:model.live="status" :options="[['id'=>'PENDING','label'=>'Pending'], ['id'=>'APPROVED','label'=>'Approved'], ['id'=>'REJECTED','label'=>'Rejected']]" option-label="label" option-value="id" placeholder="Filter by Status" />
                <x-button icon="o-plus" label="New" class="btn-outline"  link="{{ route('admin.create-historical-data') }}" />
        </x-slot:menu>
      
        <table class="table table-zebra">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Surname</th>
                    <th>National ID</th>
                    <th>Status</th>
                    <th>Submitted</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($historicalDataList as $data)
                <tr>
                    <td>{{ $data->name }}</td>
                    <td>{{ $data->surname }}</td>
                    <td>{{ $data->identificationnumber }}</td>
                    <td>
                        <x-badge value="{{ $data->status }}" class="{{ $data->status=='PENDING' ? 'badge-warning' : ($data->status=='APPROVED' ? 'badge-success' : 'badge-error') }}" />
                    </td>
                    <td>
                        {{ $data->created_at->diffForHumans() }}
                    </td>
                    <td>
                        <div class="flex items-center justify-end space-x-2">
                            <x-button icon="o-eye" label="View" class="btn-sm btn-info btn-outline" wire:click="viewHistoricalData({{ $data->id }})" />
                            @if($data->status == 'REJECTED')
                                <x-button icon="o-arrow-path" label="Manage & Resubmit" class="btn-sm btn-warning btn-outline"
                                    wire:click="openDocModal({{ $data->id }})"
                                    spinner />
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8">
                        <div class="text-center opacity-60 p-6">
                            No historical data submissions found.
                        </div>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </x-card>

    {{-- Details --}}
    <x-modal wire:model="viewmodal" box-class="max-w-5xl" persistent>
        @if($historicalData)
            @php
                $h = $historicalData;
                $badge = $h->status == 'PENDING' ? 'badge-warning' : ($h->status == 'APPROVED' ? 'badge-success' : 'badge-error');
                $personal = ['Gender' => $h->gender, 'Date of birth' => $h->dob ? \Illuminate\Support\Carbon::parse($h->dob)->format('d M Y') : null,
                    'Identity type' => str_replace('_', ' ', (string) $h->identificationtype), 'Identity number' => $h->identificationnumber,
                    'Nationality' => $h->nationality->name ?? null, 'Place of birth' => $h->placeofbirth, 'Phone' => $h->phone,
                    'Email' => $h->user->email ?? null, 'Address' => $h->address];
            @endphp
            <div class="flex items-center gap-4 pb-4 border-b border-base-300">
                <div class="w-14 h-14 rounded-full bg-primary/10 text-primary flex items-center justify-center text-xl font-bold shrink-0">
                    {{ strtoupper(mb_substr($h->name, 0, 1).mb_substr($h->surname, 0, 1)) }}
                </div>
                <div class="min-w-0 grow">
                    <div class="text-xl font-bold truncate">{{ $h->name }} {{ $h->surname }}</div>
                    <div class="text-sm opacity-60">Submitted {{ $h->created_at->format('d M Y') }} · {{ $h->professions->count() }} {{ \Illuminate\Support\Str::plural('profession', $h->professions->count()) }}</div>
                </div>
                <x-badge :value="$h->status" class="{{ $badge }}" />
            </div>

            <div class="overflow-y-auto max-h-[58vh] pr-1 mt-4 space-y-5">
                <section>
                    <h3 class="font-bold mb-2">Personal details</h3>
                    <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-3 text-sm">
                        @foreach($personal as $label => $value)
                            <div class="{{ $label === 'Address' ? 'sm:col-span-2 lg:col-span-3' : '' }}">
                                <dt class="text-xs uppercase tracking-wide opacity-60">{{ $label }}</dt>
                                <dd class="font-medium break-words">{{ $value ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>

                <section>
                    <h3 class="font-bold mb-2">Professions</h3>
                    <div class="space-y-3">
                        @foreach($h->professions as $profession)
                            <div class="rounded-box border border-base-300 p-4" wire:key="prof-{{ $profession->id }}">
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                    <div class="font-semibold">{{ $profession->profession->name ?? 'N/A' }}</div>
                                    <div class="flex items-center gap-2">
                                        <x-badge :value="$profession->registrationnumber ?: 'No registration number'" class="badge-outline" />
                                        <x-button icon="o-pencil" label="Edit" class="btn-xs btn-outline" wire:click="openEditProfession({{ $profession->id }})" />
                                    </div>
                                </div>
                                <dl class="grid grid-cols-2 lg:grid-cols-4 gap-x-6 gap-y-3 text-sm">
                                    @foreach(['Registration year' => $profession->registrationyear, 'Practising certificate' => $profession->practisingcertificatenumber,
                                        'Register type' => $profession->registertype->name ?? null, 'Tier' => $profession->tire->name ?? null,
                                        'Last subscription' => $profession->last_renewal_year,
                                        'Valid until' => $profession->last_renewal_expire_date ? $profession->last_renewal_expire_date->format('d M Y') : null,
                                        'CDP points' => $profession->last_renewal_year_cdp_points] as $label => $value)
                                        <div>
                                            <dt class="text-xs uppercase tracking-wide opacity-60">{{ $label }}</dt>
                                            <dd class="font-medium break-words">{{ $value ?: '—' }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                                <div class="mt-3 pt-3 border-t border-base-300">
                                    <div class="text-xs uppercase tracking-wide opacity-60 mb-2">Attached certificates</div>
                                    @forelse($profession->documents as $doc)
                                        <div class="flex items-center justify-between gap-2 rounded-lg bg-base-200 px-3 py-2 mb-2">
                                            <span class="text-sm truncate">{{ $doc->description ?? 'Certificate' }}</span>
                                            <x-button icon="o-eye" label="View" class="btn-xs btn-info btn-outline shrink-0" wire:click="viewAttachment('{{ addslashes($doc->file) }}')" />
                                        </div>
                                    @empty
                                        <div class="text-sm opacity-60">None attached.</div>
                                    @endforelse
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>

                @if($h->status == 'REJECTED' && $h->rejection_reason)
                    <x-alert class="alert-error" icon="o-x-circle" title="Rejected" :description="$h->rejection_reason" />
                @endif
                @if($h->status == 'PENDING')
                    <x-alert class="alert-info text-sm" icon="o-information-circle"
                        title="If this person already has an account that is not approved and has no payments, approving replaces it with this record. An approved account, or one with payments, is never removed." />
                @endif
            </div>

            <x-slot:actions>
                <x-button label="Close" wire:click="$set('viewmodal', false)" />
                @if($h->status == 'REJECTED')
                    <x-button label="Documents and resubmit" icon="o-arrow-path" wire:click="openDocModal({{ $h->id }})" class="btn-warning" spinner="openDocModal" />
                @endif
                @if($h->status == 'PENDING')
                    <x-button label="Reject" icon="o-x-mark" wire:click="openRejectModal({{ $h->id }})" class="btn-error btn-outline" />
                    <x-button label="Approve" icon="o-check" wire:click="approveHistoricalData({{ $h->id }})" wire:confirm="Approve this record and create the customer?" class="btn-success" spinner="approveHistoricalData" />
                @endif
            </x-slot:actions>
        @endif
    </x-modal>
    {{-- Edit registration details of a historical profession --}}
    <x-modal title="Edit registration details" wire:model="editprofessionmodal" box-class="max-w-lg" separator>
        <p class="text-sm mb-3">Use the registration number the practitioner already holds.
            @if($historicalData && $historicalData->status == 'APPROVED') Because this record is already approved, the change is also applied to the live customer profession. @endif
        </p>
        <div class="space-y-3">
            <x-input label="Registration number" wire:model="edit_registrationnumber" />
            <x-input label="Registration year" wire:model="edit_registrationyear" />
            <x-input label="Practising certificate number" wire:model="edit_practisingcertificatenumber" />
        </div>
        <x-slot:actions>
            <x-button label="Cancel" @click="$wire.editprofessionmodal = false" />
            <x-button label="Save" class="btn-primary" wire:click="saveProfession" spinner="saveProfession" />
        </x-slot:actions>
    </x-modal>

    {{-- Reject Modal --}}
    <x-modal title="Reject Historical Data Submission" wire:model="rejectmodal" box-class="max-w-2xl" persistent separator>
        <x-form wire:submit="rejectHistoricalData">
            <div class="space-y-4">
                <p class="text-gray-600">Please provide a reason for rejecting this submission:</p>
                <x-textarea wire:model="rejectionReason" label="Rejection Reason" placeholder="Enter reason for rejection..." rows="5" required />
                <x-slot:actions>
                    <x-button label="Submit Rejection" type="submit" class="btn-error" spinner="rejectHistoricalData" />
                    <x-button label="Cancel" wire:click="$set('rejectmodal', false)" class="btn-secondary" />
                </x-slot:actions>
            </div>
        </x-form>
    </x-modal>
    {{-- Document Management & Resubmit Modal --}}
    <div x-data="{ uploading: false }"
         x-on:livewire-upload-start="uploading = true"
         x-on:livewire-upload-finish="uploading = false"
         x-on:livewire-upload-error="uploading = false">
    <x-modal title="Manage Documents & Resubmit" wire:model="docmodal" box-class="max-w-2xl" persistent separator>
        @if($historicalData)
        <div class="space-y-5">
            <x-alert class="alert-warning" title="Remove incorrect documents and upload correct ones, then resubmit." />

            @foreach($historicalData->professions as $profession)
            <div class="border border-base-300 rounded-xl p-4">
                <p class="font-bold mb-3">
                    {{ $profession->profession->name ?? 'N/A' }} — {{ $profession->registrationnumber }}
                </p>

                {{-- Current documents --}}
                @if($profession->documents->count())
                <div class="mb-4">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Current Documents</p>
                    <div class="space-y-2">
                        @foreach($profession->documents as $doc)
                        <div class="flex items-center justify-between bg-gray-50 rounded-lg px-3 py-2">
                            <span class="text-sm text-gray-700">{{ $doc->description ?? 'Certificate' }}</span>
                            <div class="flex gap-2">
                                <x-button icon="o-eye" class="btn-xs btn-info btn-outline"
                                    wire:click="viewAttachment('{{ addslashes($doc->file) }}')" />
                                <x-button icon="o-trash" class="btn-xs btn-error btn-outline"
                                    wire:click="deleteDocument({{ $doc->id }})"
                                    wire:confirm="Remove this document?"
                                    spinner />
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
                @else
                <x-alert class="alert-warning mb-3" title="No documents. Please upload below." />
                @endif

                {{-- Upload new --}}
                <div>
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Upload New Documents</p>
                    <div class="space-y-2">
                        <x-input type="file" label="Registration Certificate"
                            wire:model="admindocuments.{{ $profession->id }}.0" />
                        <x-input type="file" label="Practising Certificate"
                            wire:model="admindocuments.{{ $profession->id }}.1" />
                    </div>
                </div>
            </div>
            @endforeach
        </div>

        <p x-show="uploading" class="text-sm text-info mt-2 flex items-center gap-1">
            <span class="loading loading-spinner loading-xs"></span> Uploading file, please wait...
        </p>
        <x-slot:actions>
            <x-button label="Cancel" @click="$wire.docmodal = false" wire:loading.attr="disabled" wire:target="saveDocumentsAndResubmit" />
            <x-button label="Save & Resubmit for Review" icon="o-paper-airplane" class="btn-primary"
                wire:click="saveDocumentsAndResubmit" spinner="saveDocumentsAndResubmit"
                wire:loading.attr="disabled" wire:target="saveDocumentsAndResubmit"
                x-bind:disabled="typeof uploading !== 'undefined' && uploading" />
        </x-slot:actions>
        @endif
    </x-modal>
    </div>

    <x-modal title="View Document" wire:model="viewattachmentmodal" box-class="max-w-full w-full h-[95vh]" persistent separator>
        @if($attachment)
            <div class="w-full h-[calc(95vh-150px)] flex items-center justify-center">
                <iframe src="{{ $attachment }}" width="100%" height="100%" class="border-0 rounded-lg" frameborder="0"></iframe>
            </div>
        @else
            <div class="text-center p-8">
                <p class="text-gray-500">No document URL available</p>
            </div>
        @endif
        <x-slot:actions>
            <x-button label="Close" wire:click="closeAttachmentModal" class="btn-secondary" />
        </x-slot:actions>
    </x-modal>
</div>
