<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\Customerapplication;
use App\Models\Customerregistration;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;

/**
 * Who may download a certificate, and how often. A certificate is downloadable once the Council has released it.
 * Each certificate then has a number of free downloads; after that a reprint fee buys more (like a lost-certificate fee).
 * Staff are never limited, but their downloads are logged.
 */
class CertificateAccess
{
    public const REPRINT = 'Certificate Reprint';

    public const DEFAULTS = [
        'limit_enabled' => '1',
        'free_downloads_registration' => '2',
        'free_downloads_practising' => '2',
        'reprint_fee_registration' => '10',
        'reprint_fee_practising' => '10',
        'extra_downloads' => '1',
        'currency_id' => '',
    ];

    public static function setting(string $key): string
    {
        $value = DB::table('certificate_settings')->where('key', $key)->value('value');

        return $value !== null && $value !== '' ? (string) $value : (self::DEFAULTS[$key] ?? '');
    }

    public static function save(string $key, $value): void
    {
        DB::table('certificate_settings')->updateOrInsert(['key' => $key], ['value' => (string) $value, 'updated_at' => now(), 'created_at' => now()]);
    }

    public static function currencyId(): ?int
    {
        return (int) (self::setting('currency_id') ?: Currency::orderBy('id')->value('id')) ?: null;
    }

    public static function typeOf($certificate): string
    {
        return $certificate instanceof Customerapplication ? 'practising' : 'registration';
    }

    public static function released($certificate): bool
    {
        return $certificate->status === 'APPROVED'
            && (! config('certificates.council_release') || $certificate->council_released_at !== null);
    }

    public static function isStaff($user): bool
    {
        return $user && (int) $user->accounttype_id === 1;
    }

    /** @return array{used:int, allowed:int, remaining:int, unlimited:bool} */
    public static function status($certificate): array
    {
        $type = self::typeOf($certificate);
        $used = DB::table('certificate_downloads')->where('certificate_type', $type)->where('certificate_id', $certificate->id)->where('counted', true)->count();
        $bought = (int) DB::table('certificate_reprints')->join('invoices', 'invoices.id', '=', 'certificate_reprints.invoice_id')
            ->where('certificate_type', $type)->where('certificate_id', $certificate->id)->where('invoices.status', 'PAID')->sum('extra_downloads');
        $unlimited = self::setting('limit_enabled') !== '1';
        $allowed = (int) self::setting('free_downloads_'.$type) + $bought;

        return ['used' => $used, 'allowed' => $allowed, 'remaining' => max(0, $allowed - $used), 'unlimited' => $unlimited];
    }

    /**
     * Checks the download may go ahead and, if so, counts it.
     *
     * @return array{ok:bool, message:string}
     */
    public static function download($certificate, $user): array
    {
        if (! self::released($certificate)) {
            return ['ok' => false, 'message' => 'This certificate has not been released by the Council yet.'];
        }

        $type = self::typeOf($certificate);
        $staff = self::isStaff($user);
        $status = self::status($certificate);

        if (! $staff && ! $status['unlimited'] && $status['remaining'] < 1) {
            $invoice = self::reprintInvoice($certificate, $user);

            return ['ok' => false, 'message' => 'You have used all '.$status['allowed'].' downloads of this certificate. To download it again, pay the reprint fee of '
                .($invoice ? $invoice->currency?->name.' '.number_format($invoice->amount, 2) : '').' (invoice '.($invoice->invoice_number ?? '').') and then download again.'];
        }

        DB::table('certificate_downloads')->insert([
            'certificate_type' => $type, 'certificate_id' => $certificate->id, 'user_id' => $user?->id,
            'counted' => ! $staff, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['ok' => true, 'message' => ''];
    }

    /** The unpaid reprint invoice for this certificate, made if there is none. */
    public static function reprintInvoice($certificate, $user): ?Invoice
    {
        $type = self::typeOf($certificate);
        $existing = Invoice::with('currency')->whereIn('id', DB::table('certificate_reprints')->where('certificate_type', $type)
            ->where('certificate_id', $certificate->id)->pluck('invoice_id'))->whereIn('status', ['PENDING', 'AWAITING'])->first();
        if ($existing) {
            return $existing;
        }

        $certificate->loadMissing('customerprofession');
        $profession = $certificate->customerprofession;
        $currency = self::currencyId();
        if (! $profession || ! $currency) {
            return null;
        }

        return DB::transaction(function () use ($certificate, $profession, $type, $currency, $user) {
            $invoice = Invoice::create([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'customer_id' => $profession->customer_id,
                'source' => 'customerprofession',
                'source_id' => $profession->id,
                'description' => self::REPRINT,
                'invoice_number' => Invoice::NUMBER_PREFIX.'0',
                'amount' => (float) self::setting('reprint_fee_'.$type),
                'currency_id' => $currency,
                'year' => date('Y'),
                'status' => 'PENDING',
                'createdby' => $user?->id,
            ]);
            DB::table('certificate_reprints')->insert([
                'invoice_id' => $invoice->id, 'certificate_type' => $type, 'certificate_id' => $certificate->id,
                'extra_downloads' => max(1, (int) self::setting('extra_downloads')), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $invoice->load('currency');
        });
    }
}
