<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$rows = App\Models\Company::query()
    ->withCount([
        'pendingEmployeeDrafts as pending_drafts_count',
        'memberships',
    ])
    ->orderByDesc('pending_drafts_count')
    ->orderByDesc('id')
    ->limit(20)
    ->get(['id', 'name', 'billing_email', 'tax_exempt', 'created_at']);

foreach ($rows as $c) {
    echo sprintf(
        "%d\tpending=%d\tmemberships=%d\ttax_exempt=%s\t%s\t%s\n",
        $c->id,
        (int) $c->pending_drafts_count,
        (int) $c->memberships_count,
        $c->tax_exempt ? 'yes' : 'no',
        $c->created_at?->toDateString() ?? '',
        $c->name
    );
}
