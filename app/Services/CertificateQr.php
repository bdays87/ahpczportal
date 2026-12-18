<?php

namespace App\Services;

use App\Models\Customerapplication;
use App\Models\Customerregistration;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * What a certificate's QR code says. Scanning shows the details below and a link to the Council's
 * list of registered practitioners, searched for this practitioner, so anyone can check them independently.
 */
class CertificateQr
{
    public static function registration(Customerregistration $registration): string
    {
        $registration->loadMissing('customerprofession.customer', 'customerprofession.registertype');
        $profession = $registration->customerprofession;
        $number = self::number($profession);

        return self::image(implode("\n", [
            'Practitioner: '.self::name($profession),
            'Registration number: '.$number,
            'Register: '.self::register($profession),
            'Date of registration: '.($registration->registrationdate ? \Carbon\Carbon::parse($registration->registrationdate)->format('d F Y') : ''),
            'Verify: '.self::link($number),
        ]));
    }

    public static function practising(Customerapplication $application): string
    {
        $application->loadMissing('customerprofession.customer', 'customerprofession.registertype');
        $profession = $application->customerprofession;
        $number = self::number($profession);

        $from = $application->registration_date ? \Carbon\Carbon::parse($application->registration_date)->format('d F Y') : null;
        $to = $application->certificate_expiry_date ? \Carbon\Carbon::parse($application->certificate_expiry_date)->format('d F Y') : '';

        return self::image(implode("\n", [
            'Practitioner: '.self::name($profession),
            'Registration number: '.$number,
            'Register: '.self::register($profession),
            'Valid: '.($from ? $from.' to ' : 'until ').$to,
            'Verify: '.self::link($number),
        ]));
    }

    /** The public list of registered practitioners, opened already searched for this practitioner. */
    public static function link(?string $number): string
    {
        return rtrim(config('certificates.portal_url'), '/').route('practitionerlist.index', array_filter(['search' => $number]), false);
    }

    private static function number($profession): string
    {
        return (string) ($profession->registrationnumber ?: $profession->customer->regnumber);
    }

    private static function register($profession): string
    {
        return (string) ($profession->registertype->name ?? '');
    }

    private static function name($profession): string
    {
        return trim($profession->customer->name.' '.$profession->customer->surname);
    }

    private static function image(string $text): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(QrCode::size(300)->format('svg')->errorCorrection('M')->generate($text));
    }
}
