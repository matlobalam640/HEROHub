<x-public-layout>
    <div class="mx-auto w-full max-w-3xl space-y-6 px-4 py-10 sm:px-6">
        <div>
            <div class="text-sm font-medium text-hero-primary">HERO Client Rescue</div>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">
                Employee enrollment
                <span class="block text-lg font-medium text-slate-600">Inscription employé</span>
            </h1>
            <p class="mt-2 text-sm text-slate-600">
                Complete only the form assigned to you by your employer.
                <span class="block text-slate-500">Remplissez uniquement le formulaire assigné par votre employeur.</span>
            </p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700 shadow-sm">
            <div class="font-semibold text-slate-900">{{ $company?->name ?? 'Employer' }}</div>
            <div class="mt-1 text-xs text-slate-500">
                Plan: {{ $plan?->name ?? '—' }}
                · Membership <span class="font-mono">{{ $membership->membership_number }}</span>
            </div>
            <p class="mt-2 text-xs text-amber-800">
                Billing, portal login, and other employees are hidden. Plan changes go through HR.
            </p>
        </div>

        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-900">Coverage information / Informations de couverture</h2>
            </div>
            <div class="p-6">
                <form method="POST" action="{{ route('employee.enrollment.update', ['token' => $token]) }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    @php($inputClass = 'w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm focus:border-hero-primary focus:outline-none')

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <x-coverage-bilingual-label key="first_name" />
                            <input type="text" name="first_name" required value="{{ old('first_name', $primary?->first_name) }}" class="{{ $inputClass }}">
                        </div>
                        <div>
                            <x-coverage-bilingual-label key="last_name" />
                            <input type="text" name="last_name" required value="{{ old('last_name', $primary?->last_name) }}" class="{{ $inputClass }}">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <x-coverage-bilingual-label key="date_of_birth" />
                            <x-hero-date-input
                                name="date_of_birth"
                                :value="old('date_of_birth', optional($primary?->date_of_birth)?->format('Y-m-d'))"
                                maxDate="{{ now()->format('Y-m-d') }}"
                                required
                                :class="$inputClass"
                            />
                        </div>
                        <div>
                            <x-coverage-bilingual-label key="gender" />
                            <select name="gender" required class="{{ $inputClass }}">
                                <option value="">{{ \App\Support\CoverageFormTranslations::en('select') }}</option>
                                @foreach ($genderOptionKeys as $value => $labelKey)
                                    <option value="{{ $value }}" @selected(old('gender', $primary?->gender) === $value)>
                                        {{ \App\Support\CoverageFormTranslations::en($labelKey) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <x-coverage-bilingual-label key="phone" />
                            <input type="text" name="phone" required value="{{ old('phone', $primary?->phone) }}" class="{{ $inputClass }}">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                Email <span class="font-normal normal-case text-slate-400">(optional / facultatif)</span>
                            </label>
                            <input type="email" name="email" value="{{ old('email', $primary?->email) }}" class="{{ $inputClass }}">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <x-coverage-bilingual-label key="id_number" />
                            <input type="text" name="id_number" required value="{{ old('id_number', $primary?->id_number) }}" class="{{ $inputClass }}">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                Preferred start / Début souhaité
                            </label>
                            <x-hero-date-input
                                name="preferred_coverage_start_date"
                                :value="old('preferred_coverage_start_date', optional($profile?->preferred_coverage_start_date)?->format('Y-m-d'))"
                                minDate="{{ now()->format('Y-m-d') }}"
                                :class="$inputClass"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <x-coverage-bilingual-label key="country" />
                            <input type="text" name="country" required value="{{ old('country', $primary?->country) }}" class="{{ $inputClass }}">
                        </div>
                        <div>
                            <x-coverage-bilingual-label key="city" />
                            <input type="text" name="city" required value="{{ old('city', $primary?->city) }}" class="{{ $inputClass }}">
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-100 bg-slate-50 px-4 py-3 text-xs text-slate-600">
                        Submitting starts the {{ \App\Services\MembershipLifecycleService::WAITING_HOURS }}-hour waiting period.
                        Opening this page again does not reset the clock after a successful submit.
                    </div>

                    <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-hero-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-hero-primary-hover">
                        Submit enrollment / Soumettre l’inscription
                    </button>
                </form>
            </div>
        </div>
    </div>
</x-public-layout>
