<div>
    {{-- Show pending approval status --}}
    @if($hasPendingApproval)
        <x-alert class="alert-warning mt-5" icon="o-clock">
            <p class="mt-2">Your historical registration data is currently awaiting admin approval. Please wait while we review your submission.</p>
            <div class="mt-4 space-y-2">
                <p class="font-semibold">Pending Submissions:</p>
                <ul class="list-disc list-inside space-y-1">
                    @foreach($pendingSubmissions as $submission)
                        @foreach($submission->professions ?? [] as $profession)
                            <li>
                                {{ $profession->profession->name ?? 'N/A' }} - 
                                Registration Number: {{ $profession->registrationnumber ?? 'N/A' }} - 
                                Submitted: {{ $submission->created_at?->format('M d, Y') ?? 'N/A' }}
                            </li>
                        @endforeach
                    @endforeach
                </ul>
            </div>
            <p class="mt-4 text-sm text-gray-600">You will be notified once your registration has been reviewed and approved.</p>
        </x-alert>
    @endif

    {{-- Show rejected submission with resubmit option --}}
    @if($hasRejectedSubmission && $rejectedSubmission)
        <div class="mt-5 border border-red-200 bg-red-50 rounded-xl p-5">
            <div class="flex items-start gap-3">
                <x-icon name="o-x-circle" class="w-6 h-6 text-red-500 shrink-0 mt-0.5" />
                <div class="flex-1">
                    <p class="font-bold text-red-700 text-base">Your submission was rejected</p>
                    <p class="text-sm text-red-600 mt-1">
                        Submitted: {{ $rejectedSubmission->created_at?->format('d M Y') }}
                    </p>

                    @if($rejectedSubmission->rejection_reason)
                    <div class="mt-3 bg-white border border-red-100 rounded-lg p-3">
                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Reason for rejection</p>
                        <p class="text-sm text-gray-800">{{ $rejectedSubmission->rejection_reason }}</p>
                    </div>
                    @endif

                    <div class="mt-3 bg-white border border-gray-100 rounded-lg p-3">
                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Submitted Professions</p>
                        <ul class="space-y-1">
                            @foreach($rejectedSubmission->professions ?? [] as $profession)
                            <li class="text-sm text-gray-700">
                                &#8226; {{ $profession->profession->name ?? 'N/A' }} — Reg No: {{ $profession->registrationnumber ?? 'N/A' }}
                            </li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="mt-4">
                        <p class="text-sm text-gray-600 mb-3">Please address the rejection reason above and resubmit your existing application, or contact the admin for clarification.</p>
                        <x-button
                            label="Manage Documents & Resubmit"
                            icon="o-arrow-path"
                            class="btn-warning"
                            wire:click="openResubmitModal"
                            spinner="openResubmitModal"
                        />
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Resubmit modal --}}
    @if($resubmitmodal && $rejectedSubmission)
    <div x-data="{ uploading: false }"
         x-on:livewire-upload-start="uploading = true"
         x-on:livewire-upload-finish="uploading = false"
         x-on:livewire-upload-error="uploading = false">
    <x-modal title="Resubmit Application — Manage Documents" wire:model="resubmitmodal" box-class="max-w-2xl" persistent separator>
        <div class="space-y-5">
            <x-alert class="alert-warning" title="Review and replace any incorrect documents before resubmitting." />

            @foreach($rejectedSubmission->professions as $profession)
            <div class="border border-gray-200 rounded-xl p-4">
                <p class="font-bold text-gray-800 mb-3">{{ $profession->profession->name ?? 'N/A' }} — {{ $profession->registrationnumber }}</p>

                {{-- Existing documents --}}
                @if($profession->documents->count())
                <div class="mb-3">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Current Documents</p>
                    <div class="space-y-2">
                        @foreach($profession->documents as $doc)
                        <div class="flex items-center justify-between bg-gray-50 rounded-lg px-3 py-2">
                            <span class="text-sm text-gray-700">{{ $doc->description ?? 'Certificate' }}</span>
                            <x-button icon="o-trash" class="btn-xs btn-error btn-outline"
                                wire:click="deleteRejectedDocument({{ $doc->id }})"
                                wire:confirm="Remove this document?"
                                spinner />
                        </div>
                        @endforeach
                    </div>
                </div>
                @else
                <x-alert class="alert-warning mb-3" title="No documents attached. Please upload below." />
                @endif

                {{-- Upload new documents --}}
                <div>
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Upload New Documents</p>
                    <div class="space-y-2">
                        <x-input type="file" label="Registration Certificate"
                            wire:model="resubmitdocuments.{{ $profession->id }}.0" />
                        <x-input type="file" label="Practising Certificate"
                            wire:model="resubmitdocuments.{{ $profession->id }}.1" />
                    </div>
                </div>
            </div>
            @endforeach
        </div>

        <p x-show="uploading" class="text-sm text-blue-600 mt-2 flex items-center gap-1">
            <span class="loading loading-spinner loading-xs"></span> Uploading file, please wait...
        </p>
        <x-slot:actions>
            <x-button label="Cancel" @click="$wire.resubmitmodal = false" wire:loading.attr="disabled" wire:target="resubmitHistoricalData" />
            <x-button label="Submit for Review" icon="o-paper-airplane" class="btn-primary"
                wire:click="resubmitHistoricalData" spinner="resubmitHistoricalData"
                wire:loading.attr="disabled" wire:target="resubmitHistoricalData"
                x-bind:disabled="typeof uploading !== 'undefined' && uploading" />
        </x-slot:actions>
    </x-modal>
    </div>
    @endif

    <x-modal title="Customer Registration" wire:model="modal" box-class="max-w-6xl" persistent separator>
        {{-- Step 1: Valid Certificate Question --}}
        @if($currentStep == 1)
            <div class="space-y-4">
                <p class="text-lg font-semibold">Do you have a valid registration certificate?</p>
                <div class="flex gap-4">
                    <x-button label="Yes" wire:click="setHasValidCertificate(1)" class="btn-primary" />
                    <x-button label="No" wire:click="setHasValidCertificate(0)" class="btn-secondary" />
                </div>
            </div>
        @endif

        {{-- Step 2: National ID Input --}}
        @if($currentStep == 2)
            <x-form wire:submit="searchCustomer">
                <div class="space-y-4">
                    <p class="text-lg font-semibold">Please enter your National ID to search for your customer record</p>
                    <x-input label="National ID" wire:model="nationalID" placeholder="Enter your National ID" required />
                    <x-slot:actions>
                        <x-button label="Search" type="submit" class="btn-primary" spinner="searchCustomer" />
                        <x-button label="Back" wire:click="$set('currentStep', 1)" class="btn-secondary" />
                    </x-slot:actions>
                </div>
            </x-form>
        @endif

        {{-- Step 3: Customer Found Confirmation --}}
        @if($currentStep == 3 && $foundCustomer)
            <div class="space-y-4">
                <p class="text-lg font-semibold">We found your customer record. Please confirm the details:</p>
                <div class="bg-gray-50 p-4 rounded-lg space-y-2">
                    <p><strong>Name:</strong> {{ $foundCustomer->name ?? 'N/A' }}</p>
                    <p><strong>Surname:</strong> {{ $foundCustomer->surname ?? 'N/A' }}</p>
                    <p><strong>National ID:</strong> {{ $foundCustomer->identificationnumber ?? 'N/A' }}</p>
                    <p><strong>Date of Birth:</strong> {{ $foundCustomer->dob ?? 'N/A' }}</p>
                    <p><strong>Gender:</strong> {{ $foundCustomer->gender ?? 'N/A' }}</p>
                    @if($foundCustomer->email ?? null)
                        <p><strong>Email:</strong> {{ $foundCustomer->email }}</p>
                    @endif
                </div>
                <div class="flex gap-4">
                    <x-button label="Confirm" wire:click="confirmCustomer" class="btn-primary" spinner="confirmCustomer" />
                    <x-button label="Cancel" wire:click="$set('currentStep', 2)" class="btn-secondary" />
                </div>
            </div>
        @endif

        {{-- Step 4: Historical Data Capture --}}
        @if($currentStep == 4)
            <div x-data="{
                    uploading: false, progress: 0, fileName: '', failed: false, errorMsg: '',
                    fail(input, msg) { this.uploading = false; this.failed = true; this.errorMsg = msg; input.value = ''; },
                    start(prop, input) {
                        const file = input.files[0];
                        if (!file) { return; }
                        this.failed = false;
                        if (!/\.pdf$/i.test(file.name)) {
                            return this.fail(input, file.name + ' is not a PDF. Only PDF files are accepted. Please scan or save the certificate as a PDF.');
                        }
                        if (file.size > 10 * 1024 * 1024) {
                            return this.fail(input, file.name + ' is ' + (file.size / 1048576).toFixed(1) + ' MB. The maximum is 10 MB. Please choose a smaller file.');
                        }
                        this.progress = 0;
                        this.fileName = file.name;
                        this.uploading = true;
                        this.$wire.upload(prop, file,
                            () => { this.progress = 100; this.uploading = false; },
                            () => { this.fail(input, 'The upload of ' + file.name + ' failed. The file may be larger than the server accepts, or your connection dropped. Please choose the file again, or try a smaller file.'); },
                            (e) => { this.progress = e.detail.progress; }
                        );
                    }
                 }">
            {{-- Form is locked (not clickable, dimmed) while a file uploads or the form is being submitted --}}
            <div :class="uploading ? 'pointer-events-none opacity-60' : ''"
                 wire:loading.class="pointer-events-none opacity-60" wire:target="submitHistoricalData">
            <x-form wire:submit="submitHistoricalData">
                <div class="space-y-4">
                    <p class="text-lg font-semibold">Please provide your historical registration information:</p>
                    
                    <div class="grid lg:grid-cols-3 gap-4">
                        <x-input label="Name" wire:model="historicalName" required />
                        <x-input label="Surname" wire:model="historicalSurname" required />
                        <x-select label="Gender" wire:model="historicalGender" :options="[['id'=>'MALE','label'=>'Male'], ['id'=>'FEMALE','label'=>'Female']]" option-label="label" option-value="id" placeholder="Select Gender" required />
                       
                        <x-input label="Date of Birth" wire:model="historicalDOB" type="date" required />
                        <x-select label="Identity Type" wire:model="historicalIdentityType" :options="[['id'=>'NATIONAL_ID','label'=>'National ID'], ['id'=>'PASSPORT','label'=>'Passport']]" option-label="label" option-value="id" placeholder="Select Identity Type" required />
                        <x-input label="Identity Number" wire:model="historicalIdentityNumber" required />
                        <x-choices-offline single searchable clearable label="Nationality" wire:model.live="historicalNationalityId" :options="$nationalities" option-label="name" option-value="id" placeholder="Select Nationality" required />
                        <x-input label="Address" wire:model="historicalAddress" required />
                        <x-input label="Place of Birth" wire:model="historicalPlaceOfBirth" required />
                        <x-input label="Phone" wire:model="historicalPhone" required />
                    </div>

                    <div class="border-t pt-4">
                        <div class="flex justify-between items-center mb-4">
                            <p class="font-semibold">Professions</p>
                            <x-button wire:click="addHistoricalProfession" label="Add Profession" class="btn-secondary" />
                        </div>

                        @foreach($historicalProfessions as $index => $profession)
                            <div class="border p-4 rounded-lg mb-4 space-y-4">
                                <div class="flex justify-between items-center">
                                    <h4 class="font-semibold">Profession {{ $index + 1 }}</h4>
                                    @if(count($historicalProfessions) > 1)
                                        <x-button wire:click="removeHistoricalProfession({{ $index }})" icon="o-trash" class="btn-error btn-sm" />
                                    @endif
                                </div>

                                <div class="grid lg:grid-cols-3 gap-4">
                                    <x-choices-offline single searchable clearable 
                                        label="Profession" 
                                        wire:model.live="historicalProfessions.{{ $index }}.profession_id" 
                                        :options="$professions" 
                                        option-label="name" 
                                        option-value="id" 
                                        placeholder="Select Profession" 
                                        required 
                                    />
                                    @php
                                        $selectedProfessionId = $historicalProfessions[$index]['profession_id'] ?? null;
                                        try {
                                            $tires = $selectedProfessionId ? ($this->getTiresForProfession($selectedProfessionId) ?? []) : [];
                                        } catch (\Exception $e) {
                                            $tires = [];
                                        }
                                    @endphp
                                    <x-select 
                                        label="Tier" 
                                        wire:model="historicalProfessions.{{ $index }}.tire_id" 
                                        :options="$tires" 
                                        option-label="name" 
                                        option-value="id" 
                                        placeholder="Select Tier" 
                                        required
                                        :disabled="!$selectedProfessionId"
                                    />
                                    <x-input 
                                        label="Registration Number" 
                                        wire:model="historicalProfessions.{{ $index }}.registration_number" 
                                        required 
                                    />
                                    <x-input 
                                        label="Registration Year" 
                                        wire:model="historicalProfessions.{{ $index }}.registration_year" 
                                        type="number" 
                                        required 
                                    />
                                    <x-input 
                                    label="Last Subscription Year" 
                                    wire:model.live="historicalProfessions.{{ $index }}.last_renewal_year" 
                                    type="number" 
                                    placeholder="e.g., 2023"
                                />
                                <x-input 
                                    label="Last Subscription Expire Date" 
                                    wire:model="historicalProfessions.{{ $index }}.last_renewal_expire_date" 
                                    type="date" 
                                    readonly
                                    hint="Automatically calculated as December 31st of the subscription year"
                                />
                                    <x-input 
                                        label="Last Subscription Practising Certificate Number" 
                                        wire:model="historicalProfessions.{{ $index }}.practising_certificate_number" 
                                        required 
                                    />
                                    <x-select 
                                        label="Register Type" 
                                        wire:model="historicalProfessions.{{ $index }}.registertype_id" 
                                        :options="$registertypes" 
                                        option-label="name" 
                                        option-value="id" 
                                        placeholder="Select Register Type" 
                                        required 
                                    />
                               
                                    <x-input 
                                        label="Total CDP Points on Last Subscription Year" 
                                        wire:model="historicalProfessions.{{ $index }}.last_renewal_year_cdp_points" 
                                        type="number" 
                                        placeholder="e.g., 50"
                                    />
                                </div>

                                <div class="border-t pt-4">
                                    <p class="font-semibold mb-2">Attach Certificates for this Profession <span class="text-red-500">*</span></p>
                                    <p class="text-sm text-gray-600 mb-1">Both Registration Certificate and Practising Certificate are required.</p>
                                    <p class="text-sm font-semibold text-blue-700 mb-4">Only <u>PDF</u> files are accepted. Maximum size per file: <u>10 MB</u>.</p>
                                    
                                    @if(isset($profession['certificates']) && is_array($profession['certificates']))
                                        @foreach($profession['certificates'] as $certIndex => $certificate)
                                            <div class="flex gap-2 mb-2">
                                                <div x-data="{}" class="flex-1">
                                                    <label class="block text-sm font-medium text-gray-700 mb-1">
                                                        {{ $certIndex == 0 ? 'Registration Certificate *' : ($certIndex == 1 ? 'Practising Certificate *' : 'Additional Certificate ' . ($certIndex - 1)) }}
                                                    </label>
                                                    <input
                                                        type="file"
                                                        accept=".pdf,application/pdf"
                                                        x-on:change="start('historicalProfessions.{{ $index }}.certificates.{{ $certIndex }}', $event.target)"
                                                        class="file-input file-input-bordered file-input-sm w-full"
                                                    />
                                                    @error('historicalProfessions.'.$index.'.certificates.'.$certIndex)
                                                        <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                                                    @enderror
                                                    @if($certificate && is_object($certificate))
                                                        <p class="text-green-600 text-xs mt-1">&#10003; File selected</p>
                                                    @endif
                                                </div>
                                                <x-input 
                                                    wire:model="historicalProfessions.{{ $index }}.descriptions.{{ $certIndex }}" 
                                                    label="Description" 
                                                    :placeholder="$certIndex == 0 ? 'Registration Certificate' : ($certIndex == 1 ? 'Practising Certificate' : 'e.g., Additional Certificate')"
                                                    :readonly="$certIndex < 2"
                                                />
                                                @if(count($profession['certificates']) > 2 && $certIndex >= 2)
                                                    <x-button 
                                                        wire:click="removeHistoricalCertificate({{ $index }}, {{ $certIndex }})" 
                                                        icon="o-trash" 
                                                        class="btn-error mt-8" 
                                                    />
                                                @endif
                                            </div>
                                        @endforeach
                                    @endif
                                    <x-button 
                                        wire:click="addHistoricalCertificate({{ $index }})" 
                                        label="Add Additional Certificate" 
                                        class="btn-secondary" 
                                    />
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <x-slot:actions>
                        <x-button label="Submit for Approval" type="submit" class="btn-primary" spinner="submitHistoricalData"
                            wire:loading.attr="disabled" wire:target="submitHistoricalData"
                            x-bind:disabled="typeof uploading !== 'undefined' && uploading" />
                        @if($hasValidCertificate === 1)
                            <x-button label="Back" wire:click="$set('currentStep', 2)" class="btn-secondary" />
                        @else
                            <x-button label="Back" wire:click="$set('currentStep', 1)" class="btn-secondary" />
                        @endif
                    </x-slot:actions>
                </div>
            </x-form>
            </div>

            {{-- Progress while a certificate uploads. Stays visible at the bottom of the window as you scroll. --}}
            <div x-show="uploading" style="display: none;"
                 class="sticky bottom-0 z-50 mt-4 rounded-xl border-2 border-blue-500 bg-white p-4 shadow-2xl">
                <div class="mb-2 flex items-center justify-between gap-2 text-sm font-semibold text-blue-700">
                    <span class="truncate">Uploading <span x-text="fileName"></span></span>
                    <span x-text="progress + '%'"></span>
                </div>
                <progress class="progress progress-primary w-full" x-bind:value="progress" max="100"></progress>
                <p class="mt-2 text-xs text-gray-600">Please wait. Do not click anything or close this page until the upload is complete.</p>
            </div>

            {{-- Upload error: stays on screen until the user closes it --}}
            <div x-show="failed" style="display: none;"
                 class="sticky bottom-0 z-50 mt-4 rounded-xl border-2 border-red-600 bg-red-50 p-4 shadow-2xl">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-sm font-bold text-red-700">Upload failed</p>
                        <p class="mt-1 text-sm text-red-700" x-text="errorMsg"></p>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline btn-error" x-on:click="failed = false">Close</button>
                </div>
            </div>

            {{-- Progress while the form is saved after pressing Submit --}}
            <div wire:loading.block wire:target="submitHistoricalData" style="display: none;"
                 class="sticky bottom-0 z-50 mt-4 rounded-xl border-2 border-green-600 bg-white p-4 shadow-2xl">
                <p class="mb-2 text-sm font-semibold text-green-700">Submitting your information for approval...</p>
                <progress class="progress progress-success w-full"></progress>
                <p class="mt-2 text-xs text-gray-600">This can take a minute. Do not click again, refresh or close this page.</p>
            </div>
            </div>
        @endif

        {{-- Step 5: Update Personal Details --}}
        @if($currentStep == 5)
            @if($hasValidCertificate === 0)
                <div class="mb-4 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                    <p class="text-sm text-blue-800">
                        <strong>Note:</strong> Since you don't have a valid registration certificate, you can create your customer account directly. 
                        You will get a customer number now. Your registration number is issued later by the Council once you are approved.
                    </p>
                </div>
            @endif
            <div x-data="{ uploading: false, progress: 0 }"
                 x-on:livewire-upload-start="uploading = true; progress = 0"
                 x-on:livewire-upload-progress="progress = $event.detail.progress"
                 x-on:livewire-upload-finish="uploading = false"
                 x-on:livewire-upload-error="uploading = false">
            <div :class="uploading ? 'pointer-events-none opacity-60' : ''"
                 wire:loading.class="pointer-events-none opacity-60" wire:target="register">
            <x-form wire:submit="register">
                <div class="grid lg:grid-cols-3 gap-2">
                    <x-input label="Name" wire:model="name" />
                    <x-input label="Surname" wire:model="surname" />
                    <x-input label="Previous Name" wire:model="previousname" />
                    <x-input label="Date of Birth" wire:model="dob" type="date" />
                    <x-select label="Gender" wire:model="gender" :options="[['id'=>'MALE','label'=>'Male'], ['id'=>'FEMALE','label'=>'Female']]" option-label="label" option-value="id" placeholder="Select Gender" />
                    <x-select label="Marital Status" wire:model="maritalstatus" :options="[['id'=>'SINGLE','label'=>'Single'], ['id'=>'MARRIED','label'=>'Married'], ['id'=>'DIVORCED','label'=>'Divorced'], ['id'=>'WIDOWED','label'=>'Widowed']]" option-label="label" option-value="id" placeholder="Select Marital Status" />
                    <x-select label="Identity Type" wire:model="identitytype" :options="[['id'=>'NATIONAL_ID','label'=>'National ID'], ['id'=>'PASSPORT','label'=>'Passport']]" option-label="label" option-value="id" placeholder="Select Identity Type" />
                    <x-input label="Identity Number" wire:model="identitynumber" />
                    <x-choices-offline single searchable clearable label="Nationality" wire:model.live="nationality_id" :options="$nationalities" option-label="name" option-value="id" placeholder="Select Nationality" />

                    @if($nationality_id != 230)
                        <x-choices-offline single searchable clearable label="City" wire:model="city_id" :options="$cities ?? []" option-label="name" option-value="id" placeholder="Select City" disabled/>
                        <x-choices-offline single searchable clearable label="Province" wire:model="province_id" :options="$provinces ?? []" option-label="name" option-value="id" placeholder="Select Province" disabled/>
                    @else
                        <x-choices-offline single searchable clearable label="Province" wire:model.live="province_id" :options="$provinces ?? []" option-label="name" option-value="id" placeholder="Select Province"/>
                        <x-choices-offline single searchable clearable label="City" wire:model.live="city_id" :options="($cities ?? collect())->where('province_id', $province_id ?? null)" option-label="name" option-value="id" placeholder="Select City"/>
                    @endif
                         
                    <x-input label="Address" wire:model="address" />
                    <x-input label="Place of Birth" wire:model="placeofbirth" />
                    <x-input label="Email" wire:model="email" readonly/>
                    <x-input label="Phone" wire:model="phone" />
                    <x-input label="Profile Picture" wire:model="profile" type="file" accept="image/*" />
                </div>
                <x-slot:actions>
                    <x-button label="Submit" type="submit" class="btn-primary" spinner="register"
                        wire:loading.attr="disabled" wire:target="register"
                        x-bind:disabled="typeof uploading !== 'undefined' && uploading" />
                    @if($hasValidCertificate === 0)
                        <x-button label="Back" wire:click="$set('currentStep', 1)" class="btn-secondary" />
                    @endif
                </x-slot:actions>
            </x-form>
            </div>

            <div x-show="uploading" style="display: none;"
                 class="sticky bottom-0 z-50 mt-4 rounded-xl border-2 border-blue-500 bg-white p-4 shadow-2xl">
                <div class="mb-2 flex items-center justify-between text-sm font-semibold text-blue-700">
                    <span>Uploading picture...</span>
                    <span x-text="progress + '%'"></span>
                </div>
                <progress class="progress progress-primary w-full" x-bind:value="progress" max="100"></progress>
                <p class="mt-2 text-xs text-gray-600">Please wait. Do not click anything or close this page until the upload is complete.</p>
            </div>

            <div wire:loading.block wire:target="register" style="display: none;"
                 class="sticky bottom-0 z-50 mt-4 rounded-xl border-2 border-green-600 bg-white p-4 shadow-2xl">
                <p class="mb-2 text-sm font-semibold text-green-700">Saving your details...</p>
                <progress class="progress progress-success w-full"></progress>
                <p class="mt-2 text-xs text-gray-600">This can take a minute. Do not click again, refresh or close this page.</p>
            </div>
            </div>
        @endif
    </x-modal>
</div>
