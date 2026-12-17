@php
    $first = explode(' ', trim($recipientName))[0] ?: 'Member';
    $navy = '#222282';
    $red = '#d51927';
    $natcomTel = preg_replace('/\s+/', '', $dispatchNatcom);
    $digicelTel = preg_replace('/\s+/', '', $dispatchDigicel);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Enrollment confirmed / Inscription confirmée</title>
</head>
<body style="margin:0;padding:0;background:#e9eef5;-webkit-text-size-adjust:100%;font-family:Arial,Helvetica,sans-serif;">
    <div style="display:none!important;max-height:0;overflow:hidden;opacity:0;mso-hide:all;">
        Your member ID and emergency numbers. Votre numéro d’adhérent et les numéros d’urgence.
    </div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#e9eef5;border-collapse:collapse;">
        <tr>
            <td align="center" style="padding:24px 10px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:660px;background:#ffffff;border-radius:16px;overflow:hidden;border-collapse:collapse;">
                    <tr>
                        <td>
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;">
                                <tr>
                                    <td width="76%" style="height:5px;line-height:5px;font-size:1px;background:{{ $navy }};">&nbsp;</td>
                                    <td style="height:5px;line-height:5px;font-size:1px;background:{{ $red }};">&nbsp;</td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:22px 34px 18px;border-bottom:1px solid #e1e7f0;">
                            @php
                                $brandLogoUrl = trim((string) config('heroportal.mail_brand_logo_url', ''));
                                $logoPath = public_path('brand/hero-logo.png');
                                $logoUrl = $brandLogoUrl !== '' ? $brandLogoUrl : (is_file($logoPath) ? asset('brand/hero-logo.png') : null);
                            @endphp
                            @if ($logoUrl)
                                <img src="{{ $logoUrl }}" alt="HERO Client Rescue" width="154" style="display:block;border:0;max-width:154px;height:auto;">
                            @else
                                <p style="margin:0;font-size:20px;font-weight:700;color:{{ $navy }};">HERO Client Rescue</p>
                            @endif
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:22px 34px 8px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;">
                                <tr>
                                    <td valign="middle" style="padding-right:10px;">
                                        <span style="display:inline-block;width:22px;height:22px;line-height:22px;text-align:center;border-radius:50%;background:#16a34a;color:#fff;font-size:14px;font-weight:700;">&#10003;</span>
                                    </td>
                                    <td valign="middle">
                                        <p style="margin:0;font-size:13px;font-weight:700;color:#166534;text-transform:uppercase;letter-spacing:.04em;">
                                            Enrollment confirmed
                                        </p>
                                        <p style="margin:2px 0 0;font-size:12px;color:#64748b;">
                                            Inscription confirmée
                                        </p>
                                    </td>
                                </tr>
                            </table>

                            <h1 style="margin:18px 0 0;font-size:28px;line-height:1.2;font-weight:700;color:#0f172a;">
                                Welcome to HERO, {{ $first }}!
                            </h1>
                            <p style="margin:6px 0 0;font-size:18px;line-height:1.35;color:#45546c;">
                                Bienvenue chez HERO, {{ $first }}&nbsp;!
                            </p>
                            <p style="margin:14px 0 0;font-size:14px;line-height:1.6;color:#475569;">
                                Save this email so you can quickly find your member ID and call HERO.
                            </p>
                            <p style="margin:4px 0 0;font-size:13px;line-height:1.6;color:#64748b;">
                                Gardez cet e-mail pour retrouver votre numéro d’adhérent et joindre HERO rapidement.
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:16px 34px 8px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;border:1px solid #e1e7f0;border-radius:12px;">
                                <tr>
                                    <td style="padding:16px 18px;background:#f8fafc;">
                                        <p style="margin:0;font-size:12px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:.03em;">
                                            Membership ID / N° d’adhérent
                                        </p>
                                        <p style="margin:6px 0 0;font-size:22px;font-weight:700;color:{{ $navy }};font-family:Consolas,Monaco,monospace;">
                                            {{ $membership->membership_number }}
                                        </p>
                                        <p style="margin:10px 0 0;">
                                            <span style="display:inline-block;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;{{ $isActive ? 'background:#dcfce7;color:#166534;' : 'background:#fef3c7;color:#92400e;' }}">
                                                {{ $statusLabelEn }} / {{ $statusLabelFr }}
                                            </span>
                                        </p>
                                    </td>
                                </tr>
                                @foreach ([
                                    ['Member / Membre', $memberName],
                                    ['Plan / Formule', $planName],
                                    ['Organization / Organisation', $audience === 'employee' ? $organizationName : null],
                                    ['Also on this plan / Autres bénéficiaires', count($dependents) ? implode(' · ', $dependents) : null],
                                    ['Enrolled / Inscription', $enrolledAt],
                                    ['Coverage starts / Prise d’effet', $coverageStartsAt],
                                    ['Expires / Expiration', $expiresAt],
                                    ['Billing / Paiement', $audience === 'personal' ? $billingLabel : null],
                                    ['Next renewal / Renouvellement', $audience === 'personal' ? $renewalAt : null],
                                ] as [$label, $value])
                                    @continue($value === null || $value === '')
                                    <tr>
                                        <td style="padding:10px 18px;border-top:1px solid #eef2f7;">
                                            <p style="margin:0;font-size:12px;font-weight:600;color:#64748b;">{{ $label }}</p>
                                            <p style="margin:3px 0 0;font-size:14px;font-weight:700;color:#0f172a;">{{ $value }}</p>
                                        </td>
                                    </tr>
                                @endforeach
                            </table>

                            @if (! $isActive)
                                <p style="margin:12px 0 0;font-size:13px;line-height:1.55;color:#475569;">
                                    Your coverage starts on the effective date shown above.
                                </p>
                                <p style="margin:2px 0 0;font-size:12px;line-height:1.55;color:#64748b;">
                                    Votre couverture prendra effet à la date indiquée ci-dessus.
                                </p>
                            @endif
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:18px 34px 8px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;border:1px solid #fecaca;border-radius:12px;background:#fff7f7;">
                                <tr>
                                    <td style="padding:16px 18px;">
                                        <p style="margin:0;font-size:16px;font-weight:700;color:#991b1b;">
                                            24/7 Emergency dispatch
                                        </p>
                                        <p style="margin:2px 0 12px;font-size:13px;color:#b91c1c;">
                                            Centre d’urgence
                                        </p>
                                        <p style="margin:0 0 6px;font-size:14px;color:#0f172a;">
                                            <strong>Short code / Code court</strong>
                                            &nbsp;{{ $dispatchShortCode }} (*HRO)
                                        </p>
                                        <p style="margin:0 0 6px;font-size:14px;color:#0f172a;">
                                            <strong>NATCOM</strong>
                                            &nbsp;<a href="tel:{{ $natcomTel }}" style="color:{{ $navy }};text-decoration:none;">{{ $dispatchNatcom }}</a>
                                        </p>
                                        <p style="margin:0 0 12px;font-size:14px;color:#0f172a;">
                                            <strong>DIGICEL</strong>
                                            &nbsp;<a href="tel:{{ $digicelTel }}" style="color:{{ $navy }};text-decoration:none;">{{ $dispatchDigicel }}</a>
                                        </p>
                                        <p style="margin:0;font-size:13px;line-height:1.55;color:#475569;">
                                            For a medical emergency, call HERO. Give your location, what happened and your name. Share your member ID if you have it handy.
                                        </p>
                                        <p style="margin:4px 0 0;font-size:12px;line-height:1.55;color:#64748b;">
                                            En cas d’urgence médicale, appelez HERO. Indiquez où vous êtes, ce qui s’est passé et votre nom. Donnez votre numéro d’adhérent si vous l’avez sous la main.
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    @if ($whatsappUrl)
                        <tr>
                            <td style="padding:12px 34px 8px;">
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;border:1px solid #bbf7d0;border-radius:12px;background:#f0fdf4;">
                                    <tr>
                                        <td style="padding:16px 18px;">
                                            <p style="margin:0;font-size:15px;font-weight:700;color:#166534;">
                                                Security alerts / Alertes de sécurité
                                            </p>
                                            <p style="margin:8px 0 0;font-size:13px;line-height:1.55;color:#334155;">
                                                Join HERO’s WhatsApp group for security updates and areas to avoid in Haiti. For medical emergencies, call dispatch directly.
                                            </p>
                                            <p style="margin:4px 0 14px;font-size:12px;line-height:1.55;color:#64748b;">
                                                Rejoignez le groupe WhatsApp de HERO pour recevoir des alertes et connaître les zones à éviter en Haïti. En cas d’urgence médicale, appelez directement le centre d’urgence.
                                            </p>
                                            <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" style="display:inline-block;padding:12px 18px;border-radius:10px;background:#16a34a;color:#ffffff;font-size:14px;font-weight:700;text-decoration:none;">
                                                Join the WhatsApp group / Rejoindre le groupe
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    @endif

                    @if ($audience === 'employee')
                        <tr>
                            <td style="padding:12px 34px 8px;">
                                <p style="margin:0;font-size:15px;font-weight:700;color:#0f172a;">
                                    Membership changes / Modifications
                                </p>
                                <p style="margin:8px 0 0;font-size:13px;line-height:1.55;color:#475569;">
                                    Your employer manages your plan. Contact HR to update your details or change your beneficiaries.
                                </p>
                                <p style="margin:4px 0 0;font-size:12px;line-height:1.55;color:#64748b;">
                                    Votre employeur gère votre adhésion. Pour modifier vos coordonnées ou vos bénéficiaires, contactez les ressources humaines.
                                </p>
                            </td>
                        </tr>
                    @elseif ($portalUrl)
                        <tr>
                            <td style="padding:12px 34px 8px;">
                                <p style="margin:0;font-size:15px;font-weight:700;color:#0f172a;">
                                    Member portal / Espace membre
                                </p>
                                <p style="margin:8px 0 0;font-size:13px;line-height:1.55;color:#475569;">
                                    View your plan, update your payment details and manage eligible family members online.
                                </p>
                                <p style="margin:4px 0 14px;font-size:12px;line-height:1.55;color:#64748b;">
                                    Consultez votre formule, mettez à jour vos informations de paiement et gérez vos bénéficiaires en ligne.
                                </p>
                                <a href="{{ $portalUrl }}" target="_blank" rel="noopener noreferrer" style="display:inline-block;padding:12px 18px;border-radius:10px;background:{{ $navy }};color:#ffffff;font-size:14px;font-weight:700;text-decoration:none;">
                                    Open my portal / Accéder à mon espace
                                </a>
                            </td>
                        </tr>
                    @endif

                    <tr>
                        <td style="padding:22px 34px 28px;border-top:1px solid #e1e7f0;">
                            <p style="margin:0;font-size:14px;font-weight:700;color:{{ $navy }};">HERO Client Rescue S.A.</p>
                            <p style="margin:6px 0 0;font-size:12px;color:#64748b;">
                                Thank you for your trust. Merci de votre confiance.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
