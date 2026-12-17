@extends('mail.layouts.hero-branded')

@section('title', 'Complete your HERO enrollment')
@section('eyebrow', 'Private enrollment invitation')

@section('content')
    @php
        $memberName = $recipientName ?: 'Member';
    @endphp

    <h1 style="margin:0 0 8px;font-size:22px;line-height:1.3;font-weight:700;color:#0f172a;">
        Hello {{ $memberName }},
    </h1>
    <p style="margin:0 0 16px;color:#64748b;font-size:14px;line-height:1.5;">
        Bonjour {{ $memberName }},
    </p>

    <p style="margin:0 0 10px;color:#475569;font-size:15px;line-height:1.65;">
        Your employer assigned a HERO membership plan. Complete your private enrollment form to start the waiting period.
    </p>
    <p style="margin:0 0 18px;color:#64748b;font-size:14px;line-height:1.65;">
        Votre employeur vous a assigné un plan HERO. Remplissez votre formulaire d’inscription privé pour démarrer le délai d’attente.
    </p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 20px;border:1px solid #e2e8f0;border-radius:10px;">
        <tr>
            <td style="padding:14px 16px;background:#f8fafc;color:#475569;font-size:14px;line-height:1.7;">
                @if ($organizationName)
                    <div><strong style="color:#0f172a;">Employer / Employeur:</strong> {{ $organizationName }}</div>
                @endif
                @if ($planName)
                    <div><strong style="color:#0f172a;">Plan:</strong> {{ $planName }}</div>
                @endif
                @if ($membershipNumber)
                    <div><strong style="color:#0f172a;">Membership #:</strong> {{ $membershipNumber }}</div>
                @endif
                <div><strong style="color:#0f172a;">Link expires / Lien expire:</strong> {{ $expiresAt }}</div>
            </td>
        </tr>
    </table>

    <p style="margin:0 0 18px;color:#475569;font-size:14px;line-height:1.65;">
        This private link is only for you. It does not create a portal login.
        <span style="display:block;color:#64748b;">Ce lien privé est uniquement pour vous. Il ne crée pas de compte portail.</span>
    </p>

    <p style="margin:0 0 22px;color:#475569;font-size:14px;line-height:1.65;">
        Payment/sponsorship alone does not activate coverage. The {{ $waitingHours }}-hour waiting period starts only after you submit this form.
        <span style="display:block;color:#64748b;">Le paiement seul n’active pas la couverture. Le délai de {{ $waitingHours }} heures commence seulement après l’envoi du formulaire.</span>
    </p>

    <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 18px;">
        <tr>
            <td style="border-radius:10px;background:#141d35;">
                <a href="{{ $actionUrl }}" style="display:inline-block;padding:12px 18px;font-size:14px;font-weight:700;color:#ffffff;text-decoration:none;">
                    Open enrollment form / Ouvrir le formulaire
                </a>
            </td>
        </tr>
    </table>

    <p style="margin:0;color:#94a3b8;font-size:12px;line-height:1.55;">
        Questions about your plan or dependents? Contact your HR administrator.
        <span style="display:block;">Questions sur votre plan ou vos ayants droit ? Contactez votre administrateur RH.</span>
    </p>
@endsection
