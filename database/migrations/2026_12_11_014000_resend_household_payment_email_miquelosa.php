<?php

use App\Mail\Membership\UserMembershipEventMail;
use App\Models\HouseholdOrder;
use App\Models\HouseholdOrderLine;
use App\Services\HouseholdEnrollmentService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('household_orders')) {
            return;
        }

        $email = 'miquelosa@gmail.com';

        $order = HouseholdOrder::query()
            ->with(['lines.plan', 'accountUser'])
            ->whereRaw('LOWER(payer_email) = ?', [$email])
            ->orderByDesc('id')
            ->first();

        if (! $order) {
            return;
        }

        // Only resend for unpaid / awaiting payment packages.
        if ($order->isPaid()) {
            return;
        }

        $user = $order->accountUser;
        if (! $user) {
            return;
        }

        // Ensure portal user email matches the corrected payer email.
        if (strtolower((string) $user->email) !== $email) {
            $user->forceFill(['email' => $email])->save();
            $user = $user->fresh();
        }

        $service = app(HouseholdEnrollmentService::class);
        $paymentUrl = $service->issuePaymentLink($order);

        $order = $order->fresh(['lines.plan', 'accountUser']);
        $planSummary = $order->lines
            ->map(fn (HouseholdOrderLine $line) => ($line->plan?->name ?? 'Plan').' × 1')
            ->implode(', ');

        // Force sync delivery — this mailable implements ShouldQueue by default.
        $mailable = (new UserMembershipEventMail(
            user: $user,
            subjectLine: 'Complete your HERO household membership payment',
            headline: 'Your household package is reserved — complete payment to activate coverage.',
            membershipNumber: $order->reference,
            planName: 'Household package',
            detailLines: array_values(array_filter([
                'Reference: '.$order->reference,
                $planSummary !== '' ? 'Plans: '.$planSummary : null,
                'Subtotal: $'.number_format((float) $order->subtotal, 2),
                ($order->tax_exempt ? 'Tax exempt' : ('TCA: $'.number_format((float) $order->tax_amount, 2))),
                'Total due: $'.number_format((float) $order->total_amount, 2),
                'This secure payment link expires in '.HouseholdEnrollmentService::PAYMENT_LINK_TTL_HOURS.' hours.',
            ])),
            actionUrl: $paymentUrl,
            actionLabel: 'Pay now',
            footerNote: 'After payment succeeds, you will receive a separate email to create your portal password. All memberships in this package appear under one login.',
        ))->onConnection('sync');

        Mail::to($email)->send($mailable);
    }

    public function down(): void
    {
        // One-shot email; nothing to reverse.
    }
};
