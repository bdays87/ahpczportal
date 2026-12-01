<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        @page { margin: 28px 32px 48px 32px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .head td { vertical-align: middle; }
        .head { border-bottom: 3px solid #14532d; margin-bottom: 14px; }
        .head td { padding-bottom: 10px; }
        .org { font-size: 13px; font-weight: bold; color: #14532d; text-transform: uppercase; }
        .doc { font-size: 17px; font-weight: bold; text-align: right; text-transform: uppercase; letter-spacing: 1px; }
        .sub { color: #6b7280; font-size: 9px; }
        .right { text-align: right; }
        .nowrap { white-space: nowrap; }
        .grid th { background: #14532d; color: #ffffff; text-align: left; padding: 5px 6px; font-size: 9px; }
        .grid th.right { text-align: right; }
        .grid td { padding: 4px 6px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .grid tr.alt td { background: #f6f8f6; }
        .grid tr.total td { border-top: 2px solid #14532d; border-bottom: 2px solid #14532d; font-weight: bold; }
        .box { border: 1px solid #d1d5db; padding: 8px 10px; }
        .label { color: #6b7280; font-size: 8px; text-transform: uppercase; }
        .footer { position: fixed; bottom: -30px; left: 0; right: 0; font-size: 8px; color: #9ca3af; border-top: 1px solid #e5e7eb; padding-top: 4px; }
        .page:after { content: counter(page); }
        .break { page-break-after: always; }
    </style>
</head>
<body>
    <div class="footer">
        <table><tr>
            <td>{{ config('app.name') }} &middot; Printed {{ \App\Services\Tracking\SessionTracker::local(now(), 'd M Y H:i') }}</td>
            <td class="right">Page <span class="page"></span></td>
        </tr></table>
    </div>
    @yield('content')
</body>
</html>
