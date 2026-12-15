<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\HouseholdOrder;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Services\BusinessEnrollmentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminHouseholdEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Mail::fake();

        config([
            'usa_payments.security_key' => 'test-security-key',
            'usa_payments.tokenization_key' => 'test-tokenization-key',
            'usa_payments.tax_rate' => 0.10,
            'usa_payments.plan_ids.HR-03C' => ['yearly' => 'HR-03CY'],
            'usa_payments.plan_ids.HR-02C' => ['yearly' => 'HR-02CY', 'monthly' => 'HR-02CM'],
            'usa_payments.plan_ids.HR-02' => ['yearly' => 'HR-02Y', 'monthly' => 'HR-02M'],
        ]);
    }

    private function createFamilyPlan(): Plan
    {
        return Plan::create([
            'code' => 'HR-03C',
            'name' => 'VIP Family up to 4',
            'category' => 'retail',
            'retail_subgroup' => 'annual_family',
            'sort_order' => 1,
            'billing_interval' => 'yearly',
            'price' => 795.00,
            'currency' => 'USD',
            'active' => true,
            'included_members' => 4,
            'max_members' => 4,
        ]);
    }

    private function createIndividualPlan(): Plan
    {
        return Plan::create([
            'code' => 'HR-02C',
            'name' => 'VIP Individual',
            'category' => 'retail',
            'retail_subgroup' => 'annual_individual',
            'sort_order' => 2,
            'billing_interval' => 'yearly',
            'price' => 500.00,
            'currency' => 'USD',
            'active' => true,
            'included_members' => 1,
            'max_members' => 1,
        ]);
    }

    public function test_admin_can_open_household_builder(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->createFamilyPlan();

        $html = $this->actingAs($admin)
            ->get(route('admin.household-enrollment.index'))
            ->assertOk()
            ->assertSee('Household multi-membership', false)
            ->assertSee('Is this for a company or an individual?', false)
            ->assertSee('Company name', false)
            ->assertSee('Package lines', false)
            ->assertSee('Add plan line', false)
            ->assertSee('Save as Draft', false)
            ->getContent();

        $lineTotalPos = strpos($html, 'Line total:');
        $addPlanPos = strpos($html, 'Add plan line');
        $this->assertNotFalse($lineTotalPos);
        $this->assertNotFalse($addPlanPos);
        $this->assertGreaterThan($lineTotalPos, $addPlanPos, 'Add plan line should render below the last package line.');
    }

    public function test_admin_can_save_company_payer_on_household_draft(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $individual = $this->createIndividualPlan();

        $this->actingAs($admin)
            ->post(route('admin.household-enrollment.draft.store'), [
                'payer_type' => 'company',
                'payer_company_name' => 'Acme Holdings LLC',
                'payer_first_name' => 'Pat',
                'payer_last_name' => 'Manager',
                'payer_email' => 'pat.manager@acme.test',
                'payment_method' => 'email_link',
                'lines' => [
                    [
                        'plan_id' => $individual->id,
                        'billing_interval' => 'yearly',
                        'auto_renew' => '1',
                        'covered_people' => [
                            [
                                'first_name' => 'Pat',
                                'last_name' => 'Manager',
                                'date_of_birth' => '1985-02-02',
                                'relationship' => 'primary',
                                'role' => 'primary',
                                'is_primary' => '1',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect();

        $draft = HouseholdOrder::query()->where('payer_email', 'pat.manager@acme.test')->first();
        $this->assertNotNull($draft);
        $this->assertSame(HouseholdOrder::PAYER_TYPE_COMPANY, $draft->payer_type);
        $this->assertSame('Acme Holdings LLC', $draft->payer_company_name);
        $this->assertNotNull($draft->company_id);

        $company = Company::query()->find($draft->company_id);
        $this->assertNotNull($company);
        $this->assertSame('Acme Holdings LLC', $company->name);
        $this->assertSame('pat.manager@acme.test', $company->billing_email);
        $this->assertSame(BusinessEnrollmentService::STATUS_ACTIVE, $company->enrollment_status);

        $this->actingAs($admin)
            ->get(route('admin.companies.index'))
            ->assertOk()
            ->assertSee('Acme Holdings LLC', false);

        $this->actingAs($admin)
            ->get(route('admin.household-enrollment.index'))
            ->assertOk()
            ->assertSee('Acme Holdings LLC', false);

        $this->actingAs($admin)
            ->from(route('admin.household-enrollment.index'))
            ->post(route('admin.household-enrollment.draft.store'), [
                'payer_type' => 'company',
                'payer_company_name' => '',
                'payer_first_name' => 'Pat',
                'payer_last_name' => 'Manager',
                'payer_email' => 'missing.company@acme.test',
                'payment_method' => 'email_link',
                'lines' => [
                    [
                        'plan_id' => $individual->id,
                        'billing_interval' => 'yearly',
                        'auto_renew' => '1',
                        'covered_people' => [
                            [
                                'first_name' => 'Pat',
                                'last_name' => 'Manager',
                                'date_of_birth' => '1985-02-02',
                                'relationship' => 'primary',
                                'role' => 'primary',
                                'is_primary' => '1',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('admin.household-enrollment.index'))
            ->assertSessionHasErrors('payer_company_name');
    }

    public function test_admin_can_save_edit_and_submit_household_draft_without_emailing_on_save(): void
    {
        Mail::fake();
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $individual = $this->createIndividualPlan();

        $payload = [
            'payer_type' => 'individual',
            'payer_first_name' => 'Draft',
            'payer_last_name' => 'Payer',
            'payer_email' => 'draft.payer@example.com',
            'payer_phone' => '555-0199',
            'payment_method' => 'email_link',
            'notes' => 'Hold for Monday',
            'lines' => [
                [
                    'plan_id' => $individual->id,
                    'billing_interval' => 'yearly',
                    'auto_renew' => '1',
                    'covered_people' => [
                        [
                            'first_name' => 'Draft',
                            'last_name' => 'Payer',
                            'date_of_birth' => '1988-05-01',
                            'relationship' => 'primary',
                            'role' => 'primary',
                            'is_primary' => '1',
                        ],
                    ],
                ],
            ],
        ];

        $this->actingAs($admin)
            ->post(route('admin.household-enrollment.draft.store'), $payload)
            ->assertRedirect();

        $draft = HouseholdOrder::query()->where('payer_email', 'draft.payer@example.com')->first();
        $this->assertNotNull($draft);
        $this->assertTrue($draft->isDraft());
        $this->assertSame(HouseholdOrder::PAYER_TYPE_INDIVIDUAL, $draft->payer_type);
        $this->assertNull($draft->payer_company_name);
        $this->assertNull($draft->company_id);
        $this->assertNull($draft->account_user_id);
        $this->assertSame(1, $draft->lines()->count());
        $this->assertSame(0, User::query()->where('email', 'draft.payer@example.com')->count());
        $this->assertSame(0, Membership::query()->count());
        Mail::assertNothingQueued();
        Mail::assertNothingSent();

        $this->actingAs($admin)
            ->get(route('admin.household-enrollment.edit', $draft))
            ->assertOk()
            ->assertSee('Editing draft', false)
            ->assertSee('draft.payer@example.com', false)
            ->assertSee('Update draft', false);

        $payload['payer_last_name'] = 'Updated';
        $payload['draft_id'] = $draft->id;
        $this->actingAs($admin)
            ->post(route('admin.household-enrollment.draft.store'), $payload)
            ->assertRedirect(route('admin.household-enrollment.edit', $draft));

        $draft->refresh();
        $this->assertSame('Updated', $draft->payer_last_name);
        $this->assertTrue($draft->isDraft());
        Mail::assertNothingQueued();

        $this->actingAs($admin)
            ->post(route('admin.household-enrollment.store'), array_merge($payload, [
                'payment_method' => 'manual',
            ]))
            ->assertRedirect(route('admin.household-enrollment.index'))
            ->assertSessionHas('status');

        $draft->refresh();
        $this->assertTrue($draft->isPaid());
        $this->assertNotNull($draft->account_user_id);
        $this->assertSame(1, Membership::query()->where('household_order_id', $draft->id)->count());
        $this->assertSame(1, HouseholdOrder::query()->count());
    }

    public function test_admin_can_edit_awaiting_payment_household_package(): void
    {
        Mail::fake();
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $individual = $this->createIndividualPlan();

        $customer = User::factory()->create([
            'name' => 'Unpaid Payer',
            'email' => 'unpaid.payer@example.com',
        ]);
        $customer->assignRole('customer');

        $order = HouseholdOrder::query()->create([
            'reference' => 'HH-UNPAID-EDIT',
            'status' => HouseholdOrder::STATUS_AWAITING_PAYMENT,
            'payer_first_name' => 'Unpaid',
            'payer_last_name' => 'Payer',
            'payer_email' => 'unpaid.payer@example.com',
            'payer_phone' => '555-0101',
            'account_user_id' => $customer->id,
            'payment_method' => 'email_link',
            'payment_status' => 'unpaid',
            'payment_link_token' => 'old-token-to-clear',
            'payment_link_expires_at' => now()->addDay(),
            'subtotal' => 500.00,
            'tax_amount' => 50.00,
            'total_amount' => 550.00,
            'created_by' => $admin->id,
        ]);
        $order->lines()->create([
            'sort_order' => 0,
            'plan_id' => $individual->id,
            'billing_interval' => 'yearly',
            'qty' => 1,
            'auto_renew' => true,
            'unit_price' => 500.00,
            'line_total' => 500.00,
            'covered_people' => [[
                'first_name' => 'Unpaid',
                'last_name' => 'Payer',
                'date_of_birth' => '1990-01-01',
                'relationship' => 'primary',
                'is_primary' => true,
            ]],
        ]);

        $this->actingAs($admin)
            ->get(route('admin.household-enrollment.edit', $order))
            ->assertOk()
            ->assertSee('Editing unpaid package', false)
            ->assertSee('Save changes', false)
            // Plan options are server-rendered so Alpine can keep the saved selection visible.
            ->assertSee('value="'.$individual->id.'"', false)
            ->assertSee('\u0022plan_id\u0022:\u0022'.$individual->id.'\u0022', false)
            ->assertSee($individual->name, false);

        $this->actingAs($admin)
            ->post(route('admin.household-enrollment.draft.store'), [
                'draft_id' => $order->id,
                'payer_first_name' => 'Unpaid',
                'payer_last_name' => 'Updated',
                'payer_email' => 'unpaid.payer@example.com',
                'payer_phone' => '555-0199',
                'payment_method' => 'email_link',
                'lines' => [[
                    'plan_id' => $individual->id,
                    'billing_interval' => 'yearly',
                    'auto_renew' => '1',
                    'covered_people' => [[
                        'first_name' => 'Unpaid',
                        'last_name' => 'Updated',
                        'date_of_birth' => '1990-01-01',
                        'relationship' => 'primary',
                        'role' => 'primary',
                        'is_primary' => '1',
                    ]],
                ]],
            ])
            ->assertRedirect(route('admin.household-enrollment.edit', $order));

        $order->refresh();
        $this->assertTrue($order->isAwaitingPayment());
        $this->assertSame('Updated', $order->payer_last_name);
        $this->assertNull($order->payment_link_token);
        $this->assertSame(0, Membership::query()->where('household_order_id', $order->id)->count());
        Mail::assertNothingQueued();
    }

    public function test_admin_can_delete_household_draft(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $individual = $this->createIndividualPlan();

        $this->actingAs($admin)
            ->post(route('admin.household-enrollment.draft.store'), [
                'payer_first_name' => 'Delete',
                'payer_last_name' => 'Me',
                'payer_email' => 'delete.me@example.com',
                'payment_method' => 'manual',
                'lines' => [
                    [
                        'plan_id' => $individual->id,
                        'billing_interval' => 'yearly',
                        'auto_renew' => '1',
                        'covered_people' => [
                            [
                                'first_name' => 'Delete',
                                'last_name' => 'Me',
                                'date_of_birth' => '1990-01-01',
                                'relationship' => 'primary',
                                'role' => 'primary',
                                'is_primary' => '1',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect();

        $draft = HouseholdOrder::query()->where('payer_email', 'delete.me@example.com')->first();
        $this->assertNotNull($draft);

        $this->actingAs($admin)
            ->delete(route('admin.household-enrollment.draft.destroy', $draft))
            ->assertRedirect(route('admin.household-enrollment.index'));

        $this->assertSame(0, HouseholdOrder::query()->count());
    }

    public function test_manual_household_package_creates_memberships_for_payer(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $family = $this->createFamilyPlan();
        $individual = $this->createIndividualPlan();

        $payload = [
            'payer_first_name' => 'Natalie',
            'payer_last_name' => 'Handal',
            'payer_email' => 'natalie.handal@example.com',
            'payer_phone' => '555-0100',
            'payment_method' => 'manual',
            'lines' => [
                [
                    'plan_id' => $family->id,
                    'billing_interval' => 'yearly',
                    'auto_renew' => '1',
                    'covered_people' => [
                        [
                            'first_name' => 'Michel',
                            'last_name' => 'Handal',
                            'date_of_birth' => '1978-03-01',
                            'relationship' => 'primary',
                            'role' => 'primary',
                            'is_primary' => '1',
                        ],
                        [
                            'first_name' => 'Natalie',
                            'last_name' => 'Handal',
                            'date_of_birth' => '1980-05-01',
                            'relationship' => 'spouse',
                            'role' => 'spouse',
                        ],
                    ],
                ],
                [
                    'plan_id' => $individual->id,
                    'billing_interval' => 'yearly',
                    'auto_renew' => '1',
                    'covered_people' => [
                        [
                            'first_name' => 'Naomi',
                            'last_name' => 'Handal',
                            'date_of_birth' => '1995-01-01',
                            'relationship' => 'primary',
                            'role' => 'primary',
                            'is_primary' => '1',
                        ],
                    ],
                ],
                [
                    'plan_id' => $individual->id,
                    'billing_interval' => 'yearly',
                    'auto_renew' => '1',
                    'covered_people' => [
                        [
                            'first_name' => 'Raquel',
                            'last_name' => 'Handal',
                            'date_of_birth' => '1997-01-01',
                            'relationship' => 'primary',
                            'role' => 'primary',
                            'is_primary' => '1',
                        ],
                    ],
                ],
            ],
        ];

        $this->actingAs($admin)
            ->post(route('admin.household-enrollment.store'), $payload)
            ->assertRedirect(route('admin.household-enrollment.index'))
            ->assertSessionHas('status');

        $order = HouseholdOrder::query()->where('payer_email', 'natalie.handal@example.com')->first();
        $this->assertNotNull($order);
        $this->assertTrue($order->isPaid());
        $this->assertSame(3, $order->lines()->count());

        $memberships = Membership::query()->where('household_order_id', $order->id)->get();
        $this->assertCount(3, $memberships);
        $this->assertTrue($memberships->every(fn (Membership $m) => (int) $m->account_user_id === (int) $order->account_user_id));
        $this->assertTrue($memberships->every(fn (Membership $m) => $m->status === Membership::STATUS_PENDING_ENROLLMENT));

        $familyMembership = $memberships->firstWhere('plan_id', $family->id);
        $this->assertNotNull($familyMembership);
        $this->assertSame(1, $familyMembership->dependents()->count());
        $this->assertSame('spouse', $familyMembership->dependents()->first()->relationship);

        Mail::assertQueued(\App\Mail\Membership\UserMembershipEventMail::class, function ($mail) {
            return $mail->subjectLine === 'Payment received — complete enrollment for each household plan'
                && str_contains($mail->headline, 'separate enrollment form for each plan')
                && collect($mail->detailLines)->contains(fn ($line) => str_contains((string) $line, 'Plans in this package (3)'));
        });
    }

    public function test_executive_family_size_plans_appear_in_household_builder_and_enroll_separately(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $sbFamily4 = Plan::updateOrCreate(
            ['code' => 'HB-04B'],
            [
                'name' => 'Executive Plan - Family up to 4',
                'category' => 'business',
                'tier' => 'executive',
                'sort_order' => 60,
                'billing_interval' => 'yearly',
                'price' => 625.00,
                'currency' => 'USD',
                'active' => true,
                'included_members' => 4,
                'max_members' => 6,
                'addon_price_yearly' => 122.00,
            ]
        );
        $sbFamily5 = Plan::updateOrCreate(
            ['code' => 'HB-04B-5'],
            [
                'name' => 'Executive Plan - Family of 5',
                'category' => 'business',
                'tier' => 'executive',
                'sort_order' => 61,
                'billing_interval' => 'yearly',
                'price' => 747.00,
                'currency' => 'USD',
                'active' => true,
                'included_members' => 5,
                'max_members' => 5,
            ]
        );
        $corpFamily4 = Plan::updateOrCreate(
            ['code' => 'HC-04B'],
            [
                'name' => 'Executive Plan - Family up to 4',
                'category' => 'corporate',
                'tier' => 'executive',
                'sort_order' => 60,
                'billing_interval' => 'yearly',
                'price' => 595.00,
                'currency' => 'USD',
                'active' => true,
                'included_members' => 4,
                'max_members' => 6,
                'addon_price_yearly' => 95.00,
            ]
        );
        $corpFamily6 = Plan::updateOrCreate(
            ['code' => 'HC-04B-6'],
            [
                'name' => 'Executive Plan - Family of 6',
                'category' => 'corporate',
                'tier' => 'executive',
                'sort_order' => 62,
                'billing_interval' => 'yearly',
                'price' => 785.00,
                'currency' => 'USD',
                'active' => true,
                'included_members' => 6,
                'max_members' => 6,
            ]
        );

        $this->assertTrue($sbFamily4->allowsFamilyDependents());
        $this->assertTrue($sbFamily5->allowsFamilyDependents());
        $this->assertTrue($corpFamily4->allowsFamilyDependents());
        $this->assertTrue($corpFamily6->allowsFamilyDependents());

        $this->actingAs($admin)
            ->get(route('admin.household-enrollment.index'))
            ->assertOk()
            ->assertSee('HB-04B', false)
            ->assertSee('HB-04B-5', false)
            ->assertSee('HC-04B', false)
            ->assertSee('HC-04B-6', false)
            ->assertSee('Executive Plan - Family of 5', false)
            ->assertSee('Executive Plan - Family of 6', false);

        $payload = [
            'payer_first_name' => 'Alex',
            'payer_last_name' => 'Executive',
            'payer_email' => 'alex.executive@example.com',
            'payment_method' => 'manual',
            'lines' => [
                [
                    'plan_id' => $sbFamily5->id,
                    'billing_interval' => 'yearly',
                    'auto_renew' => '1',
                    'covered_people' => [
                        [
                            'first_name' => 'Alex',
                            'last_name' => 'Executive',
                            'date_of_birth' => '1980-01-01',
                            'relationship' => 'primary',
                            'role' => 'primary',
                            'is_primary' => '1',
                        ],
                        [
                            'first_name' => 'Sam',
                            'last_name' => 'Executive',
                            'date_of_birth' => '1982-02-02',
                            'relationship' => 'spouse',
                            'role' => 'spouse',
                        ],
                    ],
                ],
                [
                    'plan_id' => $corpFamily6->id,
                    'billing_interval' => 'yearly',
                    'auto_renew' => '1',
                    'covered_people' => [
                        [
                            'first_name' => 'Jordan',
                            'last_name' => 'Executive',
                            'date_of_birth' => '1975-03-03',
                            'relationship' => 'primary',
                            'role' => 'primary',
                            'is_primary' => '1',
                        ],
                    ],
                ],
            ],
        ];

        $this->actingAs($admin)
            ->post(route('admin.household-enrollment.store'), $payload)
            ->assertRedirect(route('admin.household-enrollment.index'))
            ->assertSessionHas('status');

        $order = HouseholdOrder::query()->where('payer_email', 'alex.executive@example.com')->first();
        $this->assertNotNull($order);
        $memberships = Membership::query()->where('household_order_id', $order->id)->orderBy('id')->get();
        $this->assertCount(2, $memberships);
        $this->assertTrue($memberships->every(fn (Membership $m) => $m->status === Membership::STATUS_PENDING_ENROLLMENT));
        $this->assertSame(
            [(int) $sbFamily5->id, (int) $corpFamily6->id],
            $memberships->pluck('plan_id')->map(fn ($id) => (int) $id)->all()
        );

        $customer = User::query()->where('email', 'alex.executive@example.com')->first();
        $this->assertNotNull($customer);

        $this->actingAs($customer)
            ->get(route('customer.membership', ['membership' => $memberships->first()->id]))
            ->assertOk()
            ->assertSee('Household package', false)
            ->assertSee('Complete enrollment', false)
            ->assertSee('Executive Plan - Family of 5', false)
            ->assertSee('Executive Plan - Family of 6', false)
            ->assertSee('2 plans still need enrollment forms', false);

        Mail::assertQueued(\App\Mail\Membership\UserMembershipEventMail::class, function ($mail) {
            return $mail->subjectLine === 'Payment received — complete enrollment for each household plan'
                && collect($mail->detailLines)->contains(fn ($line) => str_contains((string) $line, 'HB-04B-5') || str_contains((string) $line, 'Family of 5'))
                && collect($mail->detailLines)->contains(fn ($line) => str_contains((string) $line, 'HC-04B-6') || str_contains((string) $line, 'Family of 6'));
        });
    }

    public function test_family_line_rejects_child_21_or_older(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $family = $this->createFamilyPlan();

        $this->actingAs($admin)
            ->from(route('admin.household-enrollment.index'))
            ->post(route('admin.household-enrollment.store'), [
                'payer_first_name' => 'Natalie',
                'payer_last_name' => 'Handal',
                'payer_email' => 'natalie.handal@example.com',
                'payment_method' => 'manual',
                'lines' => [
                    [
                        'plan_id' => $family->id,
                        'billing_interval' => 'yearly',
                        'auto_renew' => '1',
                        'covered_people' => [
                            [
                                'first_name' => 'Michel',
                                'last_name' => 'Handal',
                                'date_of_birth' => '1978-03-01',
                                'relationship' => 'primary',
                                'role' => 'primary',
                                'is_primary' => '1',
                            ],
                            [
                                'first_name' => 'Naomi',
                                'last_name' => 'Handal',
                                'date_of_birth' => '1995-01-01',
                                'relationship' => 'child',
                                'role' => 'child',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('admin.household-enrollment.index'))
            ->assertSessionHasErrors();

        $this->assertSame(0, HouseholdOrder::query()->count());
        $this->assertSame(0, Membership::query()->count());
    }

    public function test_household_package_requires_date_of_birth_for_each_person(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $individual = $this->createIndividualPlan();

        $this->actingAs($admin)
            ->from(route('admin.household-enrollment.index'))
            ->post(route('admin.household-enrollment.store'), [
                'payer_first_name' => 'Natalie',
                'payer_last_name' => 'Handal',
                'payer_email' => 'natalie.handal@example.com',
                'payment_method' => 'manual',
                'lines' => [
                    [
                        'plan_id' => $individual->id,
                        'billing_interval' => 'yearly',
                        'auto_renew' => '1',
                        'covered_people' => [
                            [
                                'first_name' => 'Michel',
                                'last_name' => 'Handal',
                                'relationship' => 'primary',
                                'role' => 'primary',
                                'is_primary' => '1',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('admin.household-enrollment.index'))
            ->assertSessionHasErrors(['lines.0.covered_people.0.date_of_birth']);

        $this->assertSame(0, HouseholdOrder::query()->count());
    }

    public function test_household_monthly_billing_uses_price_monthly_not_annual_price(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $plan = Plan::create([
            'code' => 'HR-02',
            'name' => 'Local – Individual (annual)',
            'category' => 'retail',
            'retail_subgroup' => 'annual_individual',
            'sort_order' => 1,
            'billing_interval' => 'yearly',
            'price' => 250.00,
            'price_monthly' => 27.00,
            'currency' => 'USD',
            'active' => true,
            'included_members' => 1,
            'max_members' => 1,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.household-enrollment.store'), [
                'payer_first_name' => 'Month',
                'payer_last_name' => 'Household',
                'payer_email' => 'month.household@example.com',
                'payment_method' => 'manual',
                'lines' => [
                    [
                        'plan_id' => $plan->id,
                        'billing_interval' => 'monthly',
                        'auto_renew' => '1',
                        'covered_people' => [
                            [
                                'first_name' => 'Month',
                                'last_name' => 'Household',
                                'date_of_birth' => '1985-06-15',
                                'relationship' => 'primary',
                                'role' => 'primary',
                                'is_primary' => '1',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('admin.household-enrollment.index'))
            ->assertSessionHas('status');

        $order = HouseholdOrder::query()->where('payer_email', 'month.household@example.com')->first();
        $this->assertNotNull($order);
        $this->assertEquals(27.00, (float) $order->subtotal);
        $this->assertEquals(2.70, (float) $order->tax_amount);
        $this->assertEquals(29.70, (float) $order->total_amount);

        $line = $order->lines()->first();
        $this->assertNotNull($line);
        $this->assertSame('monthly', $line->billing_interval);
        $this->assertEquals(27.00, (float) $line->unit_price);
        $this->assertEquals(27.00, (float) $line->line_total);
    }
}
