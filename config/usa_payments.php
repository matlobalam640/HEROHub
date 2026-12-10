<?php

return [

    /*
    |--------------------------------------------------------------------------
    | USA Payments (Collect.js + recurring subscriptions)
    |--------------------------------------------------------------------------
    |
    | Used for membership renewal and plan-change checkout in the customer portal.
    | Keys are the same as the payment-gateway Laravel app on AWS (EC2 plans table).
    |
    | Last verified against gateway DB: 2026-07-27
    |
    */

    'security_key' => env('USA_PAYMENTS_SECURITY_KEY'),

    'tokenization_key' => env('USA_DATA_TOKENIZATION_KEY'),

    'tax_rate' => (float) env('USA_PAYMENTS_TAX_RATE', 0.10),

    /*
    | Optional USA Payments plan_id used when a B2B cart has mixed employee plans.
    | If empty and all drafts share one portal plan, that plan's mapped gateway id is used.
    */
    'b2b_cart_plan_id' => env('USA_PAYMENTS_B2B_CART_PLAN_ID'),

    'transact_url' => env('USA_PAYMENTS_TRANSACT_URL', 'https://usapayments.transactiongateway.com/api/transact.php'),

    'query_url' => env('USA_PAYMENTS_QUERY_URL', 'https://usapayments.transactiongateway.com/api/query.php'),

    'collect_js_url' => env('USA_PAYMENTS_COLLECT_JS_URL', 'https://usapayments.transactiongateway.com/token/Collect.js'),

    /*
    |--------------------------------------------------------------------------
    | HEROHub plan code → USA Payments recurring plan_id
    |--------------------------------------------------------------------------
    |
    | Keys: HEROHub plans.code (RetailPlansSeeder).
    | Values: USA Payments plan_id strings from AWS gateway `plans.plan_id`.
    |
    | Interval keys:
    |   onetime — 10-day / 1-month retail plans (still use add_subscription on gateway)
    |   yearly  — annual prepay
    |   monthly — monthly billing
    |
    | Amounts below are pre-tax gateway list prices (portal adds 10% tax at checkout).
    */
    'plan_ids' => [
        // 10-day local ($40) → HR-01A
        'HR-01A' => ['onetime' => 'HR-01A'],

        // 10-day VIP ($75) → HR-01AC
        'HR-01AC' => ['onetime' => 'HR-01AC'],

        // 1-month local ($65) → HR-01B
        'HR-01B' => ['onetime' => 'HR-01B'],

        // 1-month VIP ($110.50) → HR-01C  (HEROHub code is HR-01BC)
        'HR-01BC' => ['onetime' => 'HR-01C'],

        // Annual individual local: yearly $250 / monthly $27
        'HR-02' => [
            'yearly' => 'HR-02Y',
            'monthly' => 'HR-02M',
        ],

        // Annual individual VIP: yearly $500 / monthly $53
        'HR-02C' => [
            'yearly' => 'HR-02CY',
            'monthly' => 'HR-02CM',
        ],

        // Annual family local of 4: yearly $400 / monthly $43
        'HR-03' => [
            'yearly' => 'HR-03-Y',
            'monthly' => 'HR-03-M',
        ],

        // Annual family VIP of 4: yearly $795 / monthly $83
        // NOTE: gateway labels HR-03CM as "Individual" but Wix VIP Family up to 4 uses it.
        // True individual VIP monthly is HR-02CM ($53).
        'HR-03C' => [
            'yearly' => 'HR-03CY',
            'monthly' => 'HR-03CM',
        ],

        // Local family of 5: yearly $440 / monthly $47
        'HR-03-5' => [
            'yearly' => 'HR-04Y',
            'monthly' => 'HR-04M',
        ],

        // VIP family of 5: yearly $947.50 / monthly $95.70
        'HR-03C-5' => [
            'yearly' => 'HR-03CY-5',
            'monthly' => 'HR-03CM-5',
        ],

        // Local family of 6: yearly $480 / monthly $51
        'HR-03-6' => [
            'yearly' => 'HR-03-6Y',
            'monthly' => 'HR-03-6M',
        ],

        // VIP family of 6: yearly $1100 / monthly $108.50
        // NOTE: gateway labels HR-03CM-6 as "Local" but amount matches VIP family-of-6 monthly.
        'HR-03C-6' => [
            'yearly' => 'HR-03CY-6',
            'monthly' => 'HR-03CM-6',
        ],

        // Corporate Plans 2026
        'HC-01' => ['yearly' => 'HC-01Y', 'monthly' => 'HC-01M'],
        'HC-02' => ['yearly' => 'HC-02Y', 'monthly' => 'HC-02M'],
        'HC-03A' => ['yearly' => 'HC-03AY', 'monthly' => 'HC-03AM'],
        'HC-03B' => ['yearly' => 'HC-03BY', 'monthly' => 'HC-03BM'],
        'HC-04A' => ['yearly' => 'HC-04AY', 'monthly' => 'HC-04AM'],
        'HC-04B' => ['yearly' => 'HC-04BY', 'monthly' => 'HC-04BM'],

        // Small Business Plans 2026
        'HB-01' => ['yearly' => 'HB-01Y', 'monthly' => 'HB-01M'],
        'HB-02' => ['yearly' => 'HB-02Y', 'monthly' => 'HB-02M'],
        'HB-03A' => ['yearly' => 'HB-03AY', 'monthly' => 'HB-03AM'],
        'HB-03B' => ['yearly' => 'HB-03BY', 'monthly' => 'HB-03BM'],
        'HB-04A' => ['yearly' => 'HB-04AY', 'monthly' => 'HB-04AM'],
        'HB-04B' => ['yearly' => 'HB-04BY', 'monthly' => 'HB-04BM'],
    ],

    'gateway_plans' => [
        'HR-01A' => ['name' => '10 Day Plan Local Individual', 'amount' => 40.00],
        'HR-01AC' => ['name' => '10 Day Plan Local VIP', 'amount' => 75.00],
        'HR-01B' => ['name' => '1 Month Local Plan', 'amount' => 65.00],
        'HR-01C' => ['name' => '1 Month VIP Plan', 'amount' => 110.50],
        'HR-02M' => ['name' => 'Individual Plan Monthly Payment', 'amount' => 27.00],
        'HR-02Y' => ['name' => 'Individual Plan Yearly Payment', 'amount' => 250.00],
        'HR-02CM' => ['name' => 'Individual Plan VIP Coverage Monthly Payment', 'amount' => 53.00],
        'HR-02CY' => ['name' => 'Individual Plan VIP Coverage Yearly Payment', 'amount' => 500.00],
        'HR-03-M' => ['name' => 'Family Plan Local Coverage Monthly Payment', 'amount' => 43.00],
        'HR-03-Y' => ['name' => 'Family Plan Local Coverage Yearly Payment', 'amount' => 400.00],
        'HR-03CM' => ['name' => 'Family Plan VIP Coverage Monthly Payment (of 4)', 'amount' => 83.00],
        'HR-03CY' => ['name' => 'Family Plan VIP Coverage Yearly Payment', 'amount' => 795.00],
        'HR-03-6M' => ['name' => '1-Year Local Plan Family of 6 Monthly Payment', 'amount' => 51.00],
        'HR-03-6Y' => ['name' => '1-Year Local Plan Family of 6 Yearly Payment', 'amount' => 480.00],
        'HR-03CM-5' => ['name' => '1-Year VIP Plan Family of 5 Monthly Payment', 'amount' => 95.70],
        'HR-03CM-6' => ['name' => '1-Year Local Plan Family of 6 Monthly Plan', 'amount' => 108.50],
        'HR-03CY-5' => ['name' => '1-Year VIP Plan Family of 5 Yearly Payment', 'amount' => 947.50],
        'HR-03CY-6' => ['name' => '1-Year VIP Plan Family of 6 Yearly Plan', 'amount' => 1100.00],
        'HR-04M' => ['name' => '1-Year Local Plan Family of 5 Monthly Payment', 'amount' => 47.00],
        'HR-04Y' => ['name' => '1-Year Local Plan Family of 5 Yearly Payment', 'amount' => 440.00],
        'HC-01M' => ['name' => 'Corporate On-Site Monthly', 'amount' => 2.80],
        'HC-01Y' => ['name' => 'Corporate On-Site Yearly', 'amount' => 27.00],
        'HC-02M' => ['name' => 'Corporate Mobile Monthly', 'amount' => 6.75],
        'HC-02Y' => ['name' => 'Corporate Mobile Yearly', 'amount' => 65.00],
        'HC-03AM' => ['name' => 'Corporate Manager Individual Monthly', 'amount' => 13.00],
        'HC-03AY' => ['name' => 'Corporate Manager Individual Yearly', 'amount' => 125.00],
        'HC-03BM' => ['name' => 'Corporate Manager Family Monthly', 'amount' => 23.00],
        'HC-03BY' => ['name' => 'Corporate Manager Family Yearly', 'amount' => 215.00],
        'HC-04AM' => ['name' => 'Corporate Executive Individual Monthly', 'amount' => 38.00],
        'HC-04AY' => ['name' => 'Corporate Executive Individual Yearly', 'amount' => 360.00],
        'HC-04BM' => ['name' => 'Corporate Executive Family Monthly', 'amount' => 62.00],
        'HC-04BY' => ['name' => 'Corporate Executive Family Yearly', 'amount' => 595.00],
        'HB-01M' => ['name' => 'Small Business On-Site Monthly', 'amount' => 3.75],
        'HB-01Y' => ['name' => 'Small Business On-Site Yearly', 'amount' => 36.00],
        'HB-02M' => ['name' => 'Small Business Mobile Monthly', 'amount' => 7.50],
        'HB-02Y' => ['name' => 'Small Business Mobile Yearly', 'amount' => 72.00],
        'HB-03AM' => ['name' => 'Small Business Manager Individual Monthly', 'amount' => 15.00],
        'HB-03AY' => ['name' => 'Small Business Manager Individual Yearly', 'amount' => 145.00],
        'HB-03BM' => ['name' => 'Small Business Manager Family Monthly', 'amount' => 26.00],
        'HB-03BY' => ['name' => 'Small Business Manager Family Yearly', 'amount' => 250.00],
        'HB-04AM' => ['name' => 'Small Business Executive Individual Monthly', 'amount' => 40.00],
        'HB-04AY' => ['name' => 'Small Business Executive Individual Yearly', 'amount' => 385.00],
        'HB-04BM' => ['name' => 'Small Business Executive Family Monthly', 'amount' => 65.00],
        'HB-04BY' => ['name' => 'Small Business Executive Family Yearly', 'amount' => 625.00],
    ],

    /*
    | Gateway plan_id → HEROHub plans.code (used by subscription webhooks).
    */
    'gateway_to_portal' => [
        'HR-01A' => 'HR-01A',
        'HR-01AC' => 'HR-01AC',
        'HR-01B' => 'HR-01B',
        'HR-01C' => 'HR-01BC',
        'HR-02M' => 'HR-02',
        'HR-02Y' => 'HR-02',
        'HR-02CM' => 'HR-02C',
        'HR-02CY' => 'HR-02C',
        'HR-03-M' => 'HR-03',
        'HR-03-Y' => 'HR-03',
        'HR-04M' => 'HR-03-5',
        'HR-04Y' => 'HR-03-5',
        'HR-03-6M' => 'HR-03-6',
        'HR-03-6Y' => 'HR-03-6',
        'HR-03CM' => 'HR-03C',
        'HR-03CY' => 'HR-03C',
        'HR-03CM-5' => 'HR-03C-5',
        'HR-03CY-5' => 'HR-03C-5',
        'HR-03CM-6' => 'HR-03C-6',
        'HR-03CY-6' => 'HR-03C-6',
        'HC-01M' => 'HC-01',
        'HC-01Y' => 'HC-01',
        'HC-02M' => 'HC-02',
        'HC-02Y' => 'HC-02',
        'HC-03AM' => 'HC-03A',
        'HC-03AY' => 'HC-03A',
        'HC-03BM' => 'HC-03B',
        'HC-03BY' => 'HC-03B',
        'HC-04AM' => 'HC-04A',
        'HC-04AY' => 'HC-04A',
        'HC-04BM' => 'HC-04B',
        'HC-04BY' => 'HC-04B',
        'HB-01M' => 'HB-01',
        'HB-01Y' => 'HB-01',
        'HB-02M' => 'HB-02',
        'HB-02Y' => 'HB-02',
        'HB-03AM' => 'HB-03A',
        'HB-03AY' => 'HB-03A',
        'HB-03BM' => 'HB-03B',
        'HB-03BY' => 'HB-03B',
        'HB-04AM' => 'HB-04A',
        'HB-04AY' => 'HB-04A',
        'HB-04BM' => 'HB-04B',
        'HB-04BY' => 'HB-04B',
    ],

];
