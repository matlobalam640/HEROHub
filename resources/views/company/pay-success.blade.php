<x-public-layout>
    <div class="mx-auto w-full max-w-xl space-y-4 px-4 py-16 text-center sm:px-6">
        <div class="text-sm font-medium text-hero-primary">HERO Client Rescue</div>
        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Payment received</h1>
        <p class="text-sm text-slate-600">
            Invoice <span class="font-mono">{{ $payment->invoice_number }}</span>
            for {{ $company?->name ?? 'your company' }} is paid.
            @if (session('status'))
                {{ session('status') }}
            @endif
        </p>
        <p class="text-sm text-slate-500">
            You can close this page. The company portal invite (if not already sent) will arrive by email.
        </p>
    </div>
</x-public-layout>
