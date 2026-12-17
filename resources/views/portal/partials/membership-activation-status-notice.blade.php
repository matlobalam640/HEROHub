@php
    /** @var \App\Models\Membership $membership */
    $notice = $notice ?? app(\App\Services\MembershipLifecycleService::class)->adminActivationStatusNotice($membership);
    $compact = (bool) ($compact ?? false);
@endphp

@if ($notice)
    <div @class([
        'rounded-xl border border-sky-200 bg-sky-50/90 text-sky-950',
        'px-3.5 py-3 text-sm' => ! $compact,
        'px-3 py-2 text-sm' => $compact,
    ])>
        <p class="font-semibold">{{ $notice['title'] }}</p>
        <p class="mt-0.5 leading-relaxed text-sky-900/90">{{ $notice['summary'] }}</p>
        <dl @class([
            'mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-2',
            'text-sm' => true,
        ])>
            @if ($notice['enrollment_submitted_at'])
                <div>
                    <dt class="text-sky-800/80">Form submitted</dt>
                    <dd class="font-semibold">{{ $notice['enrollment_submitted_at'] }}</dd>
                </div>
            @endif
            @if ($notice['wait_ends_at'])
                <div>
                    <dt class="text-sky-800/80">{{ $notice['waiting_hours'] }}-hour wait ends</dt>
                    <dd class="font-semibold">{{ $notice['wait_ends_at'] }}</dd>
                </div>
            @endif
            @if ($notice['preferred_start'])
                <div>
                    <dt class="text-sky-800/80">Preferred start</dt>
                    <dd class="font-semibold">{{ $notice['preferred_start'] }}</dd>
                </div>
            @endif
            @if ($notice['coverage_starts_at'])
                <div>
                    <dt class="text-sky-800/80">Coverage starts</dt>
                    <dd class="font-semibold text-sky-950">{{ $notice['coverage_starts_at'] }}</dd>
                </div>
            @endif
        </dl>
    </div>
@endif
