<x-portal-layout>
    <div class="w-full max-w-3xl space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="text-sm font-medium text-hero-primary">Business / Corporate</div>
                <h1 class="font-display mt-1 text-2xl font-semibold tracking-tight text-slate-900">Edit employee</h1>
                <p class="mt-1 text-sm text-slate-600">
                    {{ $company->name }}
                    · <span class="font-mono text-xs text-slate-500">{{ $membership->membership_number }}</span>
                </p>
            </div>
            <a href="{{ route('business.employees.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm hover:border-hero-primary">← Employees</a>
        </div>

        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>
        @endif

        <div class="overflow-visible rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
            <p class="text-sm text-slate-600">
                Update personal details used on the membership card. Plan and coverage status are managed from the employee roster.
            </p>
            <dl class="mt-3 grid grid-cols-1 gap-2 text-xs text-slate-500 sm:grid-cols-2">
                <div>Plan: <span class="font-medium text-slate-800">{{ $membership->plan?->portalSelectLabel() ?? $membership->plan?->name ?? '—' }}</span></div>
                <div>Status: <span class="font-medium text-slate-800">{{ ucfirst((string) $membership->status) }}</span></div>
            </dl>

            <form method="POST" action="{{ route('business.employees.update', $membership) }}" class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
                @csrf
                @method('PUT')

                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                    First name *
                    <input
                        type="text"
                        name="first_name"
                        required
                        maxlength="80"
                        value="{{ old('first_name', $member->first_name) }}"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm normal-case tracking-normal focus:border-hero-primary focus:ring-hero-primary"
                    >
                </label>

                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Last name *
                    <input
                        type="text"
                        name="last_name"
                        required
                        maxlength="80"
                        value="{{ old('last_name', $member->last_name) }}"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm normal-case tracking-normal focus:border-hero-primary focus:ring-hero-primary"
                    >
                </label>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Date of birth</label>
                    <x-hero-date-input
                        name="date_of_birth"
                        :value="old('date_of_birth', optional($member->date_of_birth)?->format('Y-m-d'))"
                        :max-date="now()->toDateString()"
                        placeholder="Select date or type YYYY-MM-DD"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary"
                    />
                    <p class="mt-1 text-xs text-slate-500">Shown on the membership card when provided.</p>
                </div>

                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500 sm:col-span-2">
                    Email (optional)
                    <input
                        type="email"
                        name="email"
                        maxlength="255"
                        value="{{ old('email', $member->email) }}"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm normal-case tracking-normal focus:border-hero-primary focus:ring-hero-primary"
                    >
                </label>

                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Phone (optional)
                    <input
                        type="text"
                        name="phone"
                        maxlength="30"
                        value="{{ old('phone', $member->phone) }}"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm normal-case tracking-normal focus:border-hero-primary focus:ring-hero-primary"
                    >
                </label>

                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Gender (optional)
                    <select
                        name="gender"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm normal-case tracking-normal focus:border-hero-primary focus:ring-hero-primary"
                    >
                        @php $gender = old('gender', $member->gender); @endphp
                        <option value="" @selected($gender === null || $gender === '')>Select</option>
                        <option value="M" @selected($gender === 'M' || $gender === 'Male')>Male</option>
                        <option value="F" @selected($gender === 'F' || $gender === 'Female')>Female</option>
                        <option value="Other" @selected($gender === 'Other')>Other</option>
                    </select>
                </label>

                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Position (optional)
                    <input
                        type="text"
                        name="position"
                        maxlength="120"
                        value="{{ old('position', $member->position) }}"
                        placeholder="e.g. National PAHO Staff"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm normal-case tracking-normal focus:border-hero-primary focus:ring-hero-primary"
                    >
                </label>

                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Duty station (optional)
                    <input
                        type="text"
                        name="duty_station"
                        maxlength="160"
                        value="{{ old('duty_station', $member->duty_station) }}"
                        placeholder="e.g. Bourdon Port-au-Prince"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm normal-case tracking-normal focus:border-hero-primary focus:ring-hero-primary"
                    >
                </label>

                <div class="sm:col-span-2 flex flex-wrap items-center justify-end gap-3 pt-2">
                    <a href="{{ route('business.employees.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</a>
                    <button type="submit" class="rounded-xl bg-hero-primary px-4 py-2 text-sm font-semibold text-white hover:bg-hero-primary-hover">
                        Save employee details
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-portal-layout>
