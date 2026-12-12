<?php

namespace App\implementations;

use App\Interfaces\iemailbroadcastInterface;
use App\Models\Customer;
use App\Models\Emailbroadcast;
use App\Models\Emailbroadcastrecipient;
use App\Models\Emailcredit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

class _emailbroadcastRepository implements iemailbroadcastInterface
{
    protected $emailcredit;

    protected $emailbroadcast;

    protected $recipient;

    protected $customer;

    public function __construct(
        Emailcredit $emailcredit,
        Emailbroadcast $emailbroadcast,
        Emailbroadcastrecipient $recipient,
        Customer $customer
    ) {
        $this->emailcredit = $emailcredit;
        $this->emailbroadcast = $emailbroadcast;
        $this->recipient = $recipient;
        $this->customer = $customer;
    }

    public function addCredits(array $data)
    {
        $data['addedby'] = Auth::id();
        $data['used_credits'] = 0;
        $data['remaining_credits'] = $data['credits'];

        return $this->emailcredit->create($data);
    }

    public function getTotalCredits()
    {
        return $this->emailcredit->sum('credits');
    }

    public function getUsedCredits()
    {
        return $this->emailbroadcast->sum('credits_used');
    }

    public function getRemainingCredits()
    {
        return $this->getTotalCredits() - $this->getUsedCredits();
    }

    public function getCreditHistory()
    {
        return $this->emailcredit->with('addedBy')->orderBy('created_at', 'desc')->get();
    }

