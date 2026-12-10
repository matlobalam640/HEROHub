<?php

namespace Tests\Unit;

use App\Support\DependentAgePolicy;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DependentAgePolicyTest extends TestCase
{
    public function test_child_under_21_is_eligible(): void
    {
        $dob = Carbon::parse('2010-01-15');
        $asOf = Carbon::parse('2026-12-10');

        $this->assertTrue(DependentAgePolicy::childIsEligible('child', $dob, $asOf));
        $this->assertSame(16, DependentAgePolicy::ageOn($dob, $asOf));
    }

    public function test_child_21_or_older_is_blocked(): void
    {
        $dob = Carbon::parse('2000-01-01');
        $asOf = Carbon::parse('2026-12-10');

        $this->assertFalse(DependentAgePolicy::childIsEligible('child', $dob, $asOf));

        $this->expectException(ValidationException::class);
        DependentAgePolicy::assertChildEligible('daughter', $dob, $asOf);
    }

    public function test_spouse_of_any_age_is_allowed(): void
    {
        $dob = Carbon::parse('1975-06-01');
        $asOf = Carbon::parse('2026-12-10');

        $this->assertTrue(DependentAgePolicy::childIsEligible('spouse', $dob, $asOf));
        DependentAgePolicy::assertChildEligible('spouse', $dob, $asOf);
        $this->assertTrue(true);
    }
}
