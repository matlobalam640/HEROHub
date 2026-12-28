@php
    $planEmployeeCsvs = $planEmployeeCsvs ?? [];
    $downloadZipRoute = $downloadZipRoute ?? null;
    $downloadRoute = $downloadRoute ?? null;
    $uploadRoute = $uploadRoute ?? null;
@endphp

@if ($planEmployeeCsvs !== [] && $downloadZipRoute && $downloadRoute)
    <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="text-sm font-semibold text-slate-900">Employee CSV files by plan</div>
                <p class="mt-1 text-xs text-slate-500">
                    Each file already has the plan, family size, and billing interval filled in, with one blank row for each open seat.
                    Fill first name, last name, and phone. Email, date of birth, arrival date, position, and duty station are optional.
                    Family members are collected later on each employee’s enrollment form.
                </p>
            </div>
            <a
                href="{{ $downloadZipRoute }}"
                data-no-page-loader
                class="inline-flex shrink-0 rounded-xl bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
            >
                Download all plan CSVs
            </a>
        </div>

        <ul class="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-100">
            @foreach ($planEmployeeCsvs as $planCsv)
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <div>
                        <div class="text-sm font-medium text-slate-900">
                            {{ $planCsv['plan_code'] }} — {{ $planCsv['plan_name'] }}
                        </div>
                        <div class="mt-0.5 text-xs text-slate-500">
                            {{ ucfirst($planCsv['billing_interval']) }}
                            @if ($planCsv['family_label'] !== '')
                                · {{ $planCsv['family_label'] }}
                            @endif
                            · {{ $planCsv['remaining_qty'] }} open seat{{ $planCsv['remaining_qty'] === 1 ? '' : 's' }}
                            of {{ $planCsv['purchased_qty'] }}
                        </div>
                    </div>
                    <a
                        href="{{ $downloadRoute($planCsv['key']) }}"
                        data-no-page-loader
                        class="inline-flex rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-800 hover:bg-slate-50"
                    >
                        Download CSV
                    </a>
                </li>
            @endforeach
        </ul>

        @if ($uploadRoute)
            <form
                method="POST"
                action="{{ $uploadRoute }}"
                enctype="multipart/form-data"
                class="mt-4 flex flex-wrap items-end gap-3"
                data-swal-title="Upload filled employee CSVs?"
                data-swal-confirm="Add the employees from this file? Open seats are used first. Extra employees go to the cart."
                data-swal-confirm-text="Yes, upload"
                data-swal-cancel-text="Cancel"
            >
                @csrf
                <label class="block min-w-[16rem] flex-1">
                    <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Filled CSV</span>
                    <input
                        type="file"
                        name="file"
                        required
                        accept=".csv,text/csv,text/plain"
                        class="mt-1 block w-full text-sm text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-slate-800"
                    >
                </label>
                <button type="submit" class="rounded-xl bg-hero-primary px-4 py-2 text-sm font-semibold text-white hover:bg-hero-primary-hover">
                    Upload filled CSV
                </button>
            </form>
            @error('file')
                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
            @enderror
        @endif
    </div>
@endif
