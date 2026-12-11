<x-portal-layout>
    <div class="space-y-6">
        <div>
            <a href="{{ route('admin.historical-members.index') }}" class="text-sm font-semibold text-hero-primary hover:underline">← Historical members</a>
            <h1 class="mt-2 text-2xl font-semibold text-slate-900">Import historical members</h1>
            <p class="mt-1 text-sm text-slate-600">
                Upload a QuickBooks <strong>Sales by Member Detail</strong> CSV, or import the bundled export shipped with the portal.
                Only rows with a valid email are imported. Existing emails are linked to portal accounts when found; active memberships are never overwritten.
            </p>
        </div>

        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
                {{ $errors->first() }}
            </div>
        @endif

        <div class="hero-portal-panel overflow-hidden">
            <div class="hero-panel-header border-b border-slate-100 px-6 py-4 text-sm font-semibold text-slate-900">
                Currently stored: {{ number_format($total) }} historical member(s)
            </div>
            <form method="POST" action="{{ route('admin.historical-members.import.store') }}" enctype="multipart/form-data" class="space-y-5 p-6">
                @csrf

                <fieldset class="space-y-3">
                    <legend class="text-sm font-semibold text-slate-900">Source</legend>
                    <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-4 {{ $bundledAvailable ? '' : 'opacity-60' }}">
                        <input type="radio" name="source" value="bundled" class="mt-1" @checked(old('source', $bundledAvailable ? 'bundled' : 'upload') === 'bundled') @disabled(! $bundledAvailable)>
                        <span>
                            <span class="block text-sm font-semibold text-slate-900">Bundled QuickBooks export</span>
                            <span class="mt-1 block text-xs text-slate-500">{{ $bundledPath }}</span>
                            @unless($bundledAvailable)
                                <span class="mt-1 block text-xs text-amber-700">File not found on this server.</span>
                            @endunless
                        </span>
                    </label>
                    <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-4">
                        <input type="radio" name="source" value="upload" class="mt-1" @checked(old('source', $bundledAvailable ? 'bundled' : 'upload') === 'upload')>
                        <span class="flex-1">
                            <span class="block text-sm font-semibold text-slate-900">Upload CSV</span>
                            <input type="file" name="csv" accept=".csv,text/csv" class="mt-2 block w-full text-sm">
                        </span>
                    </label>
                </fieldset>

                <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="dry_run" value="1" class="rounded border-slate-300 text-hero-primary focus:ring-hero-primary" @checked(old('dry_run'))>
                    Dry run (parse only — do not write)
                </label>

                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="rounded-xl bg-[color:var(--hero-primary)] px-4 py-2.5 text-sm font-semibold text-white hover:opacity-95">
                        Run import
                    </button>
                    <a href="{{ route('admin.historical-members.index') }}" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>
</x-portal-layout>
