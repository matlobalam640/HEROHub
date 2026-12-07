@php
    $dispatch = config('heroportal.dispatch', []);
    $shortCode = $dispatch['short_code'] ?? '*476';
    $natcom = $dispatch['natcom'] ?? '+509 3333 4376';
    $digicel = $dispatch['digicel'] ?? '+509 4922 4376';
    $whatsappUrl = config('heroportal.member_whatsapp_group_url');
    $natcomTel = preg_replace('/\s+/', '', $natcom);
    $digicelTel = preg_replace('/\s+/', '', $digicel);
@endphp

<p style="margin:0 0 16px;color:#475569;font-size:15px;line-height:1.65;">
    Welcome to <strong style="color:#0f172a;">HERO Client Rescue S.A.!</strong>
    We are thrilled to have you on board and are committed to ensuring your safety,
    peace of mind, and rapid support whenever you need it.
</p>

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 20px;border:1px solid #fecaca;border-radius:10px;background:#fff7f7;">
    <tr>
        <td style="padding:16px;">
            <p style="margin:0 0 8px;font-size:14px;font-weight:700;color:#991b1b;text-transform:uppercase;letter-spacing:.04em;">
                24/7 Emergency Dispatch
            </p>
            <p style="margin:0 0 12px;color:#334155;font-size:14px;line-height:1.6;">
                Please save our dedicated 24/7 emergency dispatch numbers in your phone right away for immediate assistance:
            </p>
            <p style="margin:0 0 6px;color:#0f172a;font-size:15px;line-height:1.6;">
                <strong>HERO short code:</strong> {{ $shortCode }}
            </p>
            <p style="margin:0 0 6px;color:#0f172a;font-size:15px;line-height:1.6;">
                <strong>Natcom:</strong>
                <a href="tel:{{ $natcomTel }}" style="color:#1d4ed8;text-decoration:none;">{{ $natcom }}</a>
            </p>
            <p style="margin:0;color:#0f172a;font-size:15px;line-height:1.6;">
                <strong>Digicel:</strong>
                <a href="tel:{{ $digicelTel }}" style="color:#1d4ed8;text-decoration:none;">{{ $digicel }}</a>
            </p>
            <p style="margin:12px 0 0;color:#64748b;font-size:13px;line-height:1.55;">
                Please share these numbers with all covered family members.
            </p>
        </td>
    </tr>
</table>

<p style="margin:0 0 8px;font-size:15px;font-weight:700;color:#0f172a;">
    Your HERO Membership Advantages
</p>
<p style="margin:0 0 10px;color:#475569;font-size:14px;line-height:1.65;">
    As a HERO Client Rescue member, you benefit from comprehensive protection and priority access, including:
</p>
<ul style="margin:0 0 18px;padding-left:20px;color:#334155;font-size:14px;line-height:1.7;">
    <li style="margin:0 0 8px;"><strong>24/7 Emergency Dispatch &amp; Coordination:</strong> Round-the-clock rapid response ready to assist in critical situations.</li>
    <li style="margin:0 0 8px;"><strong>Rapid Medical &amp; Air Evacuation:</strong> Access to swift medical transport and helicopter rescue coordination when every second counts.</li>
    <li style="margin:0 0 8px;"><strong>Priority Ground &amp; Security Support:</strong> Dedicated logistics, roadside/ground assistance, and security coordination across Haiti.</li>
    <li style="margin:0;"><strong>Seamless Coverage Management:</strong> Direct support from our membership administration team for plan updates, renewals, and travel coordination.</li>
</ul>

@if(!empty($whatsappUrl))
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 20px;border:1px solid #bbf7d0;border-radius:10px;background:#f0fdf4;">
        <tr>
            <td style="padding:16px;">
                <p style="margin:0 0 8px;font-size:14px;font-weight:700;color:#166534;">
                    Join our WhatsApp security alerts group
                </p>
                <p style="margin:0 0 14px;color:#334155;font-size:14px;line-height:1.6;">
                    Stay updated on areas to avoid and general security alerts around Haiti.
                </p>
                <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                    <tr>
                        <td style="border-radius:10px;background-color:#16a34a;">
                            <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" style="display:inline-block;padding:12px 20px;font-size:14px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:10px;">
                                Join WhatsApp group
                            </a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
@endif

<p style="margin:0 0 8px;font-size:15px;font-weight:700;color:#0f172a;">
    Next steps
</p>
<p style="margin:0 0 18px;color:#475569;font-size:14px;line-height:1.65;">
    If you have not already done so, please complete your member medical and contact profile so our dispatch team has your vital details ready in case of an emergency.
</p>
