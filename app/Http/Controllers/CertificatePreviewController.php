<?php

namespace App\Http\Controllers;

use App\Models\Customerapplication;
use App\Models\Customerregistration;
use App\Services\CertificateService;

/** The Council looks at a certificate before releasing it. Not counted as a download. */
class CertificatePreviewController extends Controller
{
    public function show(string $type, int $id, CertificateService $certificates)
    {
        abort_unless(auth()->user()?->can('councilrelease.access'), 403);

        if ($type === 'practising') {
            $pdf = $certificates->practisingPdf(Customerapplication::findOrFail($id), false);
        } else {
            $pdf = $certificates->registrationPdf(Customerregistration::findOrFail($id), false);
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="preview.pdf"']);
    }
}
