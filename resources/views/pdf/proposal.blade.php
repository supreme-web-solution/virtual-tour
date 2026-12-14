@php
    $content = $document['content'];
    $paragraphs = fn (string $text): array => array_values(array_filter(array_map('trim', preg_split('/\R\s*\R/', $text) ?: [])));
    $longDate = fn (?string $date): string => $date ? \Illuminate\Support\Carbon::parse($date)->isoFormat('D MMMM YYYY') : '';
    $contact = array_values(array_filter([$agency['email'], $agency['phone'], $agency['website']]));
    $preparedFor = implode(', ', array_filter([$document['recipient_name'], $document['business']]));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $document['title'] }}</title>
    <style>
        @page { margin: 44px 0 48px; }
        body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 10.5pt; line-height: 1.55; color: #334155; }
        .bar { position: fixed; top: -44px; left: 0; right: 0; height: 8px; background: {{ $accent }}; }
        .page { padding: 0 48px; }
        .section { page-break-inside: avoid; }
        .header { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
        .header td { vertical-align: top; }
        .logo { max-height: 48px; max-width: 180px; }
        .agency-name { font-size: 15pt; font-weight: bold; color: {{ $accent }}; }
        .contact { text-align: right; font-size: 8.5pt; color: #64748b; }
        .eyebrow { font-size: 8pt; font-weight: bold; letter-spacing: 2px; text-transform: uppercase; color: {{ $accent }}; margin: 0 0 4px; }
        h1 { font-size: 21pt; line-height: 1.2; color: #0f172a; margin: 0 0 6px; }
        .meta { font-size: 9pt; color: #64748b; margin: 0 0 26px; }
        h2 { font-size: 9.5pt; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: #0f172a; margin: 22px 0 8px; }
        p { margin: 0 0 8px; }
        ul { margin: 0; padding-left: 16px; }
        li { margin-bottom: 4px; }
        .columns { width: 100%; border-collapse: collapse; }
        .columns td { width: 50%; vertical-align: top; padding-right: 18px; }
        .items { width: 100%; border-collapse: collapse; page-break-inside: avoid; }
        .items td { padding: 9px 0; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .items .price { text-align: right; white-space: nowrap; width: 30%; }
        .item-name { font-weight: bold; color: #0f172a; }
        .item-description { font-size: 8.5pt; color: #64748b; }
        .total td { border-bottom: 0; padding-top: 12px; font-weight: bold; color: #0f172a; }
        .total .price { font-size: 14pt; color: {{ $accent }}; }
        .terms { font-size: 9pt; color: #64748b; }
        .accepted { margin-top: 26px; padding: 12px 14px; border: 1px solid #a7f3d0; background: #ecfdf5; color: #065f46; font-size: 9.5pt; }
        .link { margin-top: 26px; font-size: 8.5pt; color: #64748b; }
        .link a { color: {{ $accent }}; }
    </style>
</head>
<body>
    <div class="bar"></div>
    <div class="page">
        <table class="header">
            <tr>
                <td>
                    @if ($logo)
                        <img src="{{ $logo }}" alt="{{ $agency['name'] }}" class="logo">
                    @else
                        <span class="agency-name">{{ $agency['name'] }}</span>
                    @endif
                </td>
                <td class="contact">
                    @if ($logo)
                        <strong style="color:#334155;">{{ $agency['name'] }}</strong><br>
                    @endif
                    @foreach ($contact as $line)
                        {{ $line }}<br>
                    @endforeach
                </td>
            </tr>
        </table>

        <p class="eyebrow">Proposal</p>
        <h1>{{ $document['title'] }}</h1>
        <p class="meta">
            @if ($preparedFor)
                Prepared for <strong style="color:#334155;">{{ $preparedFor }}</strong> &middot;
            @endif
            {{ $longDate($document['created_at']) }}
            @if ($document['valid_until'])
                &middot; Valid until {{ $longDate($document['valid_until']) }}
            @endif
        </p>

        @if (trim($content['overview']) !== '')
            <div class="section">
                <h2>Overview</h2>
                @foreach ($paragraphs($content['overview']) as $paragraph)
                    <p>{!! nl2br(e($paragraph)) !!}</p>
                @endforeach
            </div>
        @endif

        @if (trim($content['solution']) !== '')
            <div class="section">
                <h2>Our recommendation</h2>
                @foreach ($paragraphs($content['solution']) as $paragraph)
                    <p>{!! nl2br(e($paragraph)) !!}</p>
                @endforeach
            </div>
        @endif

        @if ($content['scope'] !== [] || $content['deliverables'] !== [])
            <table class="columns">
                <tr>
                    @if ($content['scope'] !== [])
                        <td>
                            <h2>Scope of work</h2>
                            <ul>
                                @foreach ($content['scope'] as $line)
                                    <li>{{ $line }}</li>
                                @endforeach
                            </ul>
                        </td>
                    @endif
                    @if ($content['deliverables'] !== [])
                        <td>
                            <h2>What you get</h2>
                            <ul>
                                @foreach ($content['deliverables'] as $line)
                                    <li>{{ $line }}</li>
                                @endforeach
                            </ul>
                        </td>
                    @endif
                </tr>
            </table>
        @endif

        <div class="section">
            <h2>Investment</h2>
            <table class="items">
                @foreach ($document['items'] as $item)
                    <tr>
                        <td>
                            <div class="item-name">{{ $item['name'] }}</div>
                            @if ($item['description'])
                                <div class="item-description">{{ $item['description'] }}</div>
                            @endif
                        </td>
                        <td class="price">{{ $money((int) $item['price_cents']) }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td>Total</td>
                    <td class="price">{{ $money((int) $document['total_cents']) }}</td>
                </tr>
            </table>
        </div>

        @if (trim($content['timeline']) !== '')
            <div class="section">
                <h2>Timeline</h2>
                <p>{!! nl2br(e($content['timeline'])) !!}</p>
            </div>
        @endif

        @if (trim($content['payment_terms']) !== '')
            <div class="section">
                <h2>Payment terms</h2>
                <p>{!! nl2br(e($content['payment_terms'])) !!}</p>
            </div>
        @endif

        @if (trim($content['terms']) !== '')
            <div class="section">
                <h2>Terms</h2>
                <p class="terms">{!! nl2br(e($content['terms'])) !!}</p>
            </div>
        @endif

        @if ($status->value === 'accepted')
            <div class="accepted">
                Accepted by <strong>{{ $proposal->accepted_by }}</strong> on {{ $longDate($proposal->responded_at?->toIso8601String()) }}.
            </div>
        @elseif ($status->isOpen())
            <p class="link">To accept this proposal, open <a href="{{ $proposal->publicUrl() }}">{{ $proposal->publicUrl() }}</a></p>
        @endif
    </div>
</body>
</html>
