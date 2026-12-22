<?php

namespace Tests\Unit;

use App\Models\Plan;
use PHPUnit\Framework\TestCase;

class ExecutiveFamilyPlanVariantsTest extends TestCase
{
    public function test_business_family_plans_allow_dependents_and_label_sizes(): void
    {
        $upTo4 = new Plan([
            'code' => 'HB-04B',
            'name' => 'Executive Plan - Family up to 4',
            'category' => 'business',
            'included_members' => 4,
            'max_members' => 6,
            'addon_price_yearly' => 122.00,
            'price' => 625.00,
        ]);
        $of5 = new Plan([
            'code' => 'HB-04B-5',
            'name' => 'Executive Plan - Family of 5',
            'category' => 'business',
            'included_members' => 5,
            'max_members' => 5,
            'price' => 747.00,
        ]);
        $of6 = new Plan([
            'code' => 'HC-04B-6',
            'name' => 'Executive Plan - Family of 6',
            'category' => 'corporate',
            'included_members' => 6,
            'max_members' => 6,
            'price' => 785.00,
        ]);
        $individual = new Plan([
            'code' => 'HB-04A',
            'name' => 'Executive Plan - Individual',
            'category' => 'business',
            'included_members' => 1,
            'max_members' => 1,
            'price' => 450.00,
        ]);

        $this->assertTrue($upTo4->allowsFamilyDependents());
        $this->assertTrue($of5->allowsFamilyDependents());
        $this->assertTrue($of6->allowsFamilyDependents());
        $this->assertFalse($individual->allowsFamilyDependents());

        $this->assertSame('family', $upTo4->coverageFormVariant());
        $this->assertSame('family', $of5->coverageFormVariant());
        $this->assertSame('Family up to 4 plan', $upTo4->coverageFormTitle());
        $this->assertSame('Family of 5 plan', $of5->coverageFormTitle());
        $this->assertSame('Family of 6 plan', $of6->coverageFormTitle());

        $this->assertSame(6, $upTo4->householdMemberCapacity());
        $this->assertSame(5, $of5->householdMemberCapacity());
        $this->assertSame(6, $of6->householdMemberCapacity());

        // Base HB-04B is an org family package, but only for families of up to 4.
        // Family of 5 and Family of 6 are separate catalog cards.
        $this->assertTrue($upTo4->isOrganizationFamilyPlan());
        $this->assertFalse($of5->isOrganizationFamilyPlan());
        $this->assertFalse($of6->isOrganizationFamilyPlan());
        $this->assertSame([4], $upTo4->organizationFamilySizes());
        $this->assertSame([], $of5->organizationFamilySizes());
        $this->assertTrue($upTo4->usesSeparateExecutiveFamilySizeCards());
        $this->assertFalse($of5->usesSeparateExecutiveFamilySizeCards());

        $this->assertFalse($upTo4->isOrganizationFamilySizeVariant());
        $this->assertTrue($of5->isOrganizationFamilySizeVariant());
        $this->assertTrue($of6->isOrganizationFamilySizeVariant());
        $this->assertFalse($individual->isOrganizationFamilySizeVariant());
    }
}
