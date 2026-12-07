{{ $subject ?? 'Membership update' }}
================================

Hello {{ $user?->name ?: 'Member' }},

{{ $headline ?? 'There is an update on your HERO membership.' }}

@if(!empty($includeMemberWelcome))
@php
    $dispatch = config('heroportal.dispatch', []);
    $whatsappUrl = config('heroportal.member_whatsapp_group_url');
@endphp
Welcome to HERO Client Rescue S.A.! We are thrilled to have you on board and are committed to ensuring your safety, peace of mind, and rapid support whenever you need it.

24/7 Emergency Dispatch — please save these numbers now:
- HERO short code: {{ $dispatch['short_code'] ?? '*476' }}
- Natcom: {{ $dispatch['natcom'] ?? '+509 3333 4376' }}
- Digicel: {{ $dispatch['digicel'] ?? '+509 4922 4376' }}
Share them with all covered family members.

Your HERO Membership Advantages:
- 24/7 Emergency Dispatch & Coordination
- Rapid Medical & Air Evacuation
- Priority Ground & Security Support
- Seamless Coverage Management

@if(!empty($whatsappUrl))
Join our WhatsApp security alerts group (areas to avoid / Haiti security updates):
{{ $whatsappUrl }}
@endif

Next steps: If you have not already done so, complete your member medical and contact profile so dispatch has your vital details ready in an emergency.
@endif

@if(!empty($membershipNumber))
Membership #: {{ $membershipNumber }}
@endif
@if(!empty($planName))
Plan: {{ $planName }}
@endif

@if(!empty($detailLines) && is_array($detailLines))
Details
-------
@foreach($detailLines as $line)
- {{ $line }}
@endforeach
@endif

@if(!empty($actionUrl) && !empty($actionLabel))
{{ $actionLabel }}: {{ $actionUrl }}
@endif

{{ $footerNote ?? 'If this looks incorrect, please contact HERO support.' }}

---
{{ config('app.name') }} · {{ config('app.url') }}
