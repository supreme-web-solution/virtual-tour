<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->number }}</title>
    <style>
        @page { margin: 48px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #334155; }
        h1 { font-size: 22px; color: {{ $accent }}; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        .items th { text-align: left; border-bottom: 2px solid {{ $accent }}; padding: 6px 0; }
        .items td { border-bottom: 1px solid #e2e8f0; padding: 8px 0; }
        .right { text-align: right; }
        .total { font-size: 16px; font-weight: bold; }
        .box { margin-top: 24px; background: #f8fafc; padding: 12px; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td>
                <h1>{{ $agency['name'] }}</h1>
                <div>{{ $agency['email'] }}</div>
                <div>{{ $agency['phone'] }}</div>
            </td>
            <td class="right">
                <h1>{{ $invoice->status->value === 'paid' ? 'Receipt' : 'Invoice' }}</h1>
                <div>{{ $invoice->number }}</div>
                <div>Date: {{ $invoice->created_at?->format('j F Y') }}</div>
                <div>Due: {{ $invoice->due_on->format('j F Y') }}</div>
            </td>
        </tr>
    </table>

    <p><strong>Billed to</strong><br>{{ $invoice->client->name }}@if ($invoice->client->email)<br>{{ $invoice->client->email }}@endif</p>

    <table class="items">
        <tr><th>Description</th><th class="right">Qty</th><th class="right">Price</th><th class="right">Amount</th></tr>
        @foreach ($invoice->items as $item)
            <tr>
                <td>{{ $item['description'] }}</td>
                <td class="right">{{ $item['quantity'] }}</td>
                <td class="right">{{ $money($item['unit_cents']) }}</td>
                <td class="right">{{ $money($item['quantity'] * $item['unit_cents']) }}</td>
            </tr>
        @endforeach
        <tr><td colspan="3" class="right total">Total</td><td class="right total">{{ $money($invoice->total_cents) }}</td></tr>
    </table>

    @if ($invoice->status->value === 'paid')
        <div class="box"><strong>Paid</strong> on {{ $invoice->paid_at?->format('j F Y') }}. Thank you.</div>
    @elseif ($invoice->status->value === 'void')
        <div class="box"><strong>This invoice has been cancelled.</strong></div>
    @elseif ($settings['payment_link'] || $settings['instructions'])
        <div class="box">
            <strong>How to pay</strong>
            @if ($settings['payment_link'])<div>Online: <a href="{{ $settings['payment_link'] }}">{{ $settings['payment_link'] }}</a></div>@endif
            @if ($settings['instructions'])<div>{!! nl2br(e($settings['instructions'])) !!}</div>@endif
            <div>Please quote {{ $invoice->number }}.</div>
        </div>
    @endif

    @if ($invoice->notes)
        <p>{!! nl2br(e($invoice->notes)) !!}</p>
    @endif
</body>
</html>
