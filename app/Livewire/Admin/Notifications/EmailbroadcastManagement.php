<?php

namespace App\Livewire\Admin\Notifications;

use App\Interfaces\iemailbroadcastInterface;
use App\Jobs\SendEmailCampaignJob;
use App\Models\City;
use App\Models\Profession;
use App\Models\Province;
use App\Models\Registertype;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithFileUploads;
use Mary\Traits\Toast;

class EmailbroadcastManagement extends Component
{
    use Toast, WithFileUploads;

    protected $broadcastRepo;

    public $breadcrumbs = [];

    // Tab selection
    public $selectedTab = 'campaigns';

    // Credit properties
    public $credit_amount;

    public $credit_description;

    public $addCreditsModal = false;

    // Campaign properties
    public $campaign_name;

    public $campaign_subject;

    public $campaign_message;

    public $campaign_attachments = [];

    public $uploaded_files = [];

    // One per line: "Label | https://link" or just the link (Google Drive, OneDrive, ...)
    public $campaign_links = '';

    public $test_email = '';

    // Where the uploaded files were saved, so a test and the real campaign share one copy.
    public array $storedPaths = [];

    // Email service provider: 'default' (SendGrid/SMTP) or 'nhume'
    public $campaign_provider = 'default';

    public $nhumeCredits = null;

    public $nhumeError = null;

    // CSV of extra recipient emails (not necessarily customers in the system)
    public $recipient_csv;

    // Filters
    public $filter_compliance;

    public $filter_profession_id;

    public $filter_registertype_id;

    public $filter_province_id;

    public $filter_city_id;

    // Modals
    public $createCampaignModal = false;

    public $viewCampaignModal = false;

    /** Only the id is kept: a campaign can have thousands of recipients, which must not travel with every request. */
    public $selectedCampaignId = null;

    public $recipientSearch = '';

    public $recipientStatus = '';

    public $recipientLimit = 100;

    public function boot(iemailbroadcastInterface $broadcastRepo): void
    {
        $this->broadcastRepo = $broadcastRepo;
    }

