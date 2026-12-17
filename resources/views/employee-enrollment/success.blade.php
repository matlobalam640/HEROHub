<x-public-layout>
    @php
        $lifecycle = $lifecycle ?? app(\App\Services\MembershipLifecycleService::class);
    @endphp
    <div class="mx-auto w-full max-w-3xl space-y-6 px-4 py-10 sm:px-6">
        <div>
            <div class="text-sm font-medium text-hero-primary">HERO Client Rescue</div>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">
                Enrollment confirmed
                <span class="block text-lg font-medium text-slate-600">Inscription confirmée</span>
            </h1>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('status') }}</div>
        @endif

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-900">Saved enrollment / Inscription enregistrée</h2>
            </div>
            <dl class="grid gap-3 px-6 py-5 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-medium text-slate-500">Member ID / N° membre</dt>
                    <dd class="mt-0.5 font-mono font-semibold text-slate-900">{{ $membership->membership_number }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Plan</dt>
                    <dd class="mt-0.5 font-semibold text-slate-900">{{ $membership->plan?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Organization / Organisation</dt>
                    <dd class="mt-0.5 font-semibold text-slate-900">{{ $company?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Status / Statut</dt>
                    <dd class="mt-0.5 font-semibold text-slate-900">{{ $membership->statusLabel() }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Effective / Entrée en vigueur</dt>
                    <dd class="mt-0.5 font-semibold text-slate-900">
                        {{ optional($membership->activation_scheduled_at ?? $membership->coverage_starts_on)->format('M j, Y g:i A') ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-slate-500">Expiry / Expiration</dt>
                    <dd class="mt-0.5 font-semibold text-slate-900">
                        {{ optional($membership->coverage_ends_on)->format('M j, Y') ?? '—' }}
                    </dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-xs font-medium text-slate-500">Member / Membre</dt>
                    <dd class="mt-0.5 font-semibold text-slate-900">
                        {{ trim(($primary?->first_name ?? '').' '.($primary?->last_name ?? '')) ?: '—' }}
                        @if ($primary?->phone)
                            · {{ $primary->phone }}
                        @endif
                    </dd>
                </div>
                @if (! empty($dependents))
                    <div class="sm:col-span-2">
                        <dt class="text-xs font-medium text-slate-500">Authorized dependents / Ayants droit</dt>
                        <dd class="mt-0.5 font-semibold text-slate-900">
                            {{ collect($dependents)->map(fn ($d) => trim($d->first_name.' '.$d->last_name))->filter()->implode(', ') }}
                        </dd>
                    </div>
                @endif
            </dl>
        </div>

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-900">HERO 24/7 Dispatch</h2>
            </div>
            <div class="space-y-3 px-6 py-5 text-sm text-slate-700">
                <p>
                    Short code / Code court:
                    <a class="font-semibold text-hero-primary" href="tel:*476">{{ $lifecycle::dispatchShortCode() }}</a>
                </p>
                <p>
                    Natcom:
                    <a class="font-semibold text-hero-primary" href="tel:+50933334376">{{ $lifecycle::dispatchNatcom() }}</a>
                </p>
                <p>
                    Digicel:
                    <a class="font-semibold text-hero-primary" href="tel:+50949224376">{{ $lifecycle::dispatchDigicel() }}</a>
                </p>
                @if ($lifecycle::memberWhatsappGroupUrl())
                    <p>
                        <a class="font-semibold text-hero-primary underline" href="{{ $lifecycle::memberWhatsappGroupUrl() }}" target="_blank" rel="noopener">
                            WhatsApp security alerts
                        </a>
                    </p>
                @endif
                <p class="text-xs text-slate-500">
                    If you have an email on file, a private receipt was queued to that address (not to HR).
                    Sans email, enregistrez ces contacts maintenant.
                </p>
            </div>
        </div>
    </div>
</x-public-layout>
