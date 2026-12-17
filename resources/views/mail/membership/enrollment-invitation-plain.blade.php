Hello {{ $recipientName ?: 'Member' }},
Bonjour {{ $recipientName ?: 'Member' }},

Your employer assigned a HERO membership plan. Complete your private enrollment form to start the waiting period.
Votre employeur vous a assigné un plan HERO. Remplissez votre formulaire d’inscription privé pour démarrer le délai d’attente.

@if ($organizationName)
Employer / Employeur: {{ $organizationName }}
@endif
@if ($planName)
Plan: {{ $planName }}
@endif
@if ($membershipNumber)
Membership #: {{ $membershipNumber }}
@endif
Link expires / Lien expire: {{ $expiresAt }}

This private link is only for you. It does not create a portal login.
Ce lien privé est uniquement pour vous. Il ne crée pas de compte portail.

Payment/sponsorship alone does not activate coverage. The {{ $waitingHours }}-hour waiting period starts only after you submit this form.
Le paiement seul n’active pas la couverture. Le délai de {{ $waitingHours }} heures commence seulement après l’envoi du formulaire.

Open enrollment form / Ouvrir le formulaire:
{{ $actionUrl }}

Questions about your plan or dependents? Contact your HR administrator.
Questions sur votre plan ou vos ayants droit ? Contactez votre administrateur RH.
