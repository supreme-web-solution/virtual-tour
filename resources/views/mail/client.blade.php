<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $emailSubject }}</title>
</head>
<body style="margin:0;padding:24px;background:#ffffff;color:#1f2937;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.6;">
    <div style="max-width:600px;">
        @foreach (preg_split("/\R{2,}/", trim($messageBody)) as $paragraph)
            <p style="margin:0 0 16px;">{!! nl2br(e($paragraph)) !!}</p>
        @endforeach
        <p style="margin:24px 0;">
            <a href="{{ $buttonUrl }}" style="display:inline-block;padding:12px 22px;border-radius:8px;background:{{ $accentColor && preg_match('/^#[0-9a-fA-F]{6}$/', $accentColor) ? $accentColor : '#0f766e' }};color:#ffffff;text-decoration:none;font-weight:600;">{{ $buttonLabel }}</a>
        </p>
        <p style="margin:32px 0 0;padding-top:12px;border-top:1px solid #e5e7eb;color:#9ca3af;font-size:12px;">
            Sent by {{ $agencyName }}. If the button doesn't work, open {{ $buttonUrl }}
        </p>
    </div>
</body>
</html>
