<x-portal-layout>
    <div
        class="space-y-6"
        x-data="companyPasswordReset()"
        x-on:keydown.escape.window="close()"
    >
        <div class="hero-dispatch-hero">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="hero-dispatch-hero__eyebrow">Admin · Operations</div>
                    <h1 class="hero-dispatch-hero__title">Companies</h1>
                    <p class="hero-dispatch-hero__lead">Business and corporate accounts enrolled via Business enroll. The HR person manages the company portal; they are not a member unless enrolled as an employee.</p>
                </div>
                <div class="hidden shrink-0 sm:block" aria-hidden="true">
                    <span class="hero-dispatch-hero__icon">
                        <i class="fa-solid fa-building-columns" aria-hidden="true"></i>
                    </span>
                </div>
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                {{ session('status') }}
            </div>
        @endif
        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
                {{ $errors->first() }}
            </div>
        @endif

        <div class="hero-portal-panel overflow-hidden">
            <div class="hero-panel-header flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Company directory</div>
                <x-listing-search
                    :action="route('admin.companies.index')"
                    :value="$search ?? ''"
                    placeholder="Search name, billing email, HR person…"
                />
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <tr>
                            <x-listing-sort-th label="Company" column="name" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th label="Status" column="status" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <th class="px-4 py-3">HR person</th>
                            <x-listing-sort-th label="Employees" column="employees" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" default-direction="desc" />
                            <x-listing-sort-th label="Billing email" column="billing_email" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <th class="px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($companies as $company)
                            <tr>
                                <td class="px-4 py-3">
                                    <a href="{{ route('admin.companies.show', $company) }}" class="font-semibold text-hero-primary hover:underline">{{ $company->name }}</a>
                                    @if ($company->city || $company->country)
                                        <div class="text-xs text-slate-500">{{ collect([$company->city, $company->country])->filter()->implode(', ') }}</div>
                                    @endif
                                    @if (($company->pending_drafts_count ?? 0) > 0)
                                        <div class="mt-1 text-xs text-amber-700">{{ $company->pending_drafts_count }} draft employee(s)</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($company->isPendingPayment())
                                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Pending payment</span>
                                    @else
                                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Active</span>
                                    @endif
                                    @if ($company->seat_limit)
                                        <div class="mt-1 text-xs text-slate-500">Seats: {{ $company->seat_limit }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($company->ownerUser)
                                        <div class="font-medium text-slate-900">{{ $company->ownerUser->name }}</div>
                                        <div class="text-xs text-slate-500">{{ $company->ownerUser->email }}</div>
                                    @else
                                        <span class="text-xs text-amber-700">No HR person linked</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span class="font-semibold text-slate-900">{{ $company->memberships_count }}</span>
                                    <span class="text-xs text-slate-500">total</span>
                                    @if ($company->active_memberships_count > 0)
                                        <span class="ml-2 text-xs text-emerald-700">{{ $company->active_memberships_count }} active</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ $company->billing_email ?: '—' }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-2">
                                        <a
                                            href="{{ route('admin.companies.show', $company) }}"
                                            class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-800 hover:bg-slate-50"
                                        >
                                            Add employees on behalf of business
                                        </a>
                                        @if ($company->ownerUser)
                                            <button
                                                type="button"
                                                class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-800 hover:bg-slate-50"
                                                title="Reset HR person password and email credentials"
                                                x-on:click="open({
                                                    id: {{ $company->id }},
                                                    company: @js($company->name),
                                                    name: @js($company->ownerUser->name),
                                                    email: @js($company->ownerUser->email),
                                                    action: @js(route('admin.companies.reset-password', $company)),
                                                })"
                                            >
                                                Reset Password
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-slate-600">

                                    No companies yet. Add them via
                                    <a href="{{ route('admin.business-enrollment.index') }}" class="font-semibold text-hero-primary hover:underline">Business enroll</a>.
                                    Employees can be imported afterward under Migration or the company portal.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="flex flex-col gap-3 border-t border-slate-100 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                <x-listing-per-page :default="$perPageDefault ?? 25" :paginator="$companies" />
                @if ($companies->hasPages())
                    <div>{{ $companies->links() }}</div>
                @endif
            </div>
        </div>

        <div class="hero-portal-panel overflow-hidden">
            <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">How companies are added</div>
            </div>
            <ul class="list-disc space-y-2 p-6 pl-10 text-sm text-slate-700">
                <li><strong>Business enroll</strong> — the only way to add a company. Creates an active company portal + HR person invite under <a href="{{ route('admin.business-enrollment.index') }}" class="font-semibold text-hero-primary hover:underline">Business enroll</a>. The company itself is not billed; the HR person is not a member unless enrolled as an employee.</li>
                <li><strong>Employee CSV</strong> — import employees under an existing company with <span class="font-mono">record_type=b2b_employee</span> (Migration) or the company portal CSV. Plans and memberships are per employee (<span class="font-mono">plan_code</span> required).</li>
                <li><strong>Walk-in member</strong> — individual (B2C) enrollments only.</li>
                <li><strong>AWS subscriptions</strong> — sync retail memberships only; B2B is not created from the payment gateway.</li>
            </ul>
        </div>

        <div
            x-show="openModal"
            x-cloak
            class="fixed inset-0 z-[70] flex items-center justify-center px-4 py-8 sm:px-6"
            style="display: none;"
        >
            <div class="absolute inset-0 bg-slate-900/50 backdrop-blur-[1px]" x-on:click="close()" aria-hidden="true"></div>
            <div
                class="relative z-10 w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl ring-1 ring-slate-200/80"
                role="dialog"
                aria-modal="true"
                aria-labelledby="company-reset-password-title"
            >
                <div class="border-b border-slate-100 px-6 py-4">
                    <h2 id="company-reset-password-title" class="text-base font-semibold text-slate-900">Reset Password</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Reset the portal password for
                        <span class="font-medium text-slate-900" x-text="hrName"></span>
                        (<span class="text-slate-500">(<span x-text="hrEmail"></span>)</span>
                        at
                        <span class="font-medium text-slate-900" x-text="companyName"></span>.
                    </p>
                </div>

                <form method="POST"
                      class="space-y-4 p-6"
                      x-bind:action="actionUrl"
                      data-swal-title="Confirm password reset?"
                      data-swal-confirm-text="Yes, reset & email"
                      data-swal-cancel-text="Cancel"
                      x-bind:data-swal-confirm="'Reset the portal password for ' + hrName + ' (' + hrEmail + ') at ' + companyName + '?'">
                    @csrf
                    <div class="space-y-2">
                        <label class="flex items-start gap-2 rounded-xl border border-slate-200 px-3 py-2.5 text-sm text-slate-700 hover:bg-slate-50">
                            <input type="radio" name="password_mode" value="generate" class="mt-0.5 text-hero-primary focus:ring-hero-primary" x-model="mode">
                            <span>
                                <span class="font-semibold text-slate-900">Generate temporary password</span>
                                <span class="mt-0.5 block text-xs text-slate-500">Creates a new password and emails it to the HR person.</span>
                            </span>
                        </label>
                        <label class="flex items-start gap-2 rounded-xl border border-slate-200 px-3 py-2.5 text-sm text-slate-700 hover:bg-slate-50">
                            <input type="radio" name="password_mode" value="custom" class="mt-0.5 text-hero-primary focus:ring-hero-primary" x-model="mode">
                            <span>
                                <span class="font-semibold text-slate-900">Set a custom password</span>
                                <span class="mt-0.5 block text-xs text-slate-500">Enter a password yourself; it will also be emailed to the HR person.</span>
                            </span>
                        </label>
                    </div>

                    <div x-show="mode === 'custom'" x-cloak class="space-y-3">
                        <div>
                            <label for="company-reset-password" class="block text-xs font-semibold text-slate-700">New password</label>
                            <input
                                id="company-reset-password"
                                type="text"
                                name="password"
                                autocomplete="new-password"
                                minlength="8"
                                class="mt-1.5 block w-full rounded-xl border-slate-200 bg-white text-sm shadow-sm focus:border-hero-primary focus:ring-hero-primary"
                                x-bind:required="mode === 'custom'"
                                x-model="password"
                            >
                        </div>
                        <div>
                            <label for="company-reset-password-confirmation" class="block text-xs font-semibold text-slate-700">Confirm password</label>
                            <input
                                id="company-reset-password-confirmation"
                                type="text"
                                name="password_confirmation"
                                autocomplete="new-password"
                                minlength="8"
                                class="mt-1.5 block w-full rounded-xl border-slate-200 bg-white text-sm shadow-sm focus:border-hero-primary focus:ring-hero-primary"
                                x-bind:required="mode === 'custom'"
                                x-model="passwordConfirmation"
                            >
                        </div>
                    </div>

                    <p class="text-xs text-slate-500">After reset, an email with the updated password is sent to the HR person.</p>

                    <div class="flex flex-wrap justify-end gap-2 pt-1">
                        <button type="button" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50" x-on:click="close()">
                            Cancel
                        </button>
                        <button type="submit" class="rounded-xl bg-hero-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-hero-primary-hover">
                            Reset &amp; email password
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function companyPasswordReset() {
            return {
                openModal: false,
                companyName: '',
                hrName: '',
                hrEmail: '',
                actionUrl: '',
                mode: 'generate',
                password: '',
                passwordConfirmation: '',
                open(payload) {
                    this.companyName = payload.company || '';
                    this.hrName = payload.name || '';
                    this.hrEmail = payload.email || '';
                    this.actionUrl = payload.action || '';
                    this.mode = 'generate';
                    this.password = '';
                    this.passwordConfirmation = '';
                    this.openModal = true;
                },
                close() {
                    this.openModal = false;
                },
            };
        }
    </script>
</x-portal-layout>
