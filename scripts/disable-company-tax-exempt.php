<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$companyId = (int) ($argv[1] ?? 0);
if ($companyId < 1) {
    fwrite(STDERR, "Usage: php disable-company-tax-exempt.php {company_id}\n");
    exit(1);
}

$company = App\Models\Company::query()->findOrFail($companyId);

$company->forceFill([
    'tax_exempt' => false,
    'tax_exempt_set_at' => null,
    'tax_exempt_set_by' => null,
    'tax_exempt_note' => null,
])->save();

echo "Disabled tax_exempt for #{$company->id} {$company->name}\n";
echo 'tax_exempt='.($company->fresh()->tax_exempt ? 'yes' : 'no')."\n";
