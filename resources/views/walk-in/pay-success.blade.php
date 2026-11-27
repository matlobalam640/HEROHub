<x-public-layout>
    <div class="mx-auto max-w-lg px-4 py-16 text-center">
        <h1 class="text-2xl font-semibold text-slate-900">Payment Successful! Complete Your Membership Enrollment Now.</h1>
        <p class="mt-3 text-sm text-slate-600">
            Thank you. Membership <span class="font-mono">{{ $membershipNumber }}</span> is paid and
            <strong>Pending Enrollment</strong>. Payment alone does not activate coverage.
        </p>
        <p class="mt-3 text-sm text-slate-600">
            Check your email for portal credentials, then sign in and complete the coverage form.
            Your mandatory 5-day (120-hour) waiting period starts only after enrollment is submitted.
        </p>
        <a href="{{ route('login') }}" class="mt-6 inline-flex rounded-lg bg-hero-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-hero-primary-hover">
            Sign in to complete enrollment
        </a>
    </div>
</x-public-layout>
