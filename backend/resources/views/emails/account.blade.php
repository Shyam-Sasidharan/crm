<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $subject }}</title>
<style>
@media (max-width: 480px) {
  .card { padding: 24px 20px !important; }
  .button { display: block !important; text-align: center !important; }
}
</style>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:'Segoe UI',Helvetica,Arial,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;">
<tr><td align="center" style="padding:32px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">
<tr><td style="background:#1d4ed8;border-radius:8px 8px 0 0;padding:20px 32px;color:#ffffff;font-size:18px;font-weight:600;">{{ $brand }}</td></tr>
<tr><td class="card" style="background:#ffffff;border:1px solid #e2e8f0;border-top:0;border-radius:0 0 8px 8px;padding:32px;">
<h1 style="margin:0 0 20px;font-size:22px;line-height:1.3;font-weight:600;">{{ $heading }}</h1>
@if ($name)
<p style="margin:0 0 14px;font-size:15px;line-height:1.6;">Hello {{ $name }},</p>
@endif
@foreach ($lines as $line)
<p style="margin:0 0 14px;font-size:15px;line-height:1.6;overflow-wrap:anywhere;">{{ $line }}</p>
@endforeach
@if ($action)
<p style="margin:26px 0;"><a class="button" href="{{ $action[1] }}" style="display:inline-block;background:#1d4ed8;color:#ffffff;text-decoration:none;font-size:15px;font-weight:600;padding:12px 24px;border-radius:6px;">{{ $action[0] }}</a></p>
@endif
@foreach ($notes as $note)
<p style="margin:0 0 8px;font-size:13px;line-height:1.6;color:#475569;overflow-wrap:anywhere;">{{ $note }}</p>
@endforeach
@if ($action)
<p style="margin:20px 0 0;padding-top:16px;border-top:1px solid #e2e8f0;font-size:12px;line-height:1.6;color:#475569;">If the button does not work, copy this address into your browser:<br><a href="{{ $action[1] }}" style="color:#1d4ed8;overflow-wrap:anywhere;word-break:break-all;">{{ $action[1] }}</a></p>
@endif
</td></tr>
<tr><td align="center" style="padding:18px 12px;font-size:12px;line-height:1.6;color:#475569;">&copy; {{ date('Y') }} {{ $brand }}. This is an automatic message about your CRM account.</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
