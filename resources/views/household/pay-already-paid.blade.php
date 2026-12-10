<x-public-layout>
    <div class="mx-auto max-w-lg px-4 py-16 text-center">
        <h1 class="text-2xl font-semibold text-slate-900">Already paid</h1>
        <p class="mt-3 text-sm text-slate-600">
            Household package <span class="font-mono">{{ $order->reference }}</span> is already paid.
            Sign in to the portal to complete enrollment for each membership.
        </p>
        <a href="{{ route('login') }}" class="mt-6 inline-flex rounded-lg bg-hero-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-hero-primary-hover">
            Sign in
        </a>
    </div>
</x-public-layout>
