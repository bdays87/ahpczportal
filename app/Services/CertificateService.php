<?php

namespace App\Services;

use App\Models\Customerapplication;
use App\Models\Customerregistration;
use Barryvdh\DomPDF\Facade\Pdf;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Builds certificate PDFs as raw bytes, using the same templates the admin
 * "Professional Certificates" screen uses, so the WhatsApp bot (or anything else)
 * can send them without going through a browser download.
 */
class CertificateService
{
    /** Professions that have their own registration certificate template. */
    private const REGISTRATION_TEMPLATES = [
        'RAPID HIV TESTING' => 'certificates.specialcertificates.hivregistrations',
        'STATE  CERTIFIED MEDICAL LABORATORY TECHNICIAN' => 'certificates.specialcertificates.scmltcertificate',
        'STATE  CERTIFIED BLOOD TRANSFUSION TECHNICIAN' => 'certificates.specialcertificates.scbttcertificate',
    ];

    /** $count false is a preview by the Council: it is not released yet and uses none of the practitioner's downloads. */
    public function registrationPdf(Customerregistration $registration, bool $count = true): string
    {
        $registration->loadMissing('customerprofession.customer', 'customerprofession.profession');
        $customer = $registration->customerprofession->customer;
        $professionname = $registration->customerprofession->profession->name ?? '';

        if ($count) {
            $check = CertificateAccess::download($registration, auth()->user());
            if (! $check['ok']) {
                throw new \RuntimeException($check['message']);
            }
        }
        self::ensureSerial($registration);
        $qr = CertificateQr::registration($registration);

        if (config('generalutils.client') == 'AHPCZ') {
            $view = 'certificates.ahpczregistrations';
        } else {
            $view = self::REGISTRATION_TEMPLATES[$professionname] ?? 'certificates.registrations';
        }

        return Pdf::loadView($view, ['qrcode' => $qr, 'data' => $registration])->output();
    }

    /** An approved certificate that was approved before serials existed gets its number the first time it is printed. */
    public static function ensureSerial(Customerregistration $registration): void
    {
        $profession = $registration->customerprofession;
        $type = CertificateNumbers::registrationType($profession);
        if ($registration->status !== 'APPROVED' || ! in_array($type, ['scmlt', 'scbtt'], true) || CertificateNumbers::isSerial($registration->certificatenumber)) {
            return;
        }
        $old = trim((string) $registration->certificatenumber);
        if ($old === '' || $old === $profession->registrationnumber || $old === $profession->customer?->regnumber) {
            $registration->update(['certificatenumber' => CertificateNumbers::next($registration->year, $type)]);
        }
    }

    public function practisingPdf(Customerapplication $application, bool $count = true): string
    {
        $application->loadMissing('customerprofession.customer', 'customerprofession.profession', 'customerprofession.registertype');
        $customer = $application->customerprofession->customer;
        $professionname = strtoupper($application->customerprofession->profession->name ?? '');

        if ($count) {
            $check = CertificateAccess::download($application, auth()->user());
            if (! $check['ok']) {
                throw new \RuntimeException($check['message']);
            }
        }
        $qr = CertificateQr::practising($application);

        if ($professionname === 'RAPID HIV TESTING') {
            $view = 'certificates.specialcertificates.hivpractising';
        } elseif (config('generalutils.client') == 'AHPCZ') {
            $view = 'certificates.ahpczpractising';
        } else {
            $view = 'certificates.practising';
        }

        return Pdf::loadView($view, ['qrcode' => $qr, 'data' => $application])->output();
    }

    private function qr(string $text): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(QrCode::size(300)->format('svg')->generate($text));
    }
}
