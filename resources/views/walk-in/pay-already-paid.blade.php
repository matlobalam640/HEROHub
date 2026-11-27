<x-public-layout>
    <div class="mx-auto max-w-lg px-4 py-16 text-center">
        <h1 class="text-2xl font-semibold text-slate-900">Already paid</h1>
        <p class="mt-3 text-sm text-slate-600">
            Membership <span class="font-mono">{{ $membership->membership_number }}</span> is already active.
            Check your email for the portal invite to create your password.
        </p>
    </div>
</x-public-layout>
