<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Certificate of Registration</title>
<style>
@page { size: A4 portrait; margin: 0; }
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: "Times New Roman", Times, serif; width: 210mm; height: 297mm; overflow: hidden; color: #111; }
/* One continuous border colour */
.b-outer { position: absolute; top: 5mm; left: 5mm; right: 5mm; bottom: 5mm; border: 5px solid #1f3a68; }
.b-inner { position: absolute; top: 10mm; left: 10mm; right: 10mm; bottom: 10mm; border: 1.5px solid #1f3a68; }
.watermark { position: absolute; top: 50%; left: 50%; width: 125mm; height: 125mm; margin-top: -62mm; margin-left: -62mm; opacity: 0.09; }
.page { position: absolute; top: 14mm; left: 18mm; right: 18mm; bottom: 14mm; }
.top { text-align: center; }
.serial { text-align: right; font-size: 9pt; font-weight: bold; }
.serial span { color: #d00000; font-size: 14pt; letter-spacing: 0.4mm; }
.crest { width: 30mm; height: 30mm; object-fit: contain; margin: 2mm auto 3mm; display: block; }
.council { font-size: 15pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5mm; line-height: 1.3; }
.contact { font-size: 8pt; color: #444; margin-top: 2mm; line-height: 1.5; }
.rule { border: none; border-top: 1.5px solid #1f3a68; margin: 5mm 0; }
.rule2 { border: none; border-top: 0.5px solid #1f3a68; margin: -4mm 0 6mm; }
.title { font-size: 22pt; font-weight: bold; color: #1f3a68; text-align: center; letter-spacing: 0.8mm; text-transform: uppercase; }
.act { font-size: 9pt; text-align: center; margin-top: 1mm; letter-spacing: 0.4mm; }
.certify { text-align: center; font-style: italic; font-size: 12pt; margin: 7mm 0 3mm; }
.holder { text-align: center; font-size: 19pt; font-weight: bold; text-transform: uppercase; color: #1f3a68; border-bottom: 1px solid #1f3a68; padding-bottom: 2mm; margin: 0 8mm 6mm; }
.details { width: 100%; border-collapse: collapse; margin-top: 3mm; }
.details td { padding: 2.6mm 2mm; font-size: 11.5pt; vertical-align: top; border-bottom: 1px dotted #777; }
.details .lbl { width: 42%; color: #444; }
.details .val { font-weight: bold; }
.foot { position: absolute; left: 0; right: 0; bottom: 0; }
.ft { width: 100%; border-collapse: collapse; }
.ft td { vertical-align: bottom; padding: 0; }
.qr { width: 24mm; height: 24mm; display: block; }
.date { font-size: 10pt; font-weight: bold; margin-top: 2mm; }
.sig { width: 42mm; height: 17mm; object-fit: contain; display: block; margin-left: auto; }
.sigline { border-top: 1px solid #111; padding-top: 1mm; text-align: right; font-size: 9pt; font-weight: bold; text-transform: uppercase; }
.sigsub { font-size: 6.5pt; text-transform: uppercase; text-align: right; margin-top: 1px; }
</style>
</head>
<body>
<div class="b-outer"></div>
<div class="b-inner"></div>
<img class="watermark" src="{{ public_path('logo/mlcscz.png') }}" alt="">

<div class="page">
    <div class="top">
        <div class="serial">Serial No. <span>{{ $data->certificate_number }}</span></div>
        <img class="crest" src="{{ public_path('logo/mlcscz.png') }}" alt="Crest">
        <div class="council">{{ config('app.title') }}</div>
        <div class="contact">
            {{ config('app.address') }} &nbsp;|&nbsp; Tel: {{ config('app.phone') }}<br>
            Email: {{ config('app.email') }} &nbsp;|&nbsp; P.O. Box {{ config('app.po_box') }}
        </div>
    </div>

    <hr class="rule">
    <hr class="rule2">

    <div class="title">Certificate of Registration</div>
    <div class="act">HEALTH PROFESSIONS ACT (CHAPTER 27:19)</div>

    <div class="certify">This is to certify that</div>
    <div class="holder">{{ $data->tradename ?: trim($data->customer->name.' '.$data->customer->surname) }}</div>

    <table class="details">
        <tr><td class="lbl">Registered to</td><td class="val">{{ trim($data->customer->name.' '.$data->customer->surname) }}</td></tr>
        <tr><td class="lbl">Registration number</td><td class="val">{{ $data->customer->regnumber }}</td></tr>
        <tr><td class="lbl">Service</td><td class="val">{{ $data->otherservice->name }}</td></tr>
        @if ($data->customerprofession)
        <tr><td class="lbl">Profession</td><td class="val">{{ $data->customerprofession->profession->name }}</td></tr>
        @endif
        <tr><td class="lbl">Period</td><td class="val">{{ $data->period }}</td></tr>
        <tr><td class="lbl">Conditions</td><td>N/A</td></tr>
        <tr><td class="lbl">This certificate expires on</td><td class="val">{{ $data->certificate_expiry_date }}</td></tr>
    </table>

    <div class="foot">
        <table class="ft">
            <tr>
                <td style="width:45%">
                    <img class="qr" src="{{ $qrcode }}" alt="QR Code">
                    <div class="date">DATE: {{ $data->registration_date ? \Carbon\Carbon::parse($data->registration_date)->format('d F Y') : '' }}</div>
                </td>
                <td style="width:55%">
                    <img class="sig" src="{{ public_path('imgs/signature.png') }}" alt="Signature">
                    <div class="sigline">Registrar</div>
                    <div class="sigsub">{{ config('app.title') }}</div>
                </td>
            </tr>
        </table>
    </div>
</div>
</body>
</html>
