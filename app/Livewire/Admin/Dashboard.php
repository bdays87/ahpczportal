<?php

namespace App\Livewire\Admin;

use App\Models\Customerapplication;
use App\Models\Customerregistration;
use App\Models\Invoice;
use Livewire\Component;

class Dashboard extends Component
{
    public $breadcrumbs = [];

    public function mount(): void
    {
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home'],
        ];
    }

    public bool $walletLoaded = false;

    public ?array $wallet = null;

    public ?string $walletError = null;

    /** Read the Nhume wallet after the page shows, so a slow API never delays the dashboard. */
    public function loadWallet(bool $fresh = false): void
    {
        $this->walletLoaded = true;
        $this->wallet = null;
        $this->walletError = null;

        $nhume = app(\App\Services\Nhume::class);
        if (empty(config('services.nhume.api_key'))) {
            return;
        }

        try {
            if ($fresh) {
                \Illuminate\Support\Facades\Cache::forget('nhume.wallet');
            }
            $usage = \Illuminate\Support\Facades\Cache::remember('nhume.wallet', 300, fn () => $nhume->usage());

            $credits = collect($usage['credits'] ?? [])->map(fn ($c) => [
                'type' => ucfirst(strtolower((string) ($c['type'] ?? 'Credits'))),
                'remaining' => (int) ($c['remaining'] ?? 0),
            ])->values();

            $this->wallet = [
                'total' => (int) $credits->sum('remaining'),
                'credits' => $credits->all(),
            ];
        } catch (\Throwable $e) {
            $this->walletError = 'Could not read the Nhume wallet.';
        }
    }

    // Application Statistics
    public function getApplicationStatsProperty()
    {
        $currentYear = date('Y');

        return [
            'total' => Customerapplication::where('year', $currentYear)->count(),
            'pending' => Customerapplication::where('year', $currentYear)->where('status', 'PENDING')->count(),
            'awaiting' => Customerapplication::where('year', $currentYear)->where('status', 'AWAITING')->count(),
            'approved' => Customerapplication::where('year', $currentYear)->where('status', 'APPROVED')->count(),
            'rejected' => Customerapplication::where('year', $currentYear)->where('status', 'REJECTED')->count(),
        ];
    }

    // Registration Statistics
    public function getRegistrationStatsProperty()
    {
        $currentYear = date('Y');

        return [
            'total' => Customerregistration::where('year', $currentYear)->count(),
            'pending' => Customerregistration::where('year', $currentYear)->where('status', 'PENDING')->count(),
            'awaiting' => Customerregistration::where('year', $currentYear)->where('status', 'AWAITING')->count(),
            'approved' => Customerregistration::where('year', $currentYear)->where('status', 'APPROVED')->count(),
            'rejected' => Customerregistration::where('year', $currentYear)->where('status', 'REJECTED')->count(),
        ];
    }

    // Invoice Statistics
    public function getInvoiceStatsProperty()
    {
        $currentYear = date('Y');

        return [
            'total' => Invoice::where('year', $currentYear)->count(),
            'total_amount' => Invoice::where('year', $currentYear)->sum('amount'),
            'paid' => Invoice::where('year', $currentYear)->where('status', 'PAID')->count(),
            'paid_amount' => Invoice::where('year', $currentYear)->where('status', 'PAID')->sum('amount'),
            'pending' => Invoice::where('year', $currentYear)->whereIn('status', ['PENDING', 'AWAITING'])->count(),
            'pending_amount' => Invoice::where('year', $currentYear)->whereIn('status', ['PENDING', 'AWAITING'])->sum('amount'),
        ];
    }

    // Recent Applications
    public function getRecentApplicationsProperty()
    {
        return Customerapplication::with([
            'customerprofession.customer',
            'customerprofession.profession',
            'customerprofession.registertype',
            'applicationtype',
        ])
            ->whereHas('customerprofession.customer')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();
    }

    public function render()
    {
        return view('livewire.admin.dashboard', [
            'applicationStats' => $this->applicationStats,
            'registrationStats' => $this->registrationStats,
            'invoiceStats' => $this->invoiceStats,
            'recentApplications' => $this->recentApplications,
        ]);
    }
}
