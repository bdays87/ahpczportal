<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />
    
    {{-- Credits Summary --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-5">
        <div class="stats shadow">
            <div class="stat">
                <div class="stat-figure text-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" class="w-8 h-8 stroke-current">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                    </svg>
                </div>
                <div class="stat-title">Total Credits</div>
                <div class="stat-value text-primary">{{ number_format($totalCredits) }}</div>
                <div class="stat-desc">Email sending capacity</div>
            </div>
        </div>
        
        <div class="stats shadow">
            <div class="stat">
                <div class="stat-figure text-success">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" class="w-8 h-8 stroke-current">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="stat-title">Remaining Credits</div>
                <div class="stat-value text-success">{{ number_format($remainingCredits) }}</div>
                <div class="stat-desc">Available for use</div>
            </div>
        </div>
        
        <div class="stats shadow">
            <div class="stat">
                <div class="stat-figure text-warning">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" class="w-8 h-8 stroke-current">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                    </svg>
                </div>
                <div class="stat-title">Used Credits</div>
                <div class="stat-value text-warning">{{ number_format($usedCredits) }}</div>
                <div class="stat-desc">Emails sent</div>
            </div>
        </div>
    </div>

    {{-- Main Card --}}
    <x-card title="Email Broadcasting" separator class="mt-5 border-2 border-gray-200">
        <x-slot:menu>
            @php $pending = $this->pendingJobs(); @endphp
            <x-button icon="o-bolt" label="Process emails now {{ $pending > 0 ? '('.$pending.')' : '' }}"
                class="btn-sm {{ $pending > 0 ? 'btn-warning' : 'btn-ghost' }}"
                wire:click="processQueue" spinner="processQueue"
                title="Sends out any queued campaigns now (no background worker needed)." />
            @if($pending > 0)
                <x-button icon="o-trash" label="Clear queue" class="btn-sm btn-ghost text-error"
                    wire:click="clearQueue" spinner="clearQueue"
                    wire:confirm="Delete ALL {{ $pending }} queued + failed job(s)? Unsent campaigns will be discarded." />
            @endif
            <x-button
                icon="o-plus-circle"
                label="Add Credits"
                class="btn-sm btn-ghost"
                wire:click="addCreditsModal = true"
            />
            <x-button
                icon="o-paper-airplane"
                label="New Campaign"
                class="btn-sm btn-primary"
                wire:click="createCampaignModal = true"
            />
        </x-slot:menu>

        {{-- Tabs --}}
        <x-tabs wire:model="selectedTab" class="tabs-boxed">
            <x-tab name="campaigns" label="Campaigns" icon="o-envelope">
                {{-- Campaigns List --}}
                <div class="overflow-x-auto mt-4">
                    <table class="table table-zebra table-sm">
                        <thead>
                            <tr>
                                <th>Campaign</th>
                                <th>Subject</th>
                                <th>Recipients</th>
                                <th>Sent</th>
                                <th>Failed</th>
                                <th>Status</th>
                                <th>Credits Used</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($campaigns as $campaign)
                            <tr>
                                <td>
                                    <div class="font-semibold">{{ $campaign->campaign_name }}</div>
                                </td>
                                <td>{{ $campaign->subject }}</td>
                                <td>{{ $campaign->total_recipients }}</td>
                                <td>
                                    <x-badge value="{{ $campaign->sent_count }}" class="badge-success" />
                                </td>
                                <td>
                                    <x-badge value="{{ $campaign->failed_count }}" class="badge-error" />
                                </td>
                                <td>
                                    <x-badge 
                                        value="{{ $campaign->status }}" 
                                        class="{{ 
                                            $campaign->status == 'SENT' ? 'badge-success' : 
                                            ($campaign->status == 'SENDING' ? 'badge-warning' : 
                                            ($campaign->status == 'FAILED' ? 'badge-error' : 'badge-ghost'))
                                        }}" 
                                    />
                                </td>
                                <td>{{ $campaign->credits_used }}</td>
                                <td>{{ $campaign->created_at->format('M d, Y') }}</td>
                                <td>
                                    <div class="flex items-center gap-2">
                                        <x-button 
                                            icon="o-eye" 
                                            class="btn-xs btn-ghost" 
                                            wire:click="viewCampaign({{ $campaign->id }})" 
                                        />
                                        @if($campaign->pending_count > 0 && $campaign->status != 'SENT')
                                        <x-button
                                            icon="o-paper-airplane"
                                            class="btn-xs btn-primary"
                                            wire:click="sendCampaign({{ $campaign->id }})"
                                            wire:confirm="Queue this campaign to {{ $campaign->pending_count }} pending recipient(s)?"
                                            spinner
                                            title="{{ $campaign->status == 'DRAFT' ? 'Send' : 'Resume sending' }}"
                                        />
                                        @endif
                                        <x-button
                                            icon="o-trash"
                                            class="btn-xs btn-ghost text-error"
                                            wire:click="deleteCampaign({{ $campaign->id }})"
                                            wire:confirm="Delete this campaign and its {{ $campaign->total_recipients }} recipient(s)? Emails already sent cannot be recalled, and the credits they used stay used."
                                            spinner
                                            title="Delete campaign"
                                        />
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="9" class="text-center py-8">
                                    <div class="text-gray-500">
                                        No campaigns created yet
                                    </div>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-tab>

            <x-tab name="credits" label="Credits History" icon="o-currency-dollar">
                {{-- Credits History --}}
                <div class="overflow-x-auto mt-4">
                    <table class="table table-zebra table-sm">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Credits Added</th>
                                <th>Description</th>
                                <th>Added By</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($creditHistory as $credit)
                            <tr>
                                <td>{{ $credit->created_at->format('M d, Y H:i') }}</td>
                                <td>
                                    <x-badge value="{{ $credit->credits < 0 ? '-' : '+' }}{{ number_format(abs($credit->credits)) }}" class="{{ $credit->credits < 0 ? 'badge-warning' : 'badge-success' }}" />
                                </td>
                                <td>{{ $credit->description ?? 'N/A' }}</td>
                                <td>{{ $credit->addedBy->name ?? 'N/A' }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="4" class="text-center py-8">
                                    <div class="text-gray-500">
                                        No credits added yet
                                    </div>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-tab>
        </x-tabs>
    </x-card>

    {{-- Add Credits Modal --}}
    <x-modal wire:model="addCreditsModal" title="Add Email Credits" box-class="max-w-md">
        <div class="space-y-4">
            <x-input 
                type="number" 
                wire:model="credit_amount" 
                label="Number of Credits" 
                placeholder="Enter credits amount"
                min="1"
                required
            />
            
            <x-textarea 
                wire:model="credit_description" 
                label="Description" 
                placeholder="Optional note about this credit purchase"
                rows="2"
            />
        </div>

        <x-slot:actions>
            <x-button label="Cancel" wire:click="addCreditsModal = false" />
            <x-button label="Add Credits" class="btn-primary" wire:click="addCredits" spinner />
        </x-slot:actions>
    </x-modal>

    {{-- Create Campaign Modal --}}
    <div x-data="{ uploading: false }"
         x-on:livewire-upload-start="uploading = true"
         x-on:livewire-upload-finish="uploading = false"
         x-on:livewire-upload-error="uploading = false">
    <x-modal wire:model="createCampaignModal" title="Create Email Campaign" box-class="max-w-4xl">
        <div class="space-y-4">
            <x-input 
                wire:model="campaign_name" 
                label="Campaign Name" 
                placeholder="e.g., Monthly Newsletter - Jan 2025"
                required
            />
            
            <x-input
                wire:model="campaign_subject"
                label="Email Subject"
                placeholder="Enter email subject line"
                required
            />

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 items-start">
                <x-select label="Email provider" wire:model.live="campaign_provider"
                    :options="$emailProviderOptions" option-label="name" option-value="id" icon="o-paper-airplane" />

                @if($campaign_provider === 'nhume')
                    <div class="rounded-lg border border-gray-200 p-2 text-sm">
                        <div class="flex items-center justify-between">
                            <span class="text-gray-500">Nhume credits left</span>
                            <x-button icon="o-arrow-path" class="btn-ghost btn-xs" wire:click="refreshNhumeCredits" spinner="refreshNhumeCredits" />
                        </div>
                        @if($nhumeError)
                            <span class="text-red-600 text-xs">{{ $nhumeError }}</span>
                        @elseif(! is_null($nhumeCredits))
                            <span class="text-2xl font-bold {{ $nhumeCredits > 0 ? 'text-green-600' : 'text-red-600' }}">{{ number_format($nhumeCredits) }}</span>
                            <span class="text-xs text-gray-400">transactional</span>
                        @else
                            <span class="text-gray-400 text-xs">checking…</span>
                        @endif
                    </div>
                @endif
            </div>
            @if($campaign_provider === 'nhume')
                <p class="text-xs text-amber-600">Nhume cannot attach files, so uploaded files are added to the email as download links (images show inside the email). Your message is wrapped in the branded email template either way.</p>
            @endif

            <x-textarea
                wire:model="campaign_message"
                label="Message"
                placeholder="Enter your email message — it will be wrapped in a branded HTML template"
                rows="6"
                required
            />

            <div>
                <label class="label">
                    <span class="label-text font-semibold">Attachments (Optional)</span>
                </label>
                <input 
                    type="file" 
                    wire:model="uploaded_files" 
                    multiple 
                    class="file-input file-input-bordered w-full" 
                />
                <div class="label">
                    <span class="label-text-alt">Max 5MB per file</span>
                </div>
                <p x-show="uploading" class="text-sm text-blue-600 mt-1 flex items-center gap-1">
                    <span class="loading loading-spinner loading-xs"></span> Uploading attachment(s), please wait...
                </p>
            </div>

            <x-textarea
                wire:model="campaign_links"
                label="Links instead of files (optional)"
                placeholder="One per line, e.g.&#10;Registration form | https://drive.google.com/file/d/…/view&#10;https://drive.google.com/…"
                hint="Upload to Google Drive, set sharing to “Anyone with the link”, and paste the link. Each link becomes a button in the email. Add a name before | if you like."
                rows="3"
            />

            <div class="flex flex-wrap items-end gap-2 rounded-box border border-dashed border-base-300 p-3">
                <div class="grow min-w-60">
                    <x-input wire:model="test_email" type="email" label="Send a test first" placeholder="your@email.com" hint="Sends one copy with the files and links, using the provider chosen above. No credits are used." />
                </div>
                <x-button label="Send test" icon="o-paper-airplane" class="btn-outline" wire:click="sendTest" spinner="sendTest" />
            </div>

            <x-hr />

            {{-- Recipient Filters --}}
            <div class="bg-base-200 p-4 rounded-box">
                <h4 class="font-semibold mb-3">Target Recipients</h4>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <x-select 
                        wire:model.live="filter_compliance" 
                        label="Compliance Status" 
                        :options="$complianceOptions" 
                        option-label="name" 
                        option-value="id" 
                        placeholder="All Compliance"
                        icon="o-shield-check"
                    />
                    
                    <x-select 
                        wire:model.live="filter_profession_id" 
                        label="Profession" 
                        :options="$professions" 
                        option-label="name" 
                        option-value="id" 
                        placeholder="All Professions"
                        icon="o-briefcase"
                    />
                    
                    <x-select 
                        wire:model.live="filter_registertype_id" 
                        label="Register Type" 
                        :options="$registertypes" 
                        option-label="name" 
                        option-value="id" 
                        placeholder="All Register Types"
                        icon="o-document-text"
                    />
                    
                    <x-geo-picker :live="true" :all="true" province="filter_province_id" city="filter_city_id" />
                </div>

                <div class="mt-4">
                    <x-alert icon="o-information-circle" class="alert-info">
                        @if($recipient_csv && $recipientsCount === 0)
                            Only the addresses in your CSV will receive this email. Choose a filter to add practitioners too.
                        @else
                            <strong>{{ number_format($recipientsCount) }}</strong> practitioner(s) will receive this email. Use the filters above to narrow the list.
                            @if($recipient_csv) <span>+ recipients from your uploaded CSV</span> @endif
                        @endif
                    </x-alert>
                </div>

                {{-- Extra recipients from CSV --}}
                <div class="mt-4 border-t border-gray-300 pt-3">
                    <label class="label">
                        <span class="label-text font-semibold">Or upload a CSV of recipient emails (optional)</span>
                    </label>
                    <input type="file" wire:model="recipient_csv" accept=".csv,.txt" class="file-input file-input-bordered file-input-sm w-full" />
                    <p class="text-xs opacity-60 mt-1 whitespace-normal">Any column containing valid email addresses is read; header row is ignored. These don't need to be customers in the system.</p>
                    @error('recipient_csv') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    <p x-show="uploading" class="text-sm text-blue-600 mt-1 flex items-center gap-1">
                        <span class="loading loading-spinner loading-xs"></span> Uploading CSV...
                    </p>
                </div>
            </div>
        </div>

        <x-slot:actions>
            <x-button label="Cancel" wire:click="createCampaignModal = false" wire:loading.attr="disabled" wire:target="createCampaign" />
            <x-button
                label="Create Campaign"
                class="btn-primary"
                wire:click="createCampaign"
                wire:loading.attr="disabled" wire:target="createCampaign"
                x-bind:disabled="typeof uploading !== 'undefined' && uploading"
                spinner
            />
        </x-slot:actions>
    </x-modal>
    </div>

    {{-- View Campaign Modal --}}
    <x-modal wire:model="viewCampaignModal" title="Campaign Details" box-class="max-w-4xl">
        @if($selectedCampaign)
        <div class="space-y-4" @if($selectedCampaign->status === 'SENDING') wire:poll.5s @endif>
            <div class="bg-base-200 p-4 rounded-box">
                <h3 class="font-bold text-lg">{{ $selectedCampaign->campaign_name }}</h3>
                <p class="text-sm text-gray-500 mt-1">
                    <strong>Subject:</strong> {{ $selectedCampaign->subject }}
                </p>
                <div class="flex items-center gap-3 mt-2">
                    <x-badge value="{{ $selectedCampaign->status }}" class="badge-primary" />
                    <span class="text-sm">Created: {{ $selectedCampaign->created_at->format('M d, Y H:i') }}</span>
                </div>
            </div>

            {{-- Progress Statistics --}}
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="stats shadow">
                    <div class="stat">
                        <div class="stat-title">Total</div>
                        <div class="stat-value text-sm">{{ $selectedCampaign->total_recipients }}</div>
                    </div>
                </div>
                <div class="stats shadow">
                    <div class="stat">
                        <div class="stat-title">Sent</div>
                        <div class="stat-value text-sm text-success">{{ $selectedCampaign->sent_count }}</div>
                    </div>
                </div>
                <div class="stats shadow">
                    <div class="stat">
                        <div class="stat-title">Failed</div>
                        <div class="stat-value text-sm text-error">{{ $selectedCampaign->failed_count }}</div>
                    </div>
                </div>
                <div class="stats shadow">
                    <div class="stat">
                        <div class="stat-title">Pending</div>
                        <div class="stat-value text-sm text-warning">{{ $selectedCampaign->pending_count }}</div>
                    </div>
                </div>
            </div>

            {{-- Progress Bar --}}
            <div>
                <div class="flex items-center justify-between mb-2">
                    <span class="text-sm font-semibold">Progress</span>
                    <span class="text-sm">{{ number_format($selectedCampaign->progress_percentage, 1) }}%</span>
                </div>
                <div class="w-full bg-gray-200 rounded-full h-3">
                    <div class="bg-primary h-3 rounded-full transition-all duration-300" style="width: {{ $selectedCampaign->progress_percentage }}%"></div>
                </div>
            </div>

            {{-- Message Content --}}
            <div class="bg-white p-4 rounded-box border">
                <h4 class="font-semibold mb-2">Message Content</h4>
                <div class="prose max-w-none">
                    {!! nl2br(e($selectedCampaign->message)) !!}
                </div>
            </div>

            {{-- Attachments --}}
            @if($selectedCampaign->attachments)
            <div>
                <h4 class="font-semibold mb-2">Attachments</h4>
                <div class="flex flex-wrap gap-2">
                    @foreach($selectedCampaign->attachments as $attachment)
                    <x-badge value="{{ basename($attachment) }}" class="badge-outline" />
                    @endforeach
                </div>
            </div>
            @endif

            {{-- Recipients Details --}}
            <div>
                @php $shown = $modalRecipients->take($recipientLimit); @endphp
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <h4 class="font-semibold">Recipients ({{ number_format($selectedCampaign->total_recipients) }})</h4>
                    <div class="flex gap-2">
                        <input type="text" wire:model.live.debounce.400ms="recipientSearch" placeholder="Search email or name" class="input input-bordered input-sm w-56" />
                        <select wire:model.live="recipientStatus" class="select select-bordered select-sm">
                            <option value="">All</option><option value="PENDING">Pending</option><option value="SENT">Sent</option><option value="FAILED">Failed</option>
                        </select>
                    </div>
                </div>
                <div class="overflow-x-auto max-h-64">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Email</th>
                                <th>Name</th>
                                <th>Status</th>
                                <th>Sent At</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($shown as $recipient)
                            <tr>
                                <td>{{ $recipient->email }}</td>
                                <td>{{ $recipient->customer->name ?? 'N/A' }} {{ $recipient->customer->surname ?? '' }}</td>
                                <td>
                                    <x-badge 
                                        value="{{ $recipient->status }}" 
                                        class="{{ 
                                            $recipient->status == 'SENT' ? 'badge-success' : 
                                            ($recipient->status == 'FAILED' ? 'badge-error' : 'badge-warning')
                                        }}" 
                                    />
                                </td>
                                <td>{{ $recipient->sent_at?->format('M d, H:i') ?? '-' }}</td>
                                <td>
                                    @if($recipient->status !== 'SENT')
                                        <x-button icon="o-trash" class="btn-xs btn-ghost text-error"
                                            wire:click="deleteRecipient({{ $recipient->id }})"
                                            wire:confirm="Remove {{ $recipient->email }} from this campaign?"
                                            spinner title="Remove recipient" />
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($shown->isEmpty())
                    <p class="text-sm text-gray-500 mt-2">No recipients match.</p>
                @endif
                @if($modalRecipients->count() > $recipientLimit)
                    <div class="text-center mt-2">
                        <x-button label="Show more" icon="o-chevron-down" class="btn-sm btn-outline" wire:click="showMoreRecipients" spinner="showMoreRecipients" />
                    </div>
                @endif
            </div>
        </div>
        @endif

        <x-slot:actions>
            <x-button label="Close" wire:click="viewCampaignModal = false" />
        </x-slot:actions>
    </x-modal>
</div>





