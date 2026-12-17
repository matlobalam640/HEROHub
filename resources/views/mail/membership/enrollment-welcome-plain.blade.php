Enrollment confirmed / Inscription confirmée

Welcome to HERO, {{ explode(' ', trim($recipientName))[0] ?: 'Member' }}!
Bienvenue chez HERO, {{ explode(' ', trim($recipientName))[0] ?: 'Member' }}!

Save this email so you can quickly find your member ID and call HERO.
Gardez cet e-mail pour retrouver votre numéro d’adhérent et joindre HERO rapidement.

Membership ID / N° d’adhérent: {{ $membership->membership_number }}
Status: {{ $statusLabelEn }} / {{ $statusLabelFr }}
Member / Membre: {{ $memberName ?? '—' }}
Plan / Formule: {{ $planName ?? '—' }}
@if ($audience === 'employee' && $organizationName)
Organization / Organisation: {{ $organizationName }}
@endif
@if (count($dependents))
Also on this plan / Autres bénéficiaires: {{ implode(' · ', $dependents) }}
@endif
Enrolled / Inscription: {{ $enrolledAt ?? '—' }}
Coverage starts / Prise d’effet: {{ $coverageStartsAt ?? '—' }}
Expires / Expiration: {{ $expiresAt ?? '—' }}
@if ($audience === 'personal' && $billingLabel)
Billing / Paiement: {{ $billingLabel }}
@endif
@if ($audience === 'personal' && $renewalAt)
Next renewal / Renouvellement: {{ $renewalAt }}
@endif

@if (! $isActive)
Your coverage starts on the effective date shown above.
Votre couverture prendra effet à la date indiquée ci-dessus.
@endif

24/7 Emergency dispatch / Centre d’urgence
Short code / Code court: {{ $dispatchShortCode }} (*HRO)
NATCOM: {{ $dispatchNatcom }}
DIGICEL: {{ $dispatchDigicel }}

For a medical emergency, call HERO. Give your location, what happened and your name. Share your member ID if you have it handy.
En cas d’urgence médicale, appelez HERO. Indiquez où vous êtes, ce qui s’est passé et votre nom.

@if ($whatsappUrl)
Security alerts / Alertes de sécurité
Join the WhatsApp group: {{ $whatsappUrl }}
@endif

@if ($audience === 'employee')
Membership changes / Modifications
Your employer manages your plan. Contact HR to update your details or change your beneficiaries.
Votre employeur gère votre adhésion. Pour modifier vos coordonnées ou vos bénéficiaires, contactez les ressources humaines.
@elseif ($portalUrl)
Member portal / Espace membre
Open my portal: {{ $portalUrl }}
@endif

HERO Client Rescue S.A.
Thank you for your trust. Merci de votre confiance.
