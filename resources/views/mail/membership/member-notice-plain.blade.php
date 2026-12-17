{{ $subject ?? 'Membership update' }}
================================

Hello {{ $recipientName ?: 'Member' }},

{{ $headline ?? 'There is an update on your HERO membership.' }}

@if(!empty($includeMemberWelcome))
@php
    $dispatch = config('heroportal.dispatch', []);
    $whatsappUrl = config('heroportal.member_whatsapp_group_url');
@endphp
Welcome to HERO Client Rescue S.A.!

24/7 Emergency Dispatch:
- HERO short code: {{ $dispatch['short_code'] ?? '*476' }}
- Natcom: {{ $dispatch['natcom'] ?? '+509 3333 4376' }}
- Digicel: {{ $dispatch['digicel'] ?? '+509 4922 4376' }}

@if(!empty($whatsappUrl))
WhatsApp security alerts: {{ $whatsappUrl }}
@endif
@endif

@if(!empty($membershipNumber))
Membership #: {{ $membershipNumber }}
@endif
@if(!empty($planName))
Plan: {{ $planName }}
@endif

@if(!empty($detailLines) && is_array($detailLines))
@foreach($detailLines as $line)
- {{ $line }}
@endforeach
@endif

@if(!empty($actionUrl) && !empty($actionLabel))
{{ $actionLabel }}: {{ $actionUrl }}
@endif

@if(!empty($footerNote))
{{ $footerNote }}
@endif
