<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

final class DependentAgePolicy
{
    /** Children / student dependents must be under this age on family plans. */
    public const MAX_CHILD_AGE = 21;

    /** @var list<string> */
    public const CHILD_RELATIONSHIPS = [
        'child',
        'son',
        'daughter',
        'step_child',
        'stepchild',
        'foster_child',
        'fosterchild',
    ];

    public static function isChildRelationship(?string $relationship): bool
    {
        $key = strtolower(trim(str_replace([' ', '-'], '_', (string) $relationship)));

        return in_array($key, self::CHILD_RELATIONSHIPS, true);
    }

    public static function ageOn(?CarbonInterface $dob, ?CarbonInterface $asOf = null): ?int
    {
        if (! $dob) {
            return null;
        }

        $asOf ??= now();

        return $dob->copy()->startOfDay()->diffInYears($asOf->copy()->startOfDay());
    }

    public static function childIsEligible(?string $relationship, $dob, ?CarbonInterface $asOf = null): bool
    {
        if (! self::isChildRelationship($relationship)) {
            return true;
        }

        $dobCarbon = $dob instanceof CarbonInterface
            ? $dob
            : (filled($dob) ? Carbon::parse((string) $dob) : null);

        $age = self::ageOn($dobCarbon, $asOf);
        if ($age === null) {
            return false;
        }

        return $age < self::MAX_CHILD_AGE;
    }

    /**
     * @throws ValidationException
     */
    public static function assertChildEligible(?string $relationship, $dob, ?CarbonInterface $asOf = null, ?string $attribute = null): void
    {
        if (self::childIsEligible($relationship, $dob, $asOf)) {
            return;
        }

        $key = $attribute ?: 'dependents';
        throw ValidationException::withMessages([
            $key => 'Family plans only cover children under '.self::MAX_CHILD_AGE
                .'. This person needs their own Individual membership.',
        ]);
    }

    /**
     * Validate a list of covered people for a family-plan line.
     *
     * @param  list<array{relationship?: ?string, date_of_birth?: mixed, role?: ?string}>  $people
     *
     * @throws ValidationException
     */
    public static function assertCoveredPeopleEligible(array $people, ?CarbonInterface $asOf = null): void
    {
        foreach ($people as $index => $person) {
            $relationship = $person['relationship'] ?? $person['role'] ?? null;
            if (! self::isChildRelationship(is_string($relationship) ? $relationship : null)) {
                continue;
            }

            self::assertChildEligible(
                is_string($relationship) ? $relationship : null,
                $person['date_of_birth'] ?? null,
                $asOf,
                'lines.'.$index.'.covered_people',
            );
        }
    }
}
