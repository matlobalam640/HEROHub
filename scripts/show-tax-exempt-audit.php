<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$id = (int) ($argv[1] ?? 5);
$c = App\Models\Company::query()->with('taxExemptSetBy')->find($id);

if (! $c) {
    echo "NOT_FOUND\n";
    exit(1);
}

echo "name={$c->name}\n";
echo "created_at={$c->created_at}\n";
echo 'tax_exempt='.($c->tax_exempt ? 'yes' : 'no')."\n";
echo 'tax_exempt_set_at='.($c->tax_exempt_set_at?->toDateTimeString() ?? 'null')."\n";
echo 'tax_exempt_set_by_id='.($c->tax_exempt_set_by ?? 'null')."\n";
echo 'tax_exempt_set_by_name='.($c->taxExemptSetBy?->name ?? 'null')."\n";
echo 'tax_exempt_set_by_email='.($c->taxExemptSetBy?->email ?? 'null')."\n";
echo 'tax_exempt_note='.($c->tax_exempt_note ?? 'null')."\n";
