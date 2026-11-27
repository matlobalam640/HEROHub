<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$pdf = Barryvdh\DomPDF\Facade\Pdf::loadView('admin.companies.client-tax-exempt-brief-pdf', [
    'brand' => App\Support\InvoicePdfPresenter::brand(),
    'issuedAt' => now(),
]);
$pdf->setPaper('a4', 'portrait');

$path = storage_path('app/HERO-Tax-Exempt-Billing-Client-Summary.pdf');
file_put_contents($path, $pdf->output());

echo $path.PHP_EOL;
