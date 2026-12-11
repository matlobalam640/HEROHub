<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('plans')) {
            return;
        }

        $now = now();

        $rows = [
            [
                'code' => 'HB-04B',
                'name' => 'Executive Plan - Family up to 4',
                'category' => 'business',
                'tier' => 'executive',
                'sort_order' => 60,
                'billing_interval' => 'yearly',
                'price' => 625.00,
                'price_monthly' => 65.00,
                'max_members' => 6,
                'included_members' => 4,
                'addon_price_yearly' => 122.00,
                'features' => json_encode([
                    'Access to HERO WhatsApp security groups',
                    '2 in-country emergency flight transports per family',
                    '24/7 unlimited access to HERO emergency resources',
                    '5 ground ambulance transports',
                    'Patient advocacy support for hospitalization',
                    '3rd-party injury coverage',
                    'VIP medevac coordination with International Concierge plan',
                    'Additional family members: $122/year each (up to 6 total)',
                ]),
                'ideal_for' => 'Executive families requiring premium annual coverage',
            ],
            [
                'code' => 'HB-04B-5',
                'name' => 'Executive Plan - Family of 5',
                'category' => 'business',
                'tier' => 'executive',
                'sort_order' => 61,
                'billing_interval' => 'yearly',
                'price' => 747.00,
                'price_monthly' => 75.17,
                'max_members' => 5,
                'included_members' => 5,
                'addon_price_yearly' => null,
                'features' => json_encode([
                    'Covers 5 family members',
                    'Access to HERO WhatsApp security groups',
                    '2 in-country emergency flight transports per family',
                    '24/7 unlimited access to HERO emergency resources',
                    '5 ground ambulance transports',
                    'Patient advocacy support for hospitalization',
                    '3rd-party injury coverage',
                    'VIP medevac coordination with International Concierge plan',
                ]),
                'ideal_for' => 'Executive families of 5 requiring premium annual coverage',
            ],
            [
                'code' => 'HB-04B-6',
                'name' => 'Executive Plan - Family of 6',
                'category' => 'business',
                'tier' => 'executive',
                'sort_order' => 62,
                'billing_interval' => 'yearly',
                'price' => 869.00,
                'price_monthly' => 85.34,
                'max_members' => 6,
                'included_members' => 6,
                'addon_price_yearly' => null,
                'features' => json_encode([
                    'Covers 6 family members',
                    'Access to HERO WhatsApp security groups',
                    '2 in-country emergency flight transports per family',
                    '24/7 unlimited access to HERO emergency resources',
                    '5 ground ambulance transports',
                    'Patient advocacy support for hospitalization',
                    '3rd-party injury coverage',
                    'VIP medevac coordination with International Concierge plan',
                ]),
                'ideal_for' => 'Executive families of 6 requiring premium annual coverage',
            ],
            [
                'code' => 'HC-04B',
                'name' => 'Executive Plan - Family up to 4',
                'category' => 'corporate',
                'tier' => 'executive',
                'sort_order' => 60,
                'billing_interval' => 'yearly',
                'price' => 595.00,
                'price_monthly' => 62.00,
                'max_members' => 6,
                'included_members' => 4,
                'addon_price_yearly' => 95.00,
                'features' => json_encode([
                    'Access to HERO WhatsApp security groups',
                    '2 in-country emergency flight transports per family',
                    '24/7 unlimited access to HERO emergency resources',
                    '5 ground ambulance transports',
                    'Patient advocacy support for hospitalization',
                    '3rd-party injury coverage',
                    'VIP medevac coordination with International Concierge plan',
                    'Additional family members: $95/year each (up to 6 total)',
                ]),
                'ideal_for' => 'Executive families requiring premium annual coverage',
            ],
            [
                'code' => 'HC-04B-5',
                'name' => 'Executive Plan - Family of 5',
                'category' => 'corporate',
                'tier' => 'executive',
                'sort_order' => 61,
                'billing_interval' => 'yearly',
                'price' => 690.00,
                'price_monthly' => 69.92,
                'max_members' => 5,
                'included_members' => 5,
                'addon_price_yearly' => null,
                'features' => json_encode([
                    'Covers 5 family members',
                    'Access to HERO WhatsApp security groups',
                    '2 in-country emergency flight transports per family',
                    '24/7 unlimited access to HERO emergency resources',
                    '5 ground ambulance transports',
                    'Patient advocacy support for hospitalization',
                    '3rd-party injury coverage',
                    'VIP medevac coordination with International Concierge plan',
                ]),
                'ideal_for' => 'Executive families of 5 requiring premium annual coverage',
            ],
            [
                'code' => 'HC-04B-6',
                'name' => 'Executive Plan - Family of 6',
                'category' => 'corporate',
                'tier' => 'executive',
                'sort_order' => 62,
                'billing_interval' => 'yearly',
                'price' => 785.00,
                'price_monthly' => 77.83,
                'max_members' => 6,
                'included_members' => 6,
                'addon_price_yearly' => null,
                'features' => json_encode([
                    'Covers 6 family members',
                    'Access to HERO WhatsApp security groups',
                    '2 in-country emergency flight transports per family',
                    '24/7 unlimited access to HERO emergency resources',
                    '5 ground ambulance transports',
                    'Patient advocacy support for hospitalization',
                    '3rd-party injury coverage',
                    'VIP medevac coordination with International Concierge plan',
                ]),
                'ideal_for' => 'Executive families of 6 requiring premium annual coverage',
            ],
        ];

        foreach ($rows as $row) {
            $existing = DB::table('plans')->where('code', $row['code'])->first();
            $payload = array_merge($row, [
                'currency' => 'USD',
                'active' => true,
                'updated_at' => $now,
            ]);

            if ($existing) {
                DB::table('plans')->where('id', $existing->id)->update($payload);
            } else {
                DB::table('plans')->insert(array_merge($payload, [
                    'created_at' => $now,
                ]));
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('plans')) {
            return;
        }

        DB::table('plans')->whereIn('code', [
            'HB-04B-5',
            'HB-04B-6',
            'HC-04B-5',
            'HC-04B-6',
        ])->delete();

        DB::table('plans')->where('code', 'HB-04B')->update([
            'name' => 'Executive Plan - Family',
            'updated_at' => now(),
        ]);
        DB::table('plans')->where('code', 'HC-04B')->update([
            'name' => 'Executive Plan - Family',
            'updated_at' => now(),
        ]);
    }
};
