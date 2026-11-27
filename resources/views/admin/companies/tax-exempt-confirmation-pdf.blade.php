<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Tax-exempt confirmation — {{ $company->name }}</title>
    <style>
        @page { margin: 0; }
        * { box-sizing: border-box; }
        body {
            font-family: DejaVu Sans, sans-serif;
            color: #0f172a;
            font-size: 11px;
            line-height: 1.5;
            margin: 0;
            background: #f7f8fb;
        }
        .page { padding: 0 0 28px; }
        .brand-header { background: #141d35; color: #ffffff; padding: 24px 32px 22px; }
        .brand-header-table { width: 100%; border-collapse: collapse; }
        .brand-header-table td { vertical-align: middle; }
        .brand-logo { height: 38px; width: auto; display: block; }
        .brand-logo-fallback { font-size: 18px; font-weight: 700; letter-spacing: 0.04em; color: #ffffff; }
        .brand-company { padding-left: 12px; font-size: 13px; font-weight: 700; line-height: 1.3; }
        .brand-company-sub { display: block; margin-top: 3px; font-size: 10px; font-weight: 400; color: rgba(255, 255, 255, 0.78); }
        .doc-badge { text-align: right; }
        .doc-badge-label { font-size: 9px; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: rgba(255, 255, 255, 0.72); }
        .doc-badge-value { margin-top: 4px; font-size: 15px; font-weight: 700; color: #ffffff; }
        .content { padding: 24px 32px 0; }
        .intro { margin: 0 0 16px; color: #475569; font-size: 11px; }
        .meta-grid { width: 100%; border-collapse: separate; border-spacing: 0; border: 1px solid #dbe3ef; border-radius: 10px; overflow: hidden; margin-bottom: 16px; }
        .meta-grid td { padding: 10px 14px; border-bottom: 1px solid #e8edf4; vertical-align: top; }
        .meta-grid tr:last-child td { border-bottom: 0; }
        .meta-label { width: 34%; background: #f8fafc; font-weight: 700; color: #334155; }
        .meta-value { color: #0f172a; }
        .notice {
            margin: 0 0 16px;
            padding: 14px 16px;
            border: 1px solid #a7f3d0;
            border-radius: 10px;
            background: #ecfdf5;
            color: #065f46;
            font-size: 12px;
            font-weight: 600;
        }
        .footer { margin-top: 22px; padding-top: 14px; border-top: 1px solid #dbe3ef; color: #64748b; font-size: 9px; line-height: 1.5; }
        .footer strong { color: #334155; }
        .accent-bar { height: 4px; background: linear-gradient(90deg, #ca0600 0%, #ca0600 38%, #dec328 38%, #dec328 100%); }
        .disclaimer { margin-top: 12px; color: #64748b; font-size: 10px; }
    </style>
</head>
<body>
    <div class="page">
        <div class="accent-bar"></div>
        <div class="brand-header">
            <table class="brand-header-table" cellspacing="0" cellpadding="0">
                <tr>
                    <td style="width: 52px;">
                        @if(! empty($brand['logoBase64']))
                            <img class="brand-logo" src="data:image/png;base64,{{ $brand['logoBase64'] }}" alt="">
                        @else
                            <div class="brand-logo-fallback">HERO</div>
                        @endif
                    </td>
                    <td class="brand-company">
                        {{ $brand['companyName'] }}
                        <span class="brand-company-sub">{{ $brand['portalName'] }}</span>
                    </td>
                    <td class="doc-badge" style="width: 42%;">
                        <div class="doc-badge-label">Billing acknowledgment</div>
                        <div class="doc-badge-value">Tax exempt (TCA)</div>
                    </td>
                </tr>
            </table>
        </div>

        <div class="content">
            <p class="intro">
                This confirms that HERO memberships billed through the company account below are charged without the standard 10% TCA on HEROHub checkout totals.
            </p>

            <div class="notice">
                HERO memberships for this account are billed without 10% TCA.
            </div>

            <table class="meta-grid" cellspacing="0" cellpadding="0">
                <tr>
                    <td class="meta-label">Company</td>
                    <td class="meta-value">{{ $company->name }}</td>
                </tr>
                <tr>
                    <td class="meta-label">Billing email</td>
                    <td class="meta-value">{{ $company->billing_email ?: '—' }}</td>
                </tr>
                <tr>
                    <td class="meta-label">Effective date</td>
                    <td class="meta-value">{{ $company->tax_exempt_set_at?->format('M j, Y') ?? $issuedAt->format('M j, Y') }}</td>
                </tr>
                <tr>
                    <td class="meta-label">Set by admin</td>
                    <td class="meta-value">{{ $company->taxExemptSetBy?->name ?? $issuedBy?->name ?? 'HERO administrator' }}</td>
                </tr>
                @if ($company->tax_exempt_note)
                    <tr>
                        <td class="meta-label">Note</td>
                        <td class="meta-value">{{ $company->tax_exempt_note }}</td>
                    </tr>
                @endif
                <tr>
                    <td class="meta-label">Issued</td>
                    <td class="meta-value">{{ $issuedAt->format('M j, Y g:i A T') }}</td>
                </tr>
            </table>

            <p class="disclaimer">
                This is a HERO billing acknowledgment only. It is not a government tax-exemption certificate and does not certify nonprofit or other legal tax status.
            </p>

            <div class="footer">
                <strong>{{ $brand['companyName'] }}</strong><br>
                {{ $brand['websiteLabel'] }} · {{ $brand['portalName'] }}
            </div>
        </div>
    </div>
</body>
</html>
