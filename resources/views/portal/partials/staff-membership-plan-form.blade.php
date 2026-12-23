@php
    $planChoices = $planChoices ?? collect();
    $returnTo = $returnTo ?? 'membership';
    $compact = $compact ?? false;
    $selectedPlanId = (int) old('plan_id', $membership->plan_id);
    $customerId = $membership->account_user_id;
    $showCancel = $showCancel ?? true;
@endphp

@if (! $membership->planIsEditable())
    <div class="{{ $compact ? 'mt-4 space-y-2 border-t border-slate-100 pt-4' : 'space-y-2' }}">
        <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Plan</div>
        <p class="text-sm text-slate-700">
            @if ($membership->status === \App\Models\Membership::STATUS_ACTIVE)
                This plan cannot be changed while the membership is active. Cancel this membership first, then add a new membership for this customer.
            @else
                This plan cannot be changed on a {{ str_replace('_', ' ', (string) $membership->status) }} membership.
            @endif
        </p>
        @if ($customerId)
            <div class="flex flex-wrap gap-2">
                @if ($showCancel && $membership->canCancelMembership())
                    <form
                        method="POST"
                        action="{{ route('portal.membership.cancel', $membership) }}"
                        data-swal-title="Cancel this membership?"
                        data-swal-confirm="This ends coverage now and stops recurring billing. It does not refund past payments. After it is cancelled, add a new membership for this customer."
                        data-swal-confirm-text="Cancel membership"
                        data-swal-cancel-text="Keep membership"
                    >
                        @csrf
                        <input type="hidden" name="return_to" value="{{ $returnTo }}">
                        <button type="submit" class="inline-flex items-center rounded-lg border border-red-200 bg-white px-3 py-2 text-sm font-semibold text-red-700 shadow-sm hover:bg-red-50">
                            Cancel membership
                        </button>
                    </form>
                @endif
                <a
                    href="{{ route('admin.enrollment.index', ['customer' => $customerId]) }}"
                    class="inline-flex items-center rounded-lg bg-hero-primary px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-hero-primary-hover"
                >
                    Add membership
                </a>
                <a
                    href="{{ route('admin.household-enrollment.index', ['customer' => $customerId]) }}"
                    class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-800 shadow-sm hover:bg-slate-50"
                >
                    Add household package
                </a>
            </div>
        @endif
    </div>
@else
    <form
        method="POST"
        action="{{ route('portal.membership.update-plan', $membership) }}"
        class="{{ $compact ? 'mt-4 space-y-2 border-t border-slate-100 pt-4' : 'space-y-3' }}"
        data-swal-title="Update this membership plan?"
        data-swal-confirm="This changes the plan on a membership that is not active yet. It does not charge or refund the customer."
        data-swal-confirm-text="Update plan"
        data-swal-cancel-text="Cancel"
    >
        @csrf
        <input type="hidden" name="return_to" value="{{ $returnTo }}">
        <div class="{{ $compact ? 'flex flex-col gap-2 sm:flex-row sm:items-end' : 'space-y-2' }}">
            <div class="min-w-0 flex-1">
                <label for="staff-plan-{{ $membership->id }}" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Change plan
                </label>
                <select
                    id="staff-plan-{{ $membership->id }}"
                    name="plan_id"
                    required
                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-hero-primary focus:outline-none focus:ring-2 focus:ring-hero-primary/25"
                >
                    @foreach ($planChoices as $plan)
                        <option value="{{ $plan->id }}" @selected($selectedPlanId === (int) $plan->id)>
                            {{ $plan->portalSelectLabel(true) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <button
                type="submit"
                class="inline-flex shrink-0 items-center justify-center rounded-lg bg-hero-primary px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-hero-primary-hover"
            >
                Update plan
            </button>
        </div>
        <p class="text-xs leading-relaxed text-slate-500">
            Plan changes are available before the membership is active. An active membership must be cancelled, then a new membership added.
        </p>
    </form>
@endif
