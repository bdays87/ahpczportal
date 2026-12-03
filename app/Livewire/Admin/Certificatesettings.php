<?php

namespace App\Livewire\Admin;

use App\Models\Currency;
use App\Services\CertificateAccess;
use Livewire\Component;
use Mary\Traits\Toast;

/** How many times a certificate can be downloaded, and what extra downloads cost. */
class Certificatesettings extends Component
{
    use Toast;

    public $breadcrumbs = [];

    public $limit_enabled = true;

    public $free_downloads_registration;

    public $free_downloads_practising;

    public $reprint_fee_registration;

    public $reprint_fee_practising;

    public $extra_downloads;

    public $currency_id;

    public function mount()
    {
        abort_unless(auth()->user()?->can('certificatesettings.access'), 403);
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home', 'link' => route('dashboard')],
            ['label' => 'Certificate downloads'],
        ];
        $this->limit_enabled = CertificateAccess::setting('limit_enabled') === '1';
        foreach (['free_downloads_registration', 'free_downloads_practising', 'reprint_fee_registration', 'reprint_fee_practising', 'extra_downloads'] as $k) {
            $this->$k = CertificateAccess::setting($k);
        }
        $this->currency_id = CertificateAccess::currencyId();
    }

    public function save()
    {
        abort_unless(auth()->user()?->can('certificatesettings.modify'), 403);
        $this->validate([
            'free_downloads_registration' => 'required|integer|min:0',
            'free_downloads_practising' => 'required|integer|min:0',
            'reprint_fee_registration' => 'required|numeric|min:0',
            'reprint_fee_practising' => 'required|numeric|min:0',
            'extra_downloads' => 'required|integer|min:1',
            'currency_id' => 'required|exists:currencies,id',
        ]);
        CertificateAccess::save('limit_enabled', $this->limit_enabled ? '1' : '0');
        foreach (['free_downloads_registration', 'free_downloads_practising', 'reprint_fee_registration', 'reprint_fee_practising', 'extra_downloads', 'currency_id'] as $k) {
            CertificateAccess::save($k, $this->$k);
        }
        $this->success('Saved.');
    }

    public function render()
    {
        return view('livewire.admin.certificatesettings', ['currencies' => Currency::orderBy('name')->get()]);
    }
}