    public function mount(): void
    {
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home', 'link' => route('dashboard')],
            ['label' => 'Notifications'],
            ['label' => 'Email Broadcast'],
        ];
    }

    // Credits Management
    public function addCredits(): void
    {
        $this->validate([
            'credit_amount' => 'required|integer|min:1',
            'credit_description' => 'nullable|string',
        ]);

        $this->broadcastRepo->addCredits([
            'credits' => $this->credit_amount,
            'description' => $this->credit_description,
        ]);

        $this->success("Added {$this->credit_amount} email credits successfully");
        $this->resetCreditForm();
        $this->addCreditsModal = false;
    }

    public function getTotalCreditsProperty()
    {
        return $this->broadcastRepo->getTotalCredits();
    }

    public function getRemainingCreditsProperty()
    {
        return $this->broadcastRepo->getRemainingCredits();
    }

    public function getUsedCreditsProperty()
    {
        return $this->broadcastRepo->getUsedCredits();
    }

    public function getCreditHistoryProperty()
    {
        return $this->broadcastRepo->getCreditHistory();
    }

    // Campaign Management
    private function filters(): array
    {
        return [
            'compliance' => $this->filter_compliance,
            'profession_id' => $this->filter_profession_id,
            'registertype_id' => $this->filter_registertype_id,
            'province_id' => $this->filter_province_id,
            'city_id' => $this->filter_city_id,
        ];
    }

    /** No filter means every practitioner, unless a CSV was uploaded to be the whole list. */
    private function includesPractitioners(): bool
    {
        return array_filter($this->filters()) !== [] || ! $this->recipient_csv;
    }

    public function getRecipientsCountProperty()
    {
        if (! $this->includesPractitioners()) {
            return 0;
        }

        // One email per address, as the campaign is built
        return $this->broadcastRepo->getFilteredRecipients($this->filters())
            ->map(fn ($c) => strtolower(trim((string) $c->email)))->filter()->unique()->count();
    }

    public function emailProviderOptions(): array
    {
        return [
            ['id' => 'default', 'name' => 'Default (SendGrid / SMTP)'],
            ['id' => 'nhume', 'name' => 'Nhume'],
        ];
    }

    public function updatedCampaignProvider($value): void
    {
        if ($value === 'nhume') {
            $this->refreshNhumeCredits();
        }
    }

    public function refreshNhumeCredits(): void
    {
        $this->nhumeCredits = null;
        $this->nhumeError = null;
        try {
            $nhume = app(\App\Services\Nhume::class);
            if (! $nhume->configured()) {
                $this->nhumeError = 'Nhume is not configured (set NHUME_API_KEY and NHUME_FROM).';

                return;
            }
            $this->nhumeCredits = $nhume->remainingCredits('TRANSACTIONAL');
        } catch (\Throwable $e) {
            $this->nhumeError = 'Could not read Nhume credits: '.$e->getMessage();
        }
    }

    /** Extract valid email addresses from an uploaded CSV (any column, header ignored). */
    private function parseCsvEmails($file): array
    {
        $emails = [];
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            return $emails;
        }
        while (($row = fgetcsv($handle, 0, ',')) !== false) {
            foreach ($row as $cell) {
                $cell = trim((string) $cell);
                if ($cell !== '' && filter_var($cell, FILTER_VALIDATE_EMAIL)) {
                    $emails[] = $cell;
                }
            }
        }
        fclose($handle);

        return array_values(array_unique($emails));
    }

    /** Save the chosen files once (public disk) and return their paths. */
    private function storeUploads(): array
    {
        if (empty($this->uploaded_files)) {
            return [];
        }
        if (count($this->storedPaths) === count($this->uploaded_files)) {
            return $this->storedPaths;
        }
        $this->storedPaths = [];
        foreach ($this->uploaded_files as $file) {
            $this->storedPaths[] = $file->store('email-attachments', 'public');
        }

        return $this->storedPaths;
    }

    public function updatedUploadedFiles(): void
    {
        $this->storedPaths = [];
    }

    /** @return array<int, array{label: string, url: string}> */
    private function parseLinks(): array
    {
        $out = [];
        foreach (preg_split('/\R/', (string) $this->campaign_links) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            [$label, $url] = str_contains($line, '|') ? array_map('trim', explode('|', $line, 2)) : ['', $line];
            if (filter_var($url, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $url)) {
                $out[] = ['label' => mb_substr($label, 0, 80), 'url' => $url];
            }
        }

        return $out;
    }

    /** Send one copy to a single address so the email can be checked before the real send. */
    public function sendTest(): void
    {
        $this->validate([
            'test_email' => 'required|email',
            'campaign_subject' => 'required|string|max:255',
            'campaign_message' => 'required|string',
            'campaign_provider' => 'required|in:default,nhume',
            'uploaded_files.*' => 'nullable|file|mimes:pdf,ppt,pptx,doc,docx,png,jpg,jpeg|max:5120',
        ], [
            'test_email.required' => 'Enter the email address to send the test to.',
            'campaign_subject.required' => 'Write the subject first.',
            'campaign_message.required' => 'Write the message first.',
        ]);

        $result = $this->broadcastRepo->sendTestEmail(
            $this->test_email,
            $this->campaign_subject,
            $this->campaign_message,
            $this->campaign_provider,
            $this->storeUploads(),
            $this->parseLinks(),
        );

        $result['status'] === 'success' ? $this->success($result['message']) : $this->error($result['message']);
    }

    public function createCampaign(): void
    {
        $this->validate([
            'campaign_name' => 'required|string|max:255',
            'campaign_subject' => 'required|string|max:255',
            'campaign_message' => 'required|string',
            'campaign_provider' => 'required|in:default,nhume',
            'uploaded_files.*' => 'nullable|file|mimes:pdf,ppt,pptx,doc,docx,png,jpg,jpeg|max:5120',
            'recipient_csv' => 'nullable|file|mimes:csv,txt|max:10240',
        ], [
            'uploaded_files.*.mimes' => 'Allowed attachment types: pdf, ppt, pptx, doc, docx, png, jpg.',
        ]);

        $attachmentPaths = $this->storeUploads();
        $links = $this->parseLinks();

        // Parse extra recipients from CSV (if provided).
        $csvEmails = $this->recipient_csv ? $this->parseCsvEmails($this->recipient_csv) : [];

        $practitioners = $this->includesPractitioners();
        if (empty($csvEmails) && (! $practitioners || $this->recipientsCount === 0)) {
            $this->error('No recipients — change the filters or upload a CSV of emails.');

            return;
        }

        $campaign = $this->broadcastRepo->createCampaign([
            'campaign_name' => $this->campaign_name,
            'subject' => $this->campaign_subject,
            'message' => $this->campaign_message,
            'provider' => $this->campaign_provider,
            'filters' => $this->filters(),
            'include_practitioners' => $practitioners,
            'attachments' => $attachmentPaths,
            'links' => $links,
            'recipient_emails' => $csvEmails,
        ]);

        $this->success("Campaign '{$campaign->campaign_name}' created with {$campaign->total_recipients} recipients");
        $this->resetCampaignForm();
        $this->createCampaignModal = false;
    }

    public function viewCampaign($id): void
    {
        $this->selectedCampaignId = (int) $id;
        $this->reset('recipientSearch', 'recipientStatus');
        $this->recipientLimit = 100;
        $this->viewCampaignModal = true;
    }

    public function deleteCampaign($id): void
    {
        $response = $this->broadcastRepo->deleteCampaign($id);
        if ($response['status'] === 'success') {
            if ($this->selectedCampaignId == $id) {
                $this->viewCampaignModal = false;
                $this->selectedCampaignId = null;
            }
            $this->success($response['message']);
        } else {
            $this->error($response['message']);
        }
    }

    public function deleteRecipient($recipientId): void
    {
        $response = $this->broadcastRepo->deleteRecipient($this->selectedCampaignId, $recipientId);
        if ($response['status'] === 'success') {
            $this->success($response['message']);
        } else {
            $this->error($response['message']);
        }
    }

    public function showMoreRecipients(): void
    {
        $this->recipientLimit += 200;
    }

    public function updatedRecipientSearch(): void
    {
        $this->recipientLimit = 100;
    }

    public function updatedRecipientStatus(): void
    {
        $this->recipientLimit = 100;
    }

    /** The campaign being viewed, without its recipients. */
    public function getSelectedCampaignProperty()
    {
        return $this->selectedCampaignId ? \App\Models\Emailbroadcast::find($this->selectedCampaignId) : null;
    }

    /** One page of the viewed campaign's recipients, narrowed by the search and status. */
    public function getModalRecipientsProperty()
    {
        if (! $this->selectedCampaignId) {
            return collect();
        }
        $term = trim((string) $this->recipientSearch);

        return \App\Models\Emailbroadcastrecipient::with('customer:id,name,surname')
            ->where('emailbroadcast_id', $this->selectedCampaignId)
            ->when($this->recipientStatus, fn ($q, $s) => $q->where('status', $s))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('email', 'like', "%{$term}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$term}%")->orWhere('surname', 'like', "%{$term}%"))))
            ->orderBy('id')->limit($this->recipientLimit + 1)->get();
    }

    public function sendCampaign($id): void
    {
        $campaign = $this->broadcastRepo->getCampaignById($id);
        if (! $campaign) {
            $this->error('Campaign not found');

            return;
        }

        // Queue the send so the page never hangs; mark SENDING so it isn't
        // re-queued, then process it via the worker or the "Process emails now" button.
        $campaign->update(['status' => 'SENDING']);
        SendEmailCampaignJob::dispatch($id);

        $this->success('Campaign queued for sending. Click "Process emails now" to deliver them.');
    }

    /** Number of queued jobs waiting to be processed. */
    public function pendingJobs(): int
    {
        try {
            return DB::table('jobs')->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Drain the queue from the browser so campaigns actually go out even when
     * no background worker is running.
     */
    public function processQueue(): void
    {
        try {
            @set_time_limit(0);
            $before = $this->pendingJobs();
            Artisan::call('app:send-pending-emails', ['--max-time' => 30]);
            $after = $this->pendingJobs();
            $processed = max(0, $before - $after);

            if ($after > 0) {
                $this->warning("Processed {$processed} job(s). {$after} still pending — click again to continue.");
            } else {
                $this->success($processed > 0 ? "Processed {$processed} job(s). Queue is empty." : 'Queue is already empty.');
            }
        } catch (\Throwable $e) {
            $this->error('Could not process the queue: '.$e->getMessage());
        }
    }

    /** Delete every pending and failed job from the queue (discards unsent work). */
    public function clearQueue(): void
    {
        try {
            $jobs = DB::table('jobs')->count();
            $failed = DB::table('failed_jobs')->count();
            DB::table('jobs')->delete();
            DB::table('failed_jobs')->delete();
            $this->success("Cleared {$jobs} pending and {$failed} failed job(s) from the queue.");
        } catch (\Throwable $e) {
            $this->error('Could not clear the queue: '.$e->getMessage());
        }
    }

    public function getCampaignsProperty()
    {
        return $this->broadcastRepo->getCampaigns();
    }

    // Dropdowns
    public function getComplianceOptionsProperty()
    {
        return [
            ['id' => 'Valid', 'name' => 'Valid Certificates'],
            ['id' => 'Expired', 'name' => 'Expired Certificates'],
        ];
    }

    public function getProfessionsProperty()
    {
        return Profession::orderBy('name')->get();
    }

    public function getRegistertypesProperty()
    {
        return Registertype::orderBy('name')->get();
    }

    public function getProvincesProperty()
    {
        return Province::orderBy('name')->get();
    }

    public function getCitiesProperty()
    {
        if ($this->filter_province_id) {
            return City::where('province_id', $this->filter_province_id)->orderBy('name')->get();
        }

        return City::orderBy('name')->get();
    }

    public function updatedFilterProvinceId(): void
    {
        $this->filter_city_id = null;
    }

    // Reset methods
    private function resetCreditForm(): void
    {
        $this->credit_amount = null;
        $this->credit_description = null;
    }

    private function resetCampaignForm(): void
    {
        $this->campaign_name = null;
        $this->campaign_subject = null;
        $this->campaign_message = null;
        $this->campaign_provider = 'default';
        $this->uploaded_files = [];
        $this->storedPaths = [];
        $this->campaign_links = '';
        $this->test_email = '';
        $this->recipient_csv = null;
        $this->nhumeCredits = null;
        $this->nhumeError = null;
        $this->filter_compliance = null;
        $this->filter_profession_id = null;
        $this->filter_registertype_id = null;
        $this->filter_province_id = null;
        $this->filter_city_id = null;
    }

    public function render()
    {
        return view('livewire.admin.notifications.emailbroadcast-management', [
            'campaigns' => $this->campaigns,
            'totalCredits' => $this->totalCredits,
            'usedCredits' => $this->usedCredits,
            'remainingCredits' => $this->remainingCredits,
            'creditHistory' => $this->creditHistory,
            'recipientsCount' => $this->recipientsCount,
            'selectedCampaign' => $this->selectedCampaign,
            'modalRecipients' => $this->modalRecipients,
            'professions' => $this->professions,
            'registertypes' => $this->registertypes,
            'provinces' => $this->provinces,
            'cities' => $this->cities,
            'complianceOptions' => $this->complianceOptions,
            'emailProviderOptions' => $this->emailProviderOptions(),
        ]);
    }
}




