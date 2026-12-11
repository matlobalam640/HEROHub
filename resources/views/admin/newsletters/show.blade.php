<x-portal-layout>
    <div class="space-y-6">
        <div class="hero-dispatch-hero">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="hero-dispatch-hero__eyebrow">Admin · Newsletters</div>
                    <h1 class="hero-dispatch-hero__title">{{ $campaign->name }}</h1>
                    <p class="hero-dispatch-hero__lead">
                        {{ $campaign->subject }}
                    </p>
                </div>
                <a href="{{ route('admin.newsletters.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                    All campaigns
                </a>
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                {{ $errors->first() }}
            </div>
        @endif

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Status</div>
                <div class="mt-1 text-lg font-bold text-slate-900">{{ $campaign->statusLabel() }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Audience now</div>
                <div class="mt-1 text-lg font-bold tabular-nums text-slate-900">{{ number_format($audienceCount) }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Sent</div>
                <div class="mt-1 text-lg font-bold tabular-nums text-emerald-700">{{ number_format($campaign->sent_count) }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Failed / skipped</div>
                <div class="mt-1 text-lg font-bold tabular-nums text-slate-900">{{ number_format($campaign->failed_count) }} / {{ number_format($campaign->skipped_unsubscribed) }}</div>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 space-y-6">
                <div class="hero-portal-panel overflow-hidden">
                    <div class="border-b border-slate-100 px-4 py-3 sm:px-6 flex items-center justify-between gap-3">
                        <h2 class="text-sm font-semibold text-slate-900">Email preview</h2>
                        <a href="{{ route('admin.newsletters.preview', $campaign) }}" target="_blank" rel="noopener"
                           class="text-xs font-semibold text-[color:var(--hero-primary)] hover:underline">Open full size</a>
                    </div>
                    <iframe
                        title="Newsletter preview"
                        src="{{ route('admin.newsletters.preview', $campaign) }}"
                        class="w-full bg-white border-0"
                        style="min-height: 640px; height: 70vh;"
                    ></iframe>
                </div>

                @if ($recipients->total() > 0)
                    <div class="hero-portal-panel overflow-hidden">
                        <div class="border-b border-slate-100 px-4 py-3 sm:px-6">
                            <h2 class="text-sm font-semibold text-slate-900">
                                {{ $campaign->status === 'draft' ? 'Selected recipients' : 'Delivery log' }}
                            </h2>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-100 text-sm">
                                <thead class="bg-slate-50/80 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th class="px-4 py-3">Email</th>
                                        <th class="px-4 py-3">Source</th>
                                        <th class="px-4 py-3">Status</th>
                                        <th class="px-4 py-3">Error</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($recipients as $row)
                                        <tr>
                                            <td class="px-4 py-2.5">{{ $row->email }}</td>
                                            <td class="px-4 py-2.5 text-slate-500">{{ $row->source }}</td>
                                            <td class="px-4 py-2.5">{{ $row->status }}</td>
                                            <td class="px-4 py-2.5 text-xs text-rose-700">{{ $row->error }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if ($recipients->hasPages())
                            <div class="border-t border-slate-100 px-4 py-3">{{ $recipients->links() }}</div>
                        @endif
                    </div>
                @endif
            </div>

            <div class="space-y-4">
                <div class="hero-portal-panel p-4 sm:p-5 space-y-3 text-sm">
                    <h2 class="text-sm font-semibold text-slate-900">Details</h2>
                    <dl class="space-y-2 text-slate-600">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Audience</dt>
                            <dd>{{ $campaign->audienceLabel() }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Language / template</dt>
                            <dd>{{ strtoupper($campaign->locale) }} · {{ $campaign->template_key }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Created by</dt>
                            <dd>{{ $campaign->creator?->name ?? '—' }}</dd>
                        </div>
                        @if ($campaign->test_sent_at)
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Last test</dt>
                                <dd>{{ $campaign->test_sent_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</dd>
                            </div>
                        @endif
                        @if ($campaign->sent_at)
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Sent at</dt>
                                <dd>{{ $campaign->sent_at->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</dd>
                            </div>
                        @endif
                        @if ($campaign->last_error)
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-rose-600">Last error</dt>
                                <dd class="text-rose-700">{{ $campaign->last_error }}</dd>
                            </div>
                        @endif
                    </dl>

                    @if (count($audienceSample))
                        <div class="pt-2 border-t border-slate-100">
                            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Sample recipients</div>
                            <ul class="space-y-1 text-xs text-slate-600">
                                @foreach ($audienceSample as $row)
                                    <li class="truncate">{{ $row['email'] }} <span class="text-slate-400">· {{ $row['source'] }}</span></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>

                @if ($canManage && $campaign->status === 'draft')
                    <div class="hero-portal-panel p-4 sm:p-5 space-y-4">
                        <h2 class="text-sm font-semibold text-slate-900">Newsletter template</h2>
                        <p class="text-xs text-slate-500">
                            Choose the branded template and language for
                            <strong class="text-slate-800">{{ number_format($audienceCount) }}</strong>
                            {{ $campaign->usesManualRecipients() ? 'selected historical members' : 'recipients' }}.
                        </p>
                        <form method="POST" action="{{ route('admin.newsletters.template', $campaign) }}" class="space-y-3">
                            @csrf
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Campaign name</label>
                                <input type="text" name="name" value="{{ old('name', $campaign->name) }}"
                                       class="mt-1 w-full rounded-xl border border-slate-200 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Template</label>
                                <select name="template_key" class="mt-1 w-full rounded-xl border border-slate-200 text-sm">
                                    @foreach (($templates ?? []) as $key => $meta)
                                        <option value="{{ $key }}" @selected(old('template_key', $campaign->template_key) === $key)>{{ $meta['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Language</label>
                                <select name="locale" class="mt-1 w-full rounded-xl border border-slate-200 text-sm">
                                    <option value="en" @selected(old('locale', $campaign->locale) === 'en')>English</option>
                                    <option value="fr" @selected(old('locale', $campaign->locale) === 'fr')>Français</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Subject</label>
                                <input type="text" name="subject" value="{{ old('subject', $campaign->subject) }}"
                                       class="mt-1 w-full rounded-xl border border-slate-200 text-sm">
                            </div>
                            <button type="submit" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 hover:bg-slate-50">
                                Apply template &amp; refresh preview
                            </button>
                        </form>
                    </div>

                    <div class="hero-portal-panel p-4 sm:p-5 space-y-4">
                        <h2 class="text-sm font-semibold text-slate-900">Send test</h2>
                        <form method="POST" action="{{ route('admin.newsletters.test', $campaign) }}" class="space-y-3">
                            @csrf
                            <input type="email" name="test_email" required value="{{ auth()->user()->email }}"
                                   class="w-full rounded-xl border border-slate-200 text-sm"
                                   placeholder="you@heroclientrescue.com">
                            <button type="submit" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 hover:bg-slate-50">
                                Send test email
                            </button>
                        </form>
                    </div>

                    <div class="hero-portal-panel p-4 sm:p-5 space-y-4">
                        <h2 class="text-sm font-semibold text-slate-900">Send campaign</h2>
                        <p class="text-xs text-slate-500">
                            This will email <strong class="text-slate-800">{{ number_format($audienceCount) }}</strong>
                            {{ $campaign->usesManualRecipients() ? 'selected members' : 'unique addresses' }}. This cannot be undone.
                        </p>
                        <form method="POST" action="{{ route('admin.newsletters.send', $campaign) }}" class="space-y-3"
                              onsubmit="return confirm('Send this newsletter to {{ number_format($audienceCount) }} recipients?');">
                            @csrf
                            <label class="flex items-start gap-2 text-sm text-slate-700">
                                <input type="checkbox" name="confirm" value="1" required class="mt-1 rounded border-slate-300">
                                <span>I confirm the template, language, and recipients are correct.</span>
                            </label>
                            <button type="submit"
                                    class="w-full rounded-xl bg-[color:var(--hero-primary)] px-4 py-2.5 text-sm font-semibold text-white hover:opacity-95">
                                Send Newsletter
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-portal-layout>