    public function createCampaign(array $data)
    {
        $data['createdby'] = Auth::id();
        $data['status'] = 'DRAFT';

        // Extra (non-column) emails uploaded from a CSV — recipients that are
        // not necessarily customers in the system.
        $csvEmails = $data['recipient_emails'] ?? [];
        $practitioners = $data['include_practitioners'] ?? false;
        unset($data['recipient_emails'], $data['include_practitioners']);

        $campaign = $this->emailbroadcast->create($data);

        $seen = [];
        $total = 0;

        // Practitioners matching the filters (all of them when no filter is set).
        $filters = $data['filters'] ?? [];
        if ($practitioners || ! empty(array_filter($filters))) {
            foreach ($this->getFilteredRecipients($filters) as $customer) {
                $email = strtolower(trim((string) $customer->email));
                if ($email === '' || isset($seen[$email])) {
                    continue;
                }
                $seen[$email] = true;
                $this->recipient->create([
                    'emailbroadcast_id' => $campaign->id,
                    'customer_id' => $customer->id,
                    'email' => $customer->email,
                    'status' => 'PENDING',
                ]);
                $total++;
            }
        }

        // Recipients uploaded from CSV (no customer link required).
        foreach ($csvEmails as $email) {
            $clean = strtolower(trim((string) $email));
            if ($clean === '' || isset($seen[$clean]) || ! filter_var($clean, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $seen[$clean] = true;
            $this->recipient->create([
                'emailbroadcast_id' => $campaign->id,
                'customer_id' => null,
                'email' => trim($email),
                'status' => 'PENDING',
            ]);
            $total++;
        }

        $campaign->update(['total_recipients' => $total]);

        return $campaign;
    }

    public function getCampaigns()
    {
        // Self-heal: any campaign left on SENDING but with nothing left pending
        // is actually finished — resolve it to SENT so it can't appear stuck.
        $this->emailbroadcast
            ->where('status', 'SENDING')
            ->whereRaw('total_recipients <= (sent_count + failed_count)')
            ->update(['status' => 'SENT']);

        return $this->emailbroadcast
            ->with('creator')
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function getCampaignById($id)
    {
        return $this->emailbroadcast
            ->with('creator', 'recipients.customer')
            ->findOrFail($id);
    }

    /** Delete a campaign and its recipients. Credits it already used stay used, so the balance does not change. */
    public function deleteCampaign($id)
    {
        $campaign = $this->emailbroadcast->find($id);
        if (! $campaign) {
            return ['status' => 'error', 'message' => 'Campaign not found'];
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($campaign) {
            if ($campaign->credits_used > 0) {
                $this->emailcredit->create([
                    'credits' => -$campaign->credits_used, 'used_credits' => 0, 'remaining_credits' => 0, 'addedby' => Auth::id(),
                    'description' => 'Used by deleted campaign: '.$campaign->campaign_name,
                ]);
            }
            $campaign->recipients()->delete();
            $campaign->delete();
        });

        return ['status' => 'success', 'message' => 'Campaign deleted'];
    }

    /** Remove a recipient that has not been emailed. Sent emails stay as a record. */
    public function deleteRecipient($campaignId, $recipientId)
    {
        $campaign = $this->emailbroadcast->find($campaignId);
        $recipient = $campaign?->recipients()->whereKey($recipientId)->first();
        if (! $recipient) {
            return ['status' => 'error', 'message' => 'Recipient not found'];
        }
        if ($recipient->status === 'SENT') {
            return ['status' => 'error', 'message' => 'This email was already sent, so it stays in the record.'];
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($campaign, $recipient) {
            if ($recipient->status === 'FAILED') {
                $campaign->decrement('failed_count');
            }
            $recipient->delete();
            $campaign->decrement('total_recipients');
            if ($campaign->status === 'SENDING' && $campaign->recipients()->where('status', 'PENDING')->doesntExist()) {
                $campaign->update(['status' => 'SENT']);
            }
        });

        return ['status' => 'success', 'message' => 'Recipient removed'];
    }

    public function getFilteredRecipients(array $filters)
    {
        $query = $this->customer->whereHas('customerprofessions');

        // Filter by compliance status
        if (! empty($filters['compliance'])) {
            if ($filters['compliance'] === 'Valid') {
                $query->whereHas('customerprofessions.applications', function ($q) {
                    $q->where('status', 'APPROVED')
                        ->where('certificate_expiry_date', '>', now());
                });
            } elseif ($filters['compliance'] === 'Expired') {
                $query->whereHas('customerprofessions.applications', function ($q) {
                    $q->where('status', 'APPROVED')
                        ->where('certificate_expiry_date', '<=', now());
                });
            }
        }

        // Filter by profession
        if (! empty($filters['profession_id'])) {
            $query->whereHas('customerprofessions', function ($q) use ($filters) {
                $q->where('profession_id', $filters['profession_id']);
            });
        }

        // Filter by register type
        if (! empty($filters['registertype_id'])) {
            $query->whereHas('customerprofessions', function ($q) use ($filters) {
                $q->where('registertype_id', $filters['registertype_id']);
            });
        }

        // Filter by province
        if (! empty($filters['province_id'])) {
            $query->where('province_id', $filters['province_id']);
        }

        // Filter by city
        if (! empty($filters['city_id'])) {
            $query->where('city_id', $filters['city_id']);
        }

        return $query->whereNotNull('email')->get();
    }

    /**
     * Branded HTML for a campaign. Links (Google Drive etc.) become buttons. Nhume cannot attach
     * files, so for Nhume the uploaded files are added as download links (images are shown inline).
     */
    private function buildHtml(string $message, string $subject, array $attachments, array $links, string $provider): string
    {
        $items = [];
        foreach ($links as $l) {
            $url = $l['url'] ?? null;
            if ($url && preg_match('#^https?://#i', $url)) {
                $items[] = ['label' => $l['label'] ?: 'Open file', 'url' => $url, 'image' => false];
            }
        }
        if ($provider === 'nhume') {
            foreach ($attachments as $path) {
                $items[] = [
                    'label' => basename($path),
                    'url' => url('storage/'.ltrim($path, '/')),
                    'image' => (bool) preg_match('/\.(png|jpe?g|gif|webp)$/i', $path),
                ];
            }
        }

        $block = '';
        foreach ($items as $i) {
            $u = e($i['url']);
            $block .= $i['image']
                ? '<p><img src="'.$u.'" alt="'.e($i['label']).'" style="max-width:100%;height:auto;border-radius:6px"></p>'
                : '<p><a href="'.$u.'" style="display:inline-block;background:#1d4ed8;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none;font-weight:600">'.e($i['label']).'</a></p>';
        }

        return view('emails.broadcast', [
            'content' => nl2br(e($message)).($block !== '' ? '<br><br>'.$block : ''),
            'title' => $subject,
        ])->render();
    }

    /** Send one test copy (no credits used, no recipients touched). */
    public function sendTestEmail(string $to, string $subject, string $message, string $provider, array $attachments = [], array $links = [])
    {
        try {
            $html = $this->buildHtml($message, '[TEST] '.$subject, $attachments, $links, $provider);
            if ($provider === 'nhume') {
                app(\App\Services\Nhume::class)->send($to, '[TEST] '.$subject, $html);
            } else {
                $this->sendViaSendGrid($to, '[TEST] '.$subject, $html, $attachments);
            }

            return ['status' => 'success', 'message' => 'Test email sent to '.$to];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'message' => 'Test failed: '.$e->getMessage()];
        }
    }

    public function sendBroadcast($campaignId)
    {
        $campaign = null;
        if (! $this->emailbroadcast->whereKey($campaignId)->exists()) {
            return ['status' => 'error', 'message' => 'Campaign no longer exists'];
        }
        $campaign = $this->getCampaignById($campaignId);
        $provider = $campaign->provider ?? 'default';

        // Internal email credits apply only to the default provider; Nhume
        // manages its own credits.
        if ($provider !== 'nhume') {
            $remainingCredits = $this->getRemainingCredits();
            if ($remainingCredits < $campaign->pending_count) {
                return [
                    'status' => 'error',
                    'message' => 'Insufficient email credits. Need '.$campaign->pending_count.' credits, have '.$remainingCredits,
                ];
            }
        }

        // Wrap the message in the branded HTML email template.
        $html = $this->buildHtml((string) $campaign->message, (string) $campaign->subject, (array) $campaign->attachments, (array) $campaign->links, $provider);

        $nhume = $provider === 'nhume' ? app(\App\Services\Nhume::class) : null;

        // Update campaign status to SENDING
        $campaign->update(['status' => 'SENDING']);

        // Get pending recipients
        $pendingRecipients = $campaign->recipients()->where('status', 'PENDING')->get();

        $sentCount = 0;
        $failedCount = 0;

        foreach ($pendingRecipients as $recipient) {
            try {
                if ($provider === 'nhume') {
                    // Nhume cannot attach files; they were added to the email as links.
                    $nhume->send($recipient->email, $campaign->subject, $html);
                } else {
                    $this->sendViaSendGrid($recipient->email, $campaign->subject, $html, $campaign->attachments);
                }

                // Update recipient status
                $recipient->update([
                    'status' => 'SENT',
                    'sent_at' => now(),
                ]);

                $sentCount++;
            } catch (\Exception $e) {
                // Update recipient status
                $recipient->update([
                    'status' => 'FAILED',
                    'error_message' => $e->getMessage(),
                ]);

                $failedCount++;
            }
        }

        // A campaign is finished once no PENDING recipients remain (even if some
        // failed) — this prevents it from getting stuck on SENDING forever.
        $remainingPending = $campaign->recipients()->where('status', 'PENDING')->count();

        $campaign->update([
            'sent_count' => $campaign->sent_count + $sentCount,
            'failed_count' => $campaign->failed_count + $failedCount,
            'credits_used' => $campaign->sent_count + $sentCount,
            'status' => $remainingPending === 0 ? 'SENT' : 'SENDING',
        ]);

        return [
            'status' => 'success',
            'message' => "Sent {$sentCount} emails, {$failedCount} failed",
            'sent' => $sentCount,
            'failed' => $failedCount,
        ];
    }

    /**
     * Send a single email immediately (no campaign/credit tracking).
     * Reuses the same provider configuration as broadcasts:
     * SendGrid API when configured, otherwise the Laravel mail driver.
     */
    public function sendSingleEmail($to, $subject, $message, $attachments = null)
    {
        return $this->sendViaSendGrid($to, $subject, $message, $attachments);
    }

    /**
     * Send a personalized email to many recipients as efficiently as the
     * configured provider allows.
     *
     * SendGrid: one API call per 1000 recipients, using per-recipient
     * substitutions so {name}, {surname}, etc. are replaced individually.
     * Otherwise: falls back to the Laravel mailer, one message per recipient.
     *
     * @param  array  $recipients  [['email' => '..', 'tokens' => ['{name}' => '..']], ...]
     */
    public function sendBatchEmail(array $recipients, $subject, $bodyTemplate, $provider = null, $cc = null, array $attachments = [])
    {
        // Nhume's API does not support CC or attachments — they are skipped there.
        if ($provider === 'nhume') {
            return $this->sendBatchViaNhume($recipients, $subject, $bodyTemplate);
        }

        if (class_exists('\SendGrid') && config('services.sendgrid.api_key')) {
            return $this->sendBatchViaSendGrid($recipients, $subject, $bodyTemplate, $cc, $attachments);
        }

        $sent = 0;
        $failed = 0;
        foreach ($recipients as $recipient) {
            $tokens = $recipient['tokens'] ?? [];
            try {
                $this->sendWithLaravelMail(
                    $recipient['email'],
                    strtr($subject, $tokens),
                    strtr($bodyTemplate, $tokens),
                    $attachments,
                    $cc
                );
                $sent++;
            } catch (\Exception $e) {
                $failed++;
                \Illuminate\Support\Facades\Log::error('Batch email (mail) failed for '.$recipient['email'].': '.$e->getMessage());
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    private function sendBatchViaSendGrid(array $recipients, $subject, $bodyTemplate, $cc = null, array $attachments = [])
    {
        $sendgrid = new \SendGrid(config('services.sendgrid.api_key'));
        $sent = 0;
        $failed = 0;

        // SendGrid allows a maximum of 1000 personalizations per send.
        foreach (array_chunk($recipients, 1000) as $chunk) {
            try {
                $email = new \SendGrid\Mail\Mail;
                $email->setFrom(config('mail.from.address'), config('mail.from.name'));
                $email->setSubject($subject);
                $email->addContent('text/html', $bodyTemplate);

                foreach (array_values($chunk) as $index => $recipient) {
                    $substitutions = [];
                    foreach (($recipient['tokens'] ?? []) as $key => $value) {
                        $substitutions[$key] = (string) $value;
                    }
                    $email->addTo($recipient['email'], null, $substitutions, $index);
                    if ($cc) {
                        $email->addCc($cc, null, null, $index);
                    }
                }

                foreach ($attachments as $attachment) {
                    $filePath = storage_path('app/public/'.$attachment);
                    if (file_exists($filePath)) {
                        $email->addAttachment(
                            base64_encode(file_get_contents($filePath)),
                            'application/octet-stream',
                            basename($attachment),
                            'attachment'
                        );
                    }
                }

                $response = $sendgrid->send($email);
                if ($response->statusCode() >= 400) {
                    $failed += count($chunk);
                    \Illuminate\Support\Facades\Log::error('SendGrid batch error: '.$response->body());
                } else {
                    $sent += count($chunk);
                }
            } catch (\Exception $e) {
                $failed += count($chunk);
                \Illuminate\Support\Facades\Log::error('SendGrid batch exception: '.$e->getMessage());
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * Send a batch via the Nhume API. When the message has no {placeholders}
     * the bulk endpoint is used (up to 1000/request); otherwise each recipient
     * is sent individually so tokens are substituted per person.
     */
    private function sendBatchViaNhume(array $recipients, $subject, $bodyTemplate)
    {
        $nhume = app(\App\Services\Nhume::class);
        if (! $nhume->configured()) {
            \Illuminate\Support\Facades\Log::error('Nhume is not configured (set NHUME_API_KEY and NHUME_FROM).');

            return ['sent' => 0, 'failed' => count($recipients)];
        }

        $sent = 0;
        $failed = 0;
        $personalized = (strpos($subject, '{') !== false) || (strpos($bodyTemplate, '{') !== false);

        if (! $personalized) {
            foreach (array_chunk($recipients, 1000) as $chunk) {
                $list = array_map(fn ($r) => ['to' => $r['email']], $chunk);
                try {
                    $nhume->sendBulk($list, $subject, $bodyTemplate);
                    $sent += count($chunk);
                } catch (\Exception $e) {
                    $failed += count($chunk);
                    \Illuminate\Support\Facades\Log::error('Nhume bulk failed: '.$e->getMessage());
                }
            }

            return ['sent' => $sent, 'failed' => $failed];
        }

        foreach ($recipients as $recipient) {
            $tokens = $recipient['tokens'] ?? [];
            try {
                $nhume->send($recipient['email'], strtr($subject, $tokens), strtr($bodyTemplate, $tokens));
                $sent++;
            } catch (\Exception $e) {
                $failed++;
                \Illuminate\Support\Facades\Log::error('Nhume send failed for '.$recipient['email'].': '.$e->getMessage());
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    private function sendViaSendGrid($to, $subject, $message, $attachments = null)
    {
        // Check if SendGrid package is installed and configured
        if (class_exists('\SendGrid') && config('services.sendgrid.api_key')) {
            return $this->sendWithSendGridAPI($to, $subject, $message, $attachments);
        }

        // Fallback to Laravel Mail (works with any configured mail driver)
        return $this->sendWithLaravelMail($to, $subject, $message, $attachments);
    }

    private function sendWithSendGridAPI($to, $subject, $message, $attachments)
    {
        $apiKey = config('services.sendgrid.api_key');

        $email = new \SendGrid\Mail\Mail;
        $email->setFrom(config('mail.from.address'), config('mail.from.name'));
        $email->setSubject($subject);
        $email->addTo($to);
        $email->addContent('text/html', $message);

        // Add attachments if provided
        if ($attachments && is_array($attachments)) {
            foreach ($attachments as $attachment) {
                if (file_exists(storage_path('app/public/'.$attachment))) {
                    $fileContent = base64_encode(file_get_contents(storage_path('app/public/'.$attachment)));
                    $email->addAttachment(
                        $fileContent,
                        'application/octet-stream',
                        basename($attachment),
                        'attachment'
                    );
                }
            }
        }

        $sendgrid = new \SendGrid($apiKey);
        $response = $sendgrid->send($email);

        if ($response->statusCode() >= 400) {
            throw new \Exception('SendGrid error: '.$response->body());
        }

        return $response;
    }

    private function sendWithLaravelMail($to, $subject, $message, $attachments, $cc = null)
    {
        Mail::send([], [], function ($mail) use ($to, $subject, $message, $attachments, $cc) {
            $mail->to($to)
                ->subject($subject)
                ->html($message);

            if ($cc) {
                $mail->cc($cc);
            }

            // Add attachments if provided
            if ($attachments && is_array($attachments)) {
                foreach ($attachments as $attachment) {
                    $filePath = storage_path('app/public/'.$attachment);
                    if (file_exists($filePath)) {
                        $mail->attach($filePath);
                    }
                }
            }
        });

        return true;
    }

    public function getCampaignStatistics($campaignId)
    {
        $campaign = $this->getCampaignById($campaignId);

        return [
            'total_recipients' => $campaign->total_recipients,
            'sent' => $campaign->sent_count,
            'failed' => $campaign->failed_count,
            'pending' => $campaign->pending_count,
            'progress_percentage' => $campaign->progress_percentage,
            'credits_used' => $campaign->credits_used,
        ];
    }
}
