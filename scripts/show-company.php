<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$id = (int) ($argv[1] ?? 5);
$c = App\Models\Company::query()
    ->with(['ownerUser'])
    ->withCount(['pendingEmployeeDrafts', 'memberships'])
    ->find($id);

if (! $c) {
    echo "NOT_FOUND\n";
    exit(1);
}

echo json_encode([
    'id' => $c->id,
    'name' => $c->name,
    'tax_exempt' => (bool) $c->tax_exempt,
    'pending_drafts' => (int) $c->pending_employee_drafts_count,
    'memberships' => (int) $c->memberships_count,
    'billing_email' => $c->billing_email,
    'hr_email' => $c->ownerUser?->email,
    'hr_name' => $c->ownerUser?->name,
    'created_at' => optional($c->created_at)->toDateTimeString(),
], JSON_PRETTY_PRINT).PHP_EOL;
