<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Household Invoice {{ $order->reference }}</title>
    <style>
        @page { margin: 0; }
        * { box-sizing: border-box; }
        body {
            font-family: DejaVu Sans, sans-serif;
            color: #0f172a;
            font-size: 11px;
            line-height: 1.45;
            margin: 0;
            background: #f7f8fb;
        }
        .brand-header {
            background: #141d35;
            color: #ffffff;
            padding: 24px 32px 22px;
        }
        .brand-header-table { width: 100%; border-collapse: collapse; }
        .brand-header-table td { vertical-align: middle; }
        .brand-logo { height: 38px; width: auto; display: block; }
        .brand-logo-fallback { font-size: 18px; font-weight: 700; letter-spacing: 0.04em; color: #ffffff; }
        .brand-company { padding-left: 12px; font-size: 13px; font-weight: 700; line-height: 1.3; }
        .brand-company-sub { display: block; margin-top: 3px; font-size: 10px; font-weight: 400; color: rgba(255,255,255,0.78); }
        .invoice-badge { text-align: right; }
        .invoice-badge-label { font-size: 9px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: rgba(255,255,255,0.72); }
        .invoice-badge-value { margin-top: 4px; font-size: 16px; font-weight: 700; color: #ffffff; }
        .content { padding: 24px 32px 28px; }
        .intro { margin: 0 0 16px; color: #475569; font-size: 11px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        .meta td { padding: 4px 0; vertical-align: top; }
        .meta .label { color: #64748b; width: 120px; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.lines th {
            text-align: left;
            font-size: 9px;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #64748b;
            border-bottom: 1px solid #e2e8f0;
            padding: 8px 6px;
        }
        table.lines td {
            border-bottom: 1px solid #eef2f7;
            padding: 10px 6px;
            vertical-align: top;
        }
        .right { text-align: right; }
        .totals { width: 260px; margin-left: auto; margin-top: 16px; }
        .totals td { padding: 4px 0; }
        .totals .grand { font-size: 13px; font-weight: 700; border-top: 1px solid #cbd5e1; padding-top: 8px; }
        .muted { color: #64748b; font-size: 10px; }
    </style>
</head>
<body>
<div class="page">
    <div class="brand-header">
        <table class="brand-header-table">
            <tr>
                <td style="width: 55%;">
                    @if(!empty($brand['logoBase64']))
                        <table><tr>
                            <td><img class="brand-logo" src="data:image/png;base64,{{ $brand['logoBase64'] }}" alt="HERO"></td>
                            <td class="brand-company">
                                {{ $brand['companyName'] }}
                                <span class="brand-company-sub">{{ $brand['portalName'] }}</span>
                            </td>
                        </tr></table>
                    @else
                        <div class="brand-logo-fallback">HERO</div>
                        <div class="brand-company" style="padding-left:0;">{{ $brand['companyName'] }}</div>
                    @endif
                </td>
                <td class="invoice-badge">
                    <div class="invoice-badge-label">Household invoice</div>
                    <div class="invoice-badge-value">{{ $order->reference }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="content">
        @php
            $isPaid = $order->isPaid();
            $statusLabel = $isPaid ? 'Paid' : ($order->isDraft() ? 'Draft' : 'Unpaid');
        @endphp
        <p class="intro">
            @if ($isPaid)
                Combined invoice for all memberships in this household package.
            @else
                Invoice for this household package. Coverage activates after payment.
            @endif
        </p>

        <table class="meta">
            <tr>
                <td class="label">Bill to</td>
                <td>
                    <strong>{{ $payerName }}</strong>
                    @if ($order->isCompanyPayer() && $order->payer_company_name)
                        <br>{{ $order->payer_company_name }}
                    @endif
                    <br>{{ $order->payer_email }}
                </td>
            </tr>
            <tr>
                <td class="label">Invoice date</td>
                <td>{{ optional($order->created_at)->format('M j, Y') ?? '—' }}</td>
            </tr>
            <tr>
                <td class="label">Status</td>
                <td>{{ $statusLabel }}</td>
            </tr>
            <tr>
                <td class="label">{{ $isPaid ? 'Paid' : 'Amount due' }}</td>
                <td>
                    @if ($isPaid)
                        {{ optional($order->paid_at)->format('M j, Y g:i A') ?? '—' }}
                    @else
                        ${{ number_format((float) $order->total_amount, 2) }}
                    @endif
                </td>
            </tr>
            <tr>
                <td class="label">Method</td>
                <td>{{ $order->payment_method ? str_replace('_', ' ', $order->payment_method) : '—' }}</td>
            </tr>
        </table>

        <table class="lines">
            <thead>
            <tr>
                <th>Plan / covered people</th>
                <th>Membership</th>
                <th>Auto-renew</th>
                <th class="right">Amount</th>
            </tr>
            </thead>
            <tbody>
            @foreach($order->lines as $line)
                @php
                    $names = collect($line->covered_people ?? [])
                        ->map(fn ($p) => trim(($p['first_name'] ?? '').' '.($p['last_name'] ?? '')))
                        ->filter()
                        ->implode(', ');
                    $memNo = $line->membership?->membership_number
                        ?? $order->memberships->firstWhere('id', $line->membership_id)?->membership_number;
                @endphp
                <tr>
                    <td>
                        <strong>{{ $line->plan?->name ?? 'Plan' }}</strong>
                        @if($names !== '')
                            <div class="muted">{{ $names }}</div>
                        @endif
                    </td>
                    <td>{{ $memNo ?: '—' }}</td>
                    <td>{{ $line->auto_renew ? 'Yes' : 'No' }}</td>
                    <td class="right">${{ number_format((float) $line->line_total, 2) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>

        <table class="totals">
            <tr>
                <td>Subtotal</td>
                <td class="right">${{ number_format((float) $order->subtotal, 2) }}</td>
            </tr>
            @if ((float) $order->discount_amount > 0)
                <tr>
                    <td>Discount</td>
                    <td class="right">-${{ number_format((float) $order->discount_amount, 2) }}</td>
                </tr>
            @endif
            <tr>
                <td>{{ $order->tax_exempt ? 'Tax exempt' : 'TCA' }}</td>
                <td class="right">${{ number_format((float) $order->tax_amount, 2) }}</td>
            </tr>
            <tr class="grand">
                <td>Total</td>
                <td class="right">${{ number_format((float) $order->total_amount, 2) }}</td>
            </tr>
        </table>
    </div>
</div>
</body>
</html>
