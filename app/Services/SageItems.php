<?php

namespace App\Services;

use App\Models\Customerapplication;
use App\Models\Invoice;
use App\Models\Otherapplication;
use App\Models\SageItemCode;
use Illuminate\Support\Collection;

/**
 * Which Sage item an invoice is posted under. Finance sets the codes on the Sage items page; the most
 * specific one that matches wins (kind + profession, kind + service, kind, then the default).
 */
class SageItems
{
    /** The fee types a code can be set for, in the order shown. */
    public const KINDS = [
        'default' => 'Everything else (default)',
        'new_application' => 'New application (registration of a practitioner)',
        'renewal' => 'Subscription',
        'maintenance' => 'Maintenance',
        'assessment' => 'Qualification assessment',
        'registration' => 'Registration (students, and older invoices)',
        'reprint' => 'Certificate reprint (extra downloads)',
    ];

    /** Kinds that may differ by profession. */
    public const BY_PROFESSION = ['new_application', 'renewal', 'maintenance', 'registration'];

    private ?Collection $rows = null;

    public function forget(): void
    {
        $this->rows = null;
    }

    private function rows(): Collection
    {
        return $this->rows ??= SageItemCode::all();
    }

    /** @return array{kind:string,service:?int} */
    public function classify(Invoice $invoice): array
    {
        if ($invoice->source === 'customerprofession') {
            return ['kind' => match ($invoice->description) {
                'New Application' => 'new_application',
                'Qualification Assessment' => 'assessment',
                'Registration' => 'registration',
                CertificateAccess::REPRINT => 'reprint',
                default => 'default',
            }, 'service' => null];
        }
        if ($invoice->source === 'customerapplication') {
            $type = Customerapplication::whereKey($invoice->source_id)->value('applicationtype_id');

            return ['kind' => (int) $type === 3 ? 'maintenance' : 'renewal', 'service' => null];
        }
        if ($invoice->source === 'otherapplication') {
            return ['kind' => 'service', 'service' => Otherapplication::whereKey($invoice->source_id)->value('otherservice_id')];
        }

        return ['kind' => 'default', 'service' => null];
    }

    /** @return array{code:?string,tax:?string,kind:string,matched:bool,label:string} */
    public function resolve(Invoice $invoice): array
    {
        ['kind' => $kind, 'service' => $service] = $this->classify($invoice);
        // The kind of profession (e.g. Clinical Scientist), not the practitioner's own record
        $profession = ($id = $invoice->professionId()) ? (int) \App\Models\Customerprofession::whereKey($id)->value('profession_id') ?: null : null;
        $service = $service ? (int) $service : null;

        $find = fn (string $k, ?int $p, ?int $s) => $this->rows()->first(fn ($r) => $r->kind === $k
            && ($r->profession_id ? (int) $r->profession_id : null) === $p && ($r->otherservice_id ? (int) $r->otherservice_id : null) === $s);

        $row = ($profession ? $find($kind, $profession, null) : null)
            ?? ($service ? $find($kind, null, (int) $service) : null)
            ?? $find($kind, null, null)
            ?? $find('default', null, null);

        return ['code' => $row?->item_code, 'tax' => $row?->tax_code ?: $find('default', null, null)?->tax_code, 'kind' => $kind, 'matched' => $row !== null,
            'label' => self::KINDS[$kind] ?? 'Service', 'profession' => $profession, 'service' => $service];
    }

    /** What to show beside an invoice: the code it will use. */
    public function describe(Invoice $invoice): string
    {
        $r = $this->resolve($invoice);

        return $r['matched'] ? $r['code'] : 'No Sage item set';
    }
}
