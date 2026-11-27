@php
    $st = $status ?? '';
    $badgeClass = match ($st) {
        'active' => 'bg-[color:var(--hero-primary)] text-white',
        'pending_enrollment' => 'bg-amber-100 text-amber-900 dark:bg-amber-950/50 dark:text-amber-100',
        'pending_activation' => 'bg-sky-100 text-sky-900 dark:bg-sky-950/50 dark:text-sky-100',
        'scheduled' => 'bg-indigo-100 text-indigo-900 dark:bg-indigo-950/50 dark:text-indigo-100',
        'expired' => 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-200',
        'cancelled' => 'bg-rose-100 text-rose-800 dark:bg-rose-950/50 dark:text-rose-200',
        'inactive' => 'bg-slate-100 text-slate-700 dark:bg-slate-700/60 dark:text-slate-200',
        default => 'bg-slate-100 text-slate-600 dark:bg-slate-700/60 dark:text-slate-300',
    };
    $label = match ($st) {
        'pending_enrollment' => 'Pending Enrollment',
        'pending_activation' => 'Pending Activation',
        'scheduled' => 'Scheduled',
        default => ($st !== '' ? ucfirst(str_replace('_', ' ', $st)) : '—'),
    };
@endphp
<span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $badgeClass }}">
    {{ $label }}
</span>
