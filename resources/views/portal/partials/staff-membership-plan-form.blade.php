@php
    $planChoices = $planChoices ?? collect();
    $returnTo = $returnTo ?? 'membership';
    $compact = $compact ?? false;
    $selectedPlanId = (int) old('plan_id', $membership->plan_id);
@endphp

<form
    method="POST"
    action="{{ route('portal.membership.update-plan', $membership) }}"
    class="{{ $compact ? 'mt-4 space-y-2 border-t border-slate-100 pt-4' : 'space-y-3' }}"
    data-swal-title="Update this membership plan?"
    data-swal-confirm="This changes the plan on the membership. It does not charge or refund the customer, and it does not change an existing card subscription."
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
        Staff can move this membership to another plan. Checkout is not started from here.
    </p>
</form>
