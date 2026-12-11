<x-portal-layout>
    <div
        class="space-y-6"
        @if ($canManage && $campaign->status === 'draft')
            x-data="newsletterShow({
                previewUrl: @js(route('admin.newsletters.preview', $campaign)),
                htmlBody: @js(old('html_body', $campaign->html_body)),
                subject: @js(old('subject', $campaign->subject)),
                name: @js(old('name', $campaign->name)),
                templateKey: @js(old('template_key', $campaign->template_key)),
                locale: @js(old('locale', $campaign->locale)),
            })"
        @endif
    >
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

        @if ($canManage && $campaign->status === 'draft')
            <div
                x-show="statusMessage"
                x-cloak
                class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900"
                x-text="statusMessage"
            ></div>

            <div
                x-show="errorMessage"
                x-cloak
                class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900"
                x-text="errorMessage"
            ></div>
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
                           class="text-xs font-semibold text-[color:var(--hero-primary)] hover:underline"
                           @if ($canManage && $campaign->status === 'draft')
                               :href="previewUrl"
                           @endif
                        >Open full size</a>
                    </div>
                    <div class="relative bg-white">
                        @if ($canManage && $campaign->status === 'draft')
                            <div
                                x-show="loading"
                                x-cloak
                                class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-3 bg-white/80 backdrop-blur-[1px]"
                            >
                                <svg class="h-8 w-8 animate-spin text-[color:var(--hero-primary)]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span class="text-sm font-medium text-slate-600">Updating preview…</span>
                            </div>
                            <iframe
                                title="Newsletter preview"
                                x-ref="preview"
                                :src="previewUrl"
                                @load="onPreviewLoad()"
                                class="w-full bg-white border-0"
                                style="min-height: 640px; height: 70vh;"
                            ></iframe>
                        @else
                            <iframe
                                title="Newsletter preview"
                                src="{{ route('admin.newsletters.preview', $campaign) }}"
                                class="w-full bg-white border-0"
                                style="min-height: 640px; height: 70vh;"
                            ></iframe>
                        @endif
                    </div>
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
                        <div class="flex flex-col gap-3 border-t border-slate-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <x-listing-per-page :default="$recipientsPerPageDefault ?? 50" :paginator="$recipients" page-name="recipients_page" />
                            @if ($recipients->hasPages())
                                <div>{{ $recipients->links() }}</div>
                            @endif
                        </div>
                    </div>
                @endif
            </div>

            <div class="space-y-4">
                @if ($canManage && $campaign->status === 'draft')
                    <div class="hero-portal-panel p-4 sm:p-5 space-y-4">
                        <h2 class="text-sm font-semibold text-slate-900">Newsletter template</h2>
                        <p class="text-xs text-slate-500">
                            Choose the branded template and language for
                            <strong class="text-slate-800">{{ number_format($audienceCount) }}</strong>
                            {{ $campaign->usesManualRecipients() ? 'selected historical members' : 'recipients' }}.
                            Edit the HTML below before sending a test or the campaign.
                        </p>
                        <form
                            x-ref="templateForm"
                            method="POST"
                            action="{{ route('admin.newsletters.template', $campaign) }}"
                            class="space-y-3"
                            @submit.prevent="saveContent()"
                        >
                            @csrf
                            <input type="hidden" name="reload_from_file" :value="reloadFromFile ? '1' : '0'">
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Campaign name</label>
                                <input type="text" name="name" x-model="name"
                                       class="mt-1 w-full rounded-xl border border-slate-200 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Template</label>
                                <select
                                    name="template_key"
                                    x-model="templateKey"
                                    @change="onTemplateSelectionChange()"
                                    class="mt-1 w-full rounded-xl border border-slate-200 text-sm"
                                >
                                    @foreach (($templates ?? []) as $key => $meta)
                                        <option value="{{ $key }}">{{ $meta['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Language</label>
                                <select
                                    name="locale"
                                    x-model="locale"
                                    @change="onTemplateSelectionChange()"
                                    class="mt-1 w-full rounded-xl border border-slate-200 text-sm"
                                >
                                    <option value="en">English</option>
                                    <option value="fr">Français</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Subject</label>
                                <input type="text" name="subject" x-model="subject"
                                       class="mt-1 w-full rounded-xl border border-slate-200 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Email HTML</label>
                                <textarea
                                    name="html_body"
                                    x-model="htmlBody"
                                    rows="14"
                                    class="mt-1 w-full rounded-xl border border-slate-200 font-mono text-xs leading-5 text-slate-800"
                                    spellcheck="false"
                                ></textarea>
                                <p class="mt-1 text-[11px] text-slate-500">
                                    Changing template or language reloads the branded file. Your edits are kept when you save content.
                                </p>
                            </div>
                            <button
                                type="submit"
                                class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 hover:bg-slate-50 disabled:opacity-60"
                                :disabled="loading"
                            >
                                <span x-show="!loading">Save content &amp; refresh preview</span>
                                <span x-show="loading" x-cloak>Updating…</span>
                            </button>
                        </form>
                    </div>
                @endif

                <div class="hero-portal-panel p-4 sm:p-5 space-y-3 text-sm">
                    <h2 class="text-sm font-semibold text-slate-900">Details</h2>
                    <dl class="space-y-2 text-slate-600">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Audience</dt>
                            <dd>{{ $campaign->audienceLabel() }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Language / template</dt>
                            <dd>
                                @if ($canManage && $campaign->status === 'draft')
                                    <span x-text="locale.toUpperCase()"></span> · <span x-text="templateKey"></span>
                                @else
                                    {{ strtoupper($campaign->locale) }} · {{ $campaign->template_key }}
                                @endif
                            </dd>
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

    @if ($canManage && $campaign->status === 'draft')
        <script>
            function newsletterShow(config) {
                return {
                    loading: false,
                    reloadFromFile: false,
                    previewUrl: config.previewUrl,
                    htmlBody: config.htmlBody || '',
                    subject: config.subject || '',
                    name: config.name || '',
                    templateKey: config.templateKey || 'welcome_back',
                    locale: config.locale || 'en',
                    statusMessage: '',
                    errorMessage: '',
                    pendingPreview: false,

                    onTemplateSelectionChange() {
                        this.subject = '';
                        this.reloadFromFile = true;
                        this.save();
                    },

                    saveContent() {
                        this.reloadFromFile = false;
                        this.save();
                    },

                    async save() {
                        if (this.loading) {
                            return;
                        }

                        this.loading = true;
                        this.pendingPreview = true;
                        this.statusMessage = '';
                        this.errorMessage = '';

                        const form = this.$refs.templateForm;
                        const fd = new FormData(form);
                        fd.set('reload_from_file', this.reloadFromFile ? '1' : '0');
                        fd.set('html_body', this.htmlBody || '');
                        fd.set('subject', this.subject || '');
                        fd.set('name', this.name || '');
                        fd.set('template_key', this.templateKey);
                        fd.set('locale', this.locale);

                        try {
                            const res = await fetch(form.action, {
                                method: 'POST',
                                body: fd,
                                headers: {
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'Accept': 'application/json',
                                },
                                credentials: 'same-origin',
                            });

                            const data = await res.json().catch(() => ({}));

                            if (!res.ok) {
                                const firstError = data?.errors
                                    ? Object.values(data.errors).flat()[0]
                                    : (data?.message || 'Could not update template.');
                                throw new Error(firstError);
                            }

                            this.htmlBody = data.html_body ?? this.htmlBody;
                            this.subject = data.subject ?? this.subject;
                            this.name = data.name ?? this.name;
                            this.locale = data.locale ?? this.locale;
                            this.templateKey = data.template_key ?? this.templateKey;
                            this.statusMessage = data.message || 'Preview updated.';
                            this.refreshPreview(data.preview_url || this.previewUrl);
                        } catch (err) {
                            this.loading = false;
                            this.pendingPreview = false;
                            this.errorMessage = err?.message || 'Could not update template.';
                        }
                    },

                    refreshPreview(url) {
                        const stamp = Date.now();
                        const next = url + (url.includes('?') ? '&' : '?') + 't=' + stamp;
                        this.previewUrl = next;
                        this.pendingPreview = true;
                        this.loading = true;
                    },

                    onPreviewLoad() {
                        if (this.pendingPreview) {
                            this.pendingPreview = false;
                            this.loading = false;
                        }
                    },
                };
            }
        </script>
    @endif
</x-portal-layout>
