<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>HERO Tax-Exempt Billing — Client Summary</title>
    <style>
        @page { margin: 0; }
        * { box-sizing: border-box; }
        body {
            font-family: DejaVu Sans, sans-serif;
            color: #0f172a;
            font-size: 11px;
            line-height: 1.55;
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
        .intro { margin: 0 0 14px; color: #475569; font-size: 11px; }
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
        h2 {
            margin: 18px 0 8px;
            font-size: 12px;
            font-weight: 700;
            color: #141d35;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }
        p { margin: 0 0 10px; color: #334155; }
        ul { margin: 0 0 12px; padding-left: 18px; color: #334155; }
        li { margin-bottom: 6px; }
        .meta-grid { width: 100%; border-collapse: separate; border-spacing: 0; border: 1px solid #dbe3ef; border-radius: 10px; overflow: hidden; margin: 12px 0 16px; }
        .meta-grid td { padding: 10px 14px; border-bottom: 1px solid #e8edf4; vertical-align: top; }
        .meta-grid tr:last-child td { border-bottom: 0; }
        .meta-label { width: 36%; background: #f8fafc; font-weight: 700; color: #334155; }
        .meta-value { color: #0f172a; }
        .footer { margin-top: 22px; padding-top: 14px; border-top: 1px solid #dbe3ef; color: #64748b; font-size: 9px; line-height: 1.5; }
        .footer strong { color: #334155; }
        .accent-bar { height: 4px; background: linear-gradient(90deg, #ca0600 0%, #ca0600 38%, #dec328 38%, #dec328 100%); }
        .disclaimer { margin-top: 10px; color: #64748b; font-size: 10px; }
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
                        <div class="doc-badge-label">Client summary</div>
                        <div class="doc-badge-value">Tax-exempt billing (TCA)</div>
                    </td>
                </tr>
            </table>
        </div>

        <div class="content">
            <p class="intro">
                This summary explains how HERO handles tax-exempt organizations for membership billing in the HERO Membership Portal.
            </p>

            <div class="notice">
                When your company account is marked tax-exempt by a HERO administrator, memberships billed through that account are charged at list price — without the standard 10% TCA.
            </div>

            <h2>What this means for you</h2>
            <ul>
                <li>Standard HERO checkout adds a 10% TCA to plan prices.</li>
                <li>Tax-exempt company accounts skip that 10% on business portal carts, employee enrollments, and company invoices.</li>
                <li>Checkout totals show <strong>Tax exempt $0.00</strong> so the waiver is visible on screen and on invoices.</li>
                <li>You can download a tax-exempt confirmation PDF from your company portal for your records.</li>
            </ul>

            <h2>Who controls the exemption</h2>
            <p>
                Only a HERO administrator can mark an account tax-exempt. Companies cannot self-declare exemption in the portal. This keeps billing aligned with HERO’s compliance process.
            </p>

            <h2>For your enrollment</h2>
            <table class="meta-grid" cellspacing="0" cellpadding="0">
                <tr>
                    <td class="meta-label">Billing treatment</td>
                    <td class="meta-value">List price only — TCA waived</td>
                </tr>
                <tr>
                    <td class="meta-label">Applies to</td>
                    <td class="meta-value">Company cart / employee group enrollment under your tax-exempt company account</td>
                </tr>
                <tr>
                    <td class="meta-label">Invoices</td>
                    <td class="meta-value">Show “Tax exempt” with $0.00 and a TCA-waived note</td>
                </tr>
                <tr>
                    <td class="meta-label">Effective once</td>
                    <td class="meta-value">A HERO admin enables tax-exempt on your company profile</td>
                </tr>
                <tr>
                    <td class="meta-label">Issued</td>
                    <td class="meta-value">{{ $issuedAt->format('M j, Y') }}</td>
                </tr>
            </table>

            <p class="disclaimer">
                This is a HERO billing acknowledgment / client summary only. It is not a government tax-exemption certificate and does not certify nonprofit or other legal tax status.
            </p>

            <div class="footer">
                <strong>{{ $brand['companyName'] }}</strong><br>
                {{ $brand['websiteLabel'] }} · {{ $brand['portalName'] }}<br>
                Questions? Contact your HERO administrator or support through the membership portal.
            </div>
        </div>
    </div>
</body>
</html>
