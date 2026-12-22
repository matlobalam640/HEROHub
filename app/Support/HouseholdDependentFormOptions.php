<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class HouseholdDependentFormOptions
{
    /**
     * @return array<string, string>
     */
    public static function genderOptionKeys(): array
    {
        return [
            'female' => 'gender_female',
            'male' => 'gender_male',
            'other' => 'gender_other',
            'prefer_not_to_say' => 'gender_prefer_not',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function relationshipOptionKeys(): array
    {
        return [
            'spouse' => 'relationship_spouse',
            'child' => 'relationship_child',
            'step_child' => 'relationship_step_child',
            'foster_child' => 'relationship_foster_child',
        ];
    }

    /**
     * @return list<string>
     */
    public static function dependentRelationshipValues(): array
    {
        return array_keys(self::relationshipOptionKeys());
    }

    /**
     * Family household: exactly one primary, at most one spouse, everyone else a child under 21.
     *
     * @param  list<array<string, mixed>>  $people
     *
     * @throws ValidationException
     */
    public static function assertFamilyCoveredPeople(array $people, string $errorKey): void
    {
        $primaries = 0;
        $spouses = 0;

        foreach ($people as $person) {
            $relationship = strtolower(trim((string) ($person['relationship'] ?? $person['role'] ?? '')));
            $markedPrimary = (bool) ($person['is_primary'] ?? false);

            if (in_array($relationship, ['primary', 'member'], true) || ($relationship === '' && $markedPrimary)) {
                $primaries++;
                if ($relationship === 'spouse') {
                    $spouses++;
                }

                continue;
            }

            if ($relationship === 'spouse') {
                $spouses++;

                continue;
            }

            if (! DependentAgePolicy::isChildRelationship($relationship)) {
                throw ValidationException::withMessages([
                    $errorKey => 'Family plans cover one primary member, one spouse, and children under '.DependentAgePolicy::MAX_CHILD_AGE.'.',
                ]);
            }
        }

        if ($primaries !== 1) {
            throw ValidationException::withMessages([
                $errorKey => 'A family plan must have exactly one primary member.',
            ]);
        }

        if ($spouses > 1) {
            throw ValidationException::withMessages([
                $errorKey => 'A family plan can include only one spouse.',
            ]);
        }
    }

    /**
     * Dependents on a family plan: at most one spouse, and every other person a child.
     *
     * @param  list<string|null>  $relationships
     *
     * @throws ValidationException
     */
    public static function assertFamilyDependents(array $relationships, string $errorKey): void
    {
        $spouses = 0;

        foreach ($relationships as $relationship) {
            $relationship = strtolower(trim((string) $relationship));
            if ($relationship === 'spouse') {
                $spouses++;

                continue;
            }

            if (! DependentAgePolicy::isChildRelationship($relationship)) {
                throw ValidationException::withMessages([
                    $errorKey => 'Family plans cover one primary member, one spouse, and children under '.DependentAgePolicy::MAX_CHILD_AGE.'.',
                ]);
            }
        }

        if ($spouses > 1) {
            throw ValidationException::withMessages([
                $errorKey => 'A family plan can include only one spouse.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function singleDependentValidationRules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'gender' => ['required', 'string', 'in:female,male,other,prefer_not_to_say'],
            'relationship' => ['required', 'string', 'in:'.implode(',', self::dependentRelationshipValues())],
        ];
    }

    public static function relationshipLabel(?string $value): string
    {
        if ($value === null || $value === '') {
            return 'Dependent';
        }

        $key = self::relationshipOptionKeys()[$value] ?? ($value === 'other' ? 'relationship_other' : null);

        return $key ? CoverageFormTranslations::t($key) : ucfirst(str_replace('_', ' ', $value));
    }

    public static function genderLabel(?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $key = self::genderOptionKeys()[$value] ?? null;

        return $key ? CoverageFormTranslations::en($key) : ucfirst($value);
    }
}
