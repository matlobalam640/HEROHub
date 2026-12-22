@php
    $formStatus = $membership->enrollmentFormStatus();
    $formTone = match ($formStatus) {
        'Submitted' => 'bg-emerald-50 text-emerald-800 ring-emerald-200',
        'Draft' => 'bg-amber-50 text-amber-900 ring-amber-200',
        default => 'bg-slate-100 text-slate-600 ring-slate-200',
    };
@endphp
<span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold ring-1 {{ $formTone }}">
    {{ $formStatus }}
</span>
