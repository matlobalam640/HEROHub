<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$companyId = (int) ($argv[1] ?? 0);
if ($companyId < 1) {
    fwrite(STDERR, "Usage: php enable-company-tax-exempt.php {company_id}\n");
    exit(1);
}

$company = App\Models\Company::query()->findOrFail($companyId);
$admin = App\Models\User::query()
    ->whereHas('roles', fn ($q) => $q->where('name', 'admin'))
    ->orderBy('id')
    ->first();

$company->forceFill([
    'tax_exempt' => true,
    'tax_exempt_set_at' => now(),
    'tax_exempt_set_by' => $admin?->id,
    'tax_exempt_note' => $company->tax_exempt_note ?: 'Enabled for tax-exempt organization enrollment',
])->save();

echo "Enabled tax_exempt for #{$company->id} {$company->name}\n";
echo "pending_drafts=".$company->pendingEmployeeDrafts()->count()."\n";

$pdf = Barryvdh\DomPDF\Facade\Pdf::loadView('admin.companies.tax-exempt-confirmation-pdf', [
    'company' => $company->fresh(['taxExemptSetBy']),
    'brand' => App\Support\InvoicePdfPresenter::brand(),
    'issuedAt' => now(),
    'issuedBy' => $admin,
]);
$pdf->setPaper('a4', 'portrait');
$path = storage_path('app/HERO-tax-exempt-'.$company->id.'.pdf');
file_put_contents($path, $pdf->output());
echo $path.PHP_EOL;
