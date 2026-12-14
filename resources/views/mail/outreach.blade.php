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
        <p style="margin:32px 0 0;padding-top:12px;border-top:1px solid #e5e7eb;color:#9ca3af;font-size:12px;">
            Sent by {{ $agencyName }}. Don't want emails like this? <a href="{{ $unsubscribeUrl }}" style="color:#9ca3af;">Unsubscribe</a>.
        </p>
    </div>
</body>
</html>
