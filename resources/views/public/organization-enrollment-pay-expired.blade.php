<x-public-layout>
    <div class="mx-auto max-w-lg px-4 py-16 text-center">
        <h1 class="text-2xl font-semibold text-slate-900">Payment link unavailable</h1>
        <p class="mt-3 text-sm text-slate-600">This organization enrollment payment link is expired or already completed.</p>
        <a href="{{ route('public.organization-enrollment.create') }}" class="mt-6 inline-flex rounded-xl bg-hero-primary px-5 py-3 text-sm font-semibold text-white">Start a new enrollment</a>
    </div>
</x-public-layout>
