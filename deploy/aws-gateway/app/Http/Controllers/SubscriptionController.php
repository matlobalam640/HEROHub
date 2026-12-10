<?php

namespace App\Http\Controllers;

use App\Services\HeroPortal\HeroPortalWebhookService;
use App\Http\Services\UsaPayments\SubscriptionService;
use App\Http\Services\ZohoApi\ZohoService;
use App\Models\PaymentsLog;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;

class SubscriptionController extends Controller
{
    /**
     * Wix / marketing site uses HEROHub catalog codes (e.g. HR-03C).
     * USA Payments plans use billing-specific IDs (e.g. HR-03CY yearly).
     * Map catalog codes → gateway plan_id. Default interval is yearly (or onetime).
     *
     * @var array<string, array<string, string>>
     */
    private const PORTAL_PLAN_ALIASES = [
        'HR-01BC' => ['onetime' => 'HR-01C'],
        'HR-02' => [
            'yearly' => 'HR-02Y',
            'monthly' => 'HR-02M',
        ],
        'HR-02C' => [
            'yearly' => 'HR-02CY',
            'monthly' => 'HR-02CM',
        ],
        'HR-03' => [
            'yearly' => 'HR-03-Y',
            'monthly' => 'HR-03-M',
        ],
        'HR-03C' => [
            'yearly' => 'HR-03CY',
            // Wix VIP Family up to 4 monthly uses gateway SKU HR-03CM ($53).
            'monthly' => 'HR-03CM',
        ],
        'HR-03-5' => [
            'yearly' => 'HR-04Y',
            'monthly' => 'HR-04M',
        ],
        'HR-03C-5' => [
            'yearly' => 'HR-03CY-5',
            'monthly' => 'HR-03CM-5',
        ],
        'HR-03-6' => [
            'yearly' => 'HR-03-6Y',
            'monthly' => 'HR-03-6M',
        ],
        // Wix typos on local-family-of-6-plans (extra trailing letter)
        'HR-03-6YY' => [
            'yearly' => 'HR-03-6Y',
        ],
        'HR-03-6MM' => [
            'monthly' => 'HR-03-6M',
            'yearly' => 'HR-03-6M',
        ],
        'HR-03C-6' => [
            'yearly' => 'HR-03CY-6',
            'monthly' => 'HR-03CM-6',
        ],
    ];

    private SubscriptionService $cardsService;
    private ZohoService $zohoService;
    private HeroPortalWebhookService $heroPortalWebhookService;

    public function __construct()
    {
        $this->cardsService = new SubscriptionService();
        $this->zohoService = new ZohoService();
        $this->heroPortalWebhookService = new HeroPortalWebhookService();
    }

    public function getPlan(Request $request, $plan_id)
    {
        $resolved = $this->resolveGatewayPlanId((string) $plan_id, (string) $request->query('interval', 'yearly'));

        if ($resolved !== strtoupper(trim((string) $plan_id))) {
            $query = $request->query();
            unset($query['interval']);

            return redirect()->to('/pay/'.$resolved.($query ? ('?'.http_build_query($query)) : ''));
        }

        $plan = Plan::query()->where('plan_id', $resolved)->firstOrFail();

        return view('subscribe', compact('plan'));
    }

    public function subscribeToPlan($plan_id, Request $request)
    {
        $request->validate([
            'first_name'    => 'required|string',
            'last_name'     => 'required|string',
            'email'         => 'required|email',
            'phone'         => 'required|string',
            'state'         => 'required|string',
            'street'        => 'required|string',
            'city'          => 'required|string',
            'zip_code'      => 'required|string',
            'country'       => 'required|string',
            'payment_token' => 'required|string',
        ]);

        $resolved = $this->resolveGatewayPlanId((string) $plan_id, (string) $request->input('interval', 'yearly'));
        $plan = Plan::query()->where('plan_id', $resolved)->firstOrFail();
        $ip   = $_SERVER["HTTP_CF_CONNECTING_IP"] ?? ($request->getClientIps()[0] ?? $request->ip());

        $response       = $this->cardsService->addSubscription($request->get('payment_token'), $plan->plan_id, $request->get('email'), $request->get('first_name'), $request->get('last_name'), $plan->plan_amount * 1.1, $plan->plan_amount * 0.1, $plan->plan_name);
        $parsedResponse = $response->getParsedResponse();

        PaymentsLog::query()->create([
            'plan_id'         => $plan->plan_id,
            'user_name'       => $request->get('first_name') . ' ' . $request->get('last_name'),
            'email'           => $request->get('email'),
            'amount'          => $plan->plan_amount,
            'response_code'   => $parsedResponse['response_code'] ?? '',
            'transactionid'   => $parsedResponse['transactionid'] ?? '',
            'subscription_id' => $parsedResponse['subscription_id'] ?? null,
            'response'        => $response->getRawResponse(),
            'ip'              => $ip,
        ]);

        if (($parsedResponse['response'] ?? null) !== "1") {
            return Redirect::back()->withErrors([
                'error' => $parsedResponse['response_code_text'] ?? 'Payment was declined.',
            ]);
        }

        $this->heroPortalWebhookService->notifySuccessfulSubscription(
            $plan,
            $request->only([
                'first_name',
                'last_name',
                'email',
                'phone',
                'street',
                'city',
                'state',
                'zip_code',
                'country',
            ]),
            $response,
        );

        $response = $this->zohoService->createLead(
            'Retail Membership',
            'Individual / Family',
            $request->get('last_name'),
            $request->get('first_name'),
            $request->get('email'),
            $request->get('phone'),
            $request->get('state'),
            'Subscription Form',
            'New Membership',
            $plan->plan_name,
            $request->get('street'),
            $request->get('city'),
            $request->get('zip_code'),
            $request->get('country')
        );

        if ($response->getStatusCode() !== 201) {
            return Redirect::back()->withErrors([
                'error' => 'Unexpected error occurred. Please Contact support.',
            ]);
        }

        return view('success', compact('plan'));
    }

    /**
     * Resolve Wix/portal catalog codes to the USA Payments plan_id used in the gateway DB.
     */
    private function resolveGatewayPlanId(string $planId, string $interval = 'yearly'): string
    {
        $planId = strtoupper(trim($planId));
        $interval = strtolower(trim($interval));

        if ($interval === 'annual') {
            $interval = 'yearly';
        }

        if (Plan::query()->where('plan_id', $planId)->exists()) {
            return $planId;
        }

        $map = self::PORTAL_PLAN_ALIASES[$planId] ?? null;
        if (! is_array($map) || $map === []) {
            return $planId;
        }

        if (isset($map[$interval])) {
            return $map[$interval];
        }

        return $map['yearly'] ?? $map['onetime'] ?? (string) reset($map);
    }
}
